<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

use Crustum\Broadcasting\Channel\EncryptedPrivateChannel;

/**
 * Order secured event stub.
 */
class OrderSecured
{
    /**
     * Get the channels the event broadcasts on.
     *
     * @return \Crustum\Broadcasting\Channel\EncryptedPrivateChannel
     */
    public function broadcastOn(): EncryptedPrivateChannel
    {
        return new EncryptedPrivateChannel('orders.1');
    }
}
