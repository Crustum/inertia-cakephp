<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

use Crustum\Broadcasting\Channel\PrivateChannel;

/**
 * Order refunded event stub.
 */
class OrderRefunded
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

    /**
     * Get the broadcast name.
     *
     * @return \TestApp\Support\Live\OrderEvent
     */
    public function broadcastAs(): OrderEvent
    {
        return OrderEvent::Refunded;
    }
}
