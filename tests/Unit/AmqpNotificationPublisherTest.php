<?php

namespace Tests\Unit;

use App\Contracts\NotificationPublisher;
use App\Services\AmqpNotificationPublisher;
use Closure;
use Illuminate\Support\Facades\Exceptions;
use Mockery;
use Mockery\MockInterface;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class AmqpNotificationPublisherTest extends TestCase
{
    private const MESSAGE = [
        'message_id' => '0b8f6c1e-5d0a-4f57-9a53-2f4a3c9d7e11',
        'type' => 'file.deleted',
        'subject' => 'File "звіт/2026.pdf" was deleted',
        'file' => ['size_bytes' => 123, 'reason' => 'manual'],
    ];

    private AMQPChannel&MockInterface $channel;

    private AbstractConnection&MockInterface $connection;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'files.rabbitmq.exchange' => 'ex',
            'files.rabbitmq.queue' => 'q',
            'files.rabbitmq.routing_key' => 'rk',
        ]);

        /** @var AMQPChannel&MockInterface $channel */
        $channel = Mockery::mock(AMQPChannel::class);
        /** @var AbstractConnection&MockInterface $connection */
        $connection = Mockery::mock(AbstractConnection::class);
        $connection->shouldReceive('channel')->andReturn($channel);

        $this->channel = $channel;
        $this->connection = $connection;
    }

    public function test_it_is_the_bound_notification_publisher(): void
    {
        $this->assertInstanceOf(AmqpNotificationPublisher::class, $this->app->make(NotificationPublisher::class));
    }

    public function test_it_publishes_a_persistent_json_message_with_its_message_id(): void
    {
        $published = null;

        $this->channel->shouldReceive('exchange_declare')->once()
            ->with('ex', 'direct', false, true, false);
        $this->channel->shouldReceive('queue_declare')->once()
            ->with('q', false, true, false, false);
        $this->channel->shouldReceive('queue_bind')->once()->with('q', 'ex', 'rk');
        $this->channel->shouldReceive('set_nack_handler')->once();
        $this->channel->shouldReceive('set_return_listener')->once();
        $this->channel->shouldReceive('confirm_select')->once()->globally()->ordered();
        $this->channel->shouldReceive('basic_publish')->once()->globally()->ordered()
            ->with(Mockery::on(function (AMQPMessage $message) use (&$published): bool {
                $published = $message;

                return true;
            }), 'ex', 'rk', true);
        $this->channel->shouldReceive('wait_for_pending_acks_returns')->once()->globally()->ordered();
        $this->channel->shouldReceive('close')->once()->globally()->ordered();
        $this->connection->shouldReceive('close')->once()->globally()->ordered();

        $this->publisher()->publish(self::MESSAGE);

        $this->assertInstanceOf(AMQPMessage::class, $published);
        $this->assertSame('application/json', $published->get('content_type'));
        $this->assertSame(AMQPMessage::DELIVERY_MODE_PERSISTENT, $published->get('delivery_mode'));
        $this->assertSame(self::MESSAGE['message_id'], $published->get('message_id'));
        $this->assertSame(self::MESSAGE, json_decode($published->getBody(), true));
    }

    public function test_it_throws_when_the_broker_nacks_the_message(): void
    {
        $this->expectFailureFrom('set_nack_handler', fn (Closure $handler) => $handler());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('nack');

        $this->publisher()->publish(self::MESSAGE);
    }

    public function test_it_throws_when_the_message_is_returned_as_unroutable(): void
    {
        $this->expectFailureFrom('set_return_listener', fn (Closure $handler) => $handler(312, 'NO_ROUTE'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('unroutable: 312 NO_ROUTE');

        $this->publisher()->publish(self::MESSAGE);
    }

    public function test_it_closes_everything_and_rethrows_when_no_confirm_arrives(): void
    {
        $this->channel->shouldIgnoreMissing();
        $this->channel->shouldReceive('wait_for_pending_acks_returns')->andThrow(new AMQPTimeoutException('no ack'));
        $this->channel->shouldReceive('close')->once();
        $this->connection->shouldReceive('close')->once();

        $this->expectException(AMQPTimeoutException::class);

        $this->publisher()->publish(self::MESSAGE);
    }

    public function test_a_failure_while_closing_does_not_fail_a_confirmed_publish(): void
    {
        Exceptions::fake();

        $this->channel->shouldIgnoreMissing();
        $this->channel->shouldReceive('close')->once()->andThrow(new RuntimeException('channel close'));
        $this->connection->shouldReceive('close')->once()->andThrow(new RuntimeException('connection close'));

        $this->publisher()->publish(self::MESSAGE);

        Exceptions::assertReportedCount(2);
    }

    public function test_it_rejects_a_message_without_message_id(): void
    {
        $this->connection->shouldNotReceive('channel');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('message_id');

        $this->publisher()->publish(['type' => 'file.deleted']);
    }

    public function test_it_throws_when_the_broker_is_unreachable(): void
    {
        config(['files.rabbitmq.host' => '127.0.0.1', 'files.rabbitmq.port' => 1]);

        $this->expectException(Throwable::class);
        $this->expectExceptionMessage('Connection refused');

        (new AmqpNotificationPublisher)->publish(self::MESSAGE);
    }

    /**
     * Capture the handler registered through $register and fire it while waiting for the confirm.
     */
    private function expectFailureFrom(string $register, Closure $fire): void
    {
        $handler = null;

        $this->channel->shouldReceive($register)->once()
            ->andReturnUsing(function (Closure $callback) use (&$handler): void {
                $handler = $callback;
            });
        $this->channel->shouldReceive('wait_for_pending_acks_returns')->once()
            ->andReturnUsing(function () use (&$handler, $fire): void {
                $fire($handler);
            });
        $this->channel->shouldReceive('close')->once();
        $this->connection->shouldReceive('close')->once();
        $this->channel->shouldIgnoreMissing();
    }

    private function publisher(): AmqpNotificationPublisher
    {
        return new class($this->connection) extends AmqpNotificationPublisher
        {
            public function __construct(private readonly AbstractConnection $fake) {}

            protected function connect(): AbstractConnection
            {
                return $this->fake;
            }
        };
    }
}
