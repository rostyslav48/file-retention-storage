<?php

namespace App\Contracts;

interface NotificationPublisher
{
    /**
     * Publish one notification message to the broker.
     *
     * Implementations must throw if the message was not accepted, so the caller can retry.
     *
     * @param  array<string, mixed>  $message
     */
    public function publish(array $message): void;
}
