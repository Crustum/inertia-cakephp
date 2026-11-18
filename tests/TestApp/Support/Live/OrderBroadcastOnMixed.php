<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

use Crustum\Broadcasting\Channel\PrivateChannel;

/**
 * Order broadcast on mixed event stub.
 */
class OrderBroadcastOnMixed
{
    /**
     * Get the channels the event broadcasts on.
     *
     * @return array<int, string|\Crustum\Broadcasting\Channel\Channel>
     */
    public function broadcastOn(): array
    {
        return ['orders', new PrivateChannel('secret')];
    }
}
