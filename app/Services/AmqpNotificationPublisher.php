<?php

namespace App\Services;

use App\Contracts\NotificationPublisher;
use LogicException;

/**
 * RabbitMQ implementation. Stub: implemented in piece P4.
 */
class AmqpNotificationPublisher implements NotificationPublisher
{
    public function publish(array $message): void
    {
        throw new LogicException('AmqpNotificationPublisher is not implemented yet.');
    }
}
