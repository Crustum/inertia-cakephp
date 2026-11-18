<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

use Crustum\Broadcasting\Channel\PrivateChannel;

/**
 * Order renamed event stub.
 */
class OrderRenamed
{
    /**
     * Create a new event instance.
     *
     * @param string $name Order name
     */
    public function __construct(public string $name = 'order')
    {
    }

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
        return "{$this->name}.renamed";
    }
}
