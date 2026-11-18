<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

use Crustum\Broadcasting\Channel\Channel;

/**
 * Order created event stub.
 */
class OrderCreated
{
    /**
     * Get the channels the event broadcasts on.
     *
     * @return \Crustum\Broadcasting\Channel\Channel
     */
    public function broadcastOn(): Channel
    {
        return new Channel('orders');
    }

    /**
     * Get the broadcast name.
     *
     * @return string
     */
    public function broadcastAs(): string
    {
        return 'order.created';
    }
}
