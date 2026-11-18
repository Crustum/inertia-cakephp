<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

/**
 * Order broadcast on string event stub.
 */
class OrderBroadcastOnString
{
    /**
     * Get the channels the event broadcasts on.
     *
     * @return array<int, string>
     */
    public function broadcastOn(): array
    {
        return ['orders'];
    }
}
