<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

use Crustum\Broadcasting\Channel\Channel;
use Crustum\Broadcasting\Channel\PresenceChannel;

/**
 * Order shipped event stub.
 */
class OrderShipped
{
    /**
     * Get the channels the event broadcasts on.
     *
     * @return array<int, \Crustum\Broadcasting\Channel\Channel>
     */
    public function broadcastOn(): array
    {
        return [new Channel('stats'), new PresenceChannel('room.1')];
    }
}
