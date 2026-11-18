<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

use Crustum\Broadcasting\Channel\PrivateChannel;

/**
 * User updated event stub.
 */
class UserUpdated
{
    /**
     * Create a new event instance.
     *
     * @param int $id User id
     */
    public function __construct(public int $id = 7)
    {
    }

    /**
     * Get the channels the event broadcasts on.
     *
     * @return \Crustum\Broadcasting\Channel\PrivateChannel
     */
    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('users.' . $this->id);
    }
}
