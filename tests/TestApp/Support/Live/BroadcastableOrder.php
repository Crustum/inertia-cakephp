<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

/**
 * Broadcastable order stub.
 */
class BroadcastableOrder
{
    /**
     * Get the channel the model broadcasts on.
     *
     * @return string
     */
    public function broadcastChannel(): string
    {
        return 'orders.9';
    }
}
