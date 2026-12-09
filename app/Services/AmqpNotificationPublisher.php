<?php

namespace App\Services;

use App\Contracts\NotificationPublisher;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Exchange\AMQPExchangeType;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;
use Throwable;

/**
 * Publishes notifications to RabbitMQ as persistent JSON messages.
 *
 * One short-lived connection per message: publishing happens in a queue worker at
 * a low rate, and a fresh connection never goes stale between jobs.
 */
class AmqpNotificationPublisher implements NotificationPublisher
{
    private const CONNECTION_TIMEOUT_SECONDS = 5.0;

    private const IO_TIMEOUT_SECONDS = 10.0;

    /**
     * Returns only after the broker confirmed that the message was routed and accepted.
     *
     * @param  array<string, mixed>  $message  must contain a string `message_id`
     *
     * @throws Throwable if the message was not confirmed
     */
    public function publish(array $message): void
    {
        $amqpMessage = $this->buildMessage($message);
        $connection = $this->connect();
        $channel = null;

        try {
            $channel = $connection->channel();
            $this->declareTopology($channel);
            $this->publishConfirmed($channel, $amqpMessage);
        } finally {
            $this->close($channel, $connection);
        }
    }

    protected function connect(): AbstractConnection
    {
        return new AMQPStreamConnection(
            host: config('files.rabbitmq.host'),
            port: config('files.rabbitmq.port'),
            user: config('files.rabbitmq.user'),
            password: config('files.rabbitmq.password'),
            vhost: config('files.rabbitmq.vhost'),
            connection_timeout: self::CONNECTION_TIMEOUT_SECONDS,
            read_write_timeout: self::IO_TIMEOUT_SECONDS,
            channel_rpc_timeout: self::IO_TIMEOUT_SECONDS,
        );
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function buildMessage(array $message): AMQPMessage
    {
        $messageId = $message['message_id'] ?? null;

        if (! is_string($messageId) || $messageId === '') {
            throw new RuntimeException('Notification message has no message_id.');
        }

        return new AMQPMessage(
            json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            [
                'content_type' => 'application/json',
                'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                'message_id' => $messageId,
            ],
        );
    }

    /**
     * Idempotent: redeclaring with the same arguments is a no-op on the broker.
     */
    private function declareTopology(AMQPChannel $channel): void
    {
        $exchange = config('files.rabbitmq.exchange');
        $queue = config('files.rabbitmq.queue');

        $channel->exchange_declare($exchange, AMQPExchangeType::DIRECT, durable: true, auto_delete: false);
        $channel->queue_declare($queue, durable: true, auto_delete: false);
        $channel->queue_bind($queue, $exchange, config('files.rabbitmq.routing_key'));
    }

    private function publishConfirmed(AMQPChannel $channel, AMQPMessage $message): void
    {
        $failure = null;

        $channel->set_nack_handler(function () use (&$failure): void {
            $failure = 'RabbitMQ rejected (nack) the message.';
        });
        // With `mandatory`, a message no queue can receive is returned instead of silently dropped.
        $channel->set_return_listener(function (int $code, string $reason) use (&$failure): void {
            $failure = "RabbitMQ returned the message as unroutable: {$code} {$reason}.";
        });
        $channel->confirm_select();

        $channel->basic_publish(
            $message,
            config('files.rabbitmq.exchange'),
            config('files.rabbitmq.routing_key'),
            mandatory: true,
        );
        $channel->wait_for_pending_acks_returns(self::IO_TIMEOUT_SECONDS);

        if ($failure !== null) {
            throw new RuntimeException($failure);
        }
    }

    /**
     * A failure while closing must neither hide the original error nor turn an
     * already confirmed publish into a retry (which would duplicate the message).
     */
    private function close(?AMQPChannel $channel, AbstractConnection $connection): void
    {
        try {
            $channel?->close();
        } catch (Throwable $e) {
            report($e);
        }

        try {
            $connection->close();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
