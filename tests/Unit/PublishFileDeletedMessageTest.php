<?php

namespace Tests\Unit;

use App\Contracts\NotificationPublisher;
use App\Jobs\PublishFileDeletedMessage;
use RuntimeException;
use Tests\TestCase;

class PublishFileDeletedMessageTest extends TestCase
{
    public function test_handle_passes_the_message_to_the_publisher(): void
    {
        $publisher = new class implements NotificationPublisher
        {
            /** @var list<array<string, mixed>> */
            public array $published = [];

            public function publish(array $message): void
            {
                $this->published[] = $message;
            }
        };
        $this->app->instance(NotificationPublisher::class, $publisher);

        app()->call([new PublishFileDeletedMessage(['message_id' => 'abc']), 'handle']);

        $this->assertSame([['message_id' => 'abc']], $publisher->published);
    }

    public function test_publisher_failure_propagates_so_the_job_is_retried(): void
    {
        $publisher = $this->createMock(NotificationPublisher::class);
        $publisher->method('publish')->willThrowException(new RuntimeException('broker down'));

        $this->expectException(RuntimeException::class);

        (new PublishFileDeletedMessage([]))->handle($publisher);
    }

    public function test_retries_ten_times_with_exponential_backoff(): void
    {
        $job = new PublishFileDeletedMessage([]);

        $this->assertSame(10, $job->tries);
        $this->assertSame([10, 20, 40, 80, 160, 320, 640, 1280, 2560], $job->backoff());
    }
}
