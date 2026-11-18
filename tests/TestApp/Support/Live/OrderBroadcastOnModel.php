<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

/**
 * Order broadcast on model event stub.
 */
class OrderBroadcastOnModel
{
    /**
     * Get the channels the event broadcasts on.
     *
     * @return \TestApp\Support\Live\BroadcastableOrder
     */
    public function broadcastOn(): BroadcastableOrder
    {
        return new BroadcastableOrder();
    }
}
