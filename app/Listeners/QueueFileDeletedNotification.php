<?php

namespace App\Listeners;

use App\Events\FileDeleted;
use App\Jobs\PublishFileDeletedMessage;
use App\Services\FileDeletedMessageBuilder;

/**
 * Queues the "file deleted" notification for RabbitMQ.
 *
 * Synchronous on purpose: the message (and its `message_id`) is built once, at deletion time,
 * and the job stored on the database queue carries it through every retry.
 */
class QueueFileDeletedNotification
{
    public function __construct(private readonly FileDeletedMessageBuilder $messages) {}

    public function handle(FileDeleted $event): void
    {
        PublishFileDeletedMessage::dispatch($this->messages->build($event->file, $event->reason, $event->deletedAt))
            ->onConnection('database');
    }
}
