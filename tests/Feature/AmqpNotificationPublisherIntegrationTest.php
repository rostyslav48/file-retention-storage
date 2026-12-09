<?php

namespace Tests\Feature;

use App\Contracts\NotificationPublisher;
use Illuminate\Support\Str;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Needs a running RabbitMQ (config `files.rabbitmq`).
 */
#[Group('integration')]
class AmqpNotificationPublisherIntegrationTest extends TestCase
{
    public function test_published_messages_can_be_read_back_from_the_queue(): void
    {
        $publisher = $this->app->make(NotificationPublisher::class);
        $messages = [$this->message('a.pdf'), $this->message('звіт "b".docx')];

        // Twice: declaring the existing exchange, queue and binding must succeed.
        foreach ($messages as $message) {
            $publisher->publish($message);
        }

        $connection = new AMQPStreamConnection(
            config('files.rabbitmq.host'),
            config('files.rabbitmq.port'),
            config('files.rabbitmq.user'),
            config('files.rabbitmq.password'),
            config('files.rabbitmq.vhost'),
        );

        try {
            $channel = $connection->channel();

            foreach ($messages as $message) {
                $received = $this->take($channel, $message['message_id']);

                $this->assertSame($message, json_decode($received->getBody(), true));
                $this->assertSame('application/json', $received->get('content_type'));
                $this->assertSame(AMQPMessage::DELIVERY_MODE_PERSISTENT, $received->get('delivery_mode'));
                $this->assertSame(config('files.rabbitmq.exchange'), $received->getExchange());
                $this->assertSame(config('files.rabbitmq.routing_key'), $received->getRoutingKey());
            }
        } finally {
            // Also returns any unrelated, unacknowledged messages to the queue.
            $connection->close();
        }
    }

    /**
     * Consume the message with the given id, leaving all others in the queue.
     */
    private function take(AMQPChannel $channel, string $messageId): AMQPMessage
    {
        while ($message = $channel->basic_get(config('files.rabbitmq.queue'))) {
            if ($message->get('message_id') === $messageId) {
                $message->ack();

                return $message;
            }
        }

        $this->fail("Message {$messageId} is not in the queue.");
    }

    /**
     * @return array<string, mixed>
     */
    private function message(string $name): array
    {
        return [
            'message_id' => (string) Str::uuid(),
            'type' => 'file.deleted',
            'occurred_at' => now()->toIso8601String(),
            'to' => 'notify@example.com',
            'subject' => "File \"{$name}\" was deleted",
            'body' => 'plain text',
            'file' => [
                'uuid' => (string) Str::uuid(),
                'original_name' => $name,
                'mime_type' => 'application/pdf',
                'size_bytes' => 123,
                'uploaded_at' => now()->subDay()->toIso8601String(),
                'deleted_at' => now()->toIso8601String(),
                'reason' => 'expired',
            ],
        ];
    }
}
