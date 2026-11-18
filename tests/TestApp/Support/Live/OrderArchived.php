<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

use Crustum\Broadcasting\Channel\PrivateChannel;

/**
 * Order archived event stub.
 */
class OrderArchived
{
    /**
     * Get the channels the event broadcasts on.
     *
     * @return \Crustum\Broadcasting\Channel\PrivateChannel
     */
    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('orders');
    }

    /**
     * Get the broadcast name.
     *
     * @return string
     */
    public function broadcastAs(): string
    {
        return 'order.archived';
    }
}
