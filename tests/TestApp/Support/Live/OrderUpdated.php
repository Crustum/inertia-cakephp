<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

use Crustum\Broadcasting\Channel\PrivateChannel;

/**
 * Order updated event stub.
 */
class OrderUpdated
{
    /**
     * Create a new event instance.
     *
     * @param int $id Order id
     */
    public function __construct(public int $id = 1)
    {
    }

    /**
     * Get the channels the event broadcasts on.
     *
     * @return \Crustum\Broadcasting\Channel\PrivateChannel
     */
    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('orders.' . $this->id);
    }
}
