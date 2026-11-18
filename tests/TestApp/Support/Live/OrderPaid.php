<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

use Crustum\Broadcasting\Channel\PrivateChannel;

/**
 * Order paid event stub.
 */
class OrderPaid
{
    /**
     * Get the channels the event broadcasts on.
     *
     * @return \Crustum\Broadcasting\Channel\PrivateChannel
     */
    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('orders.1');
    }
}
