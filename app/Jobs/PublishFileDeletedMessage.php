<?php

namespace App\Jobs;

use App\Contracts\NotificationPublisher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Publishes the "file deleted" notification. The message is built at deletion time,
 * so every retry sends the same content and `message_id`.
 */
class PublishFileDeletedMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;

    /**
     * @param  array<string, mixed>  $message
     */
    public function __construct(public readonly array $message) {}

    /**
     * Exponential delays between attempts: 10s, 20s, 40s, ... 2560s (about 85 minutes in total).
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return array_map(fn (int $retry): int => 10 * 2 ** $retry, range(0, $this->tries - 2));
    }

    public function handle(NotificationPublisher $publisher): void
    {
        $publisher->publish($this->message);
    }
}
