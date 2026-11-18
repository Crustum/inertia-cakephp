<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

use Crustum\Broadcasting\Channel\PrivateChannel;

/**
 * Order broadcast per connection event stub.
 *
 * Channels keyed by connection name; the default connection wins.
 */
class OrderBroadcastPerConnection
{
    /**
     * Get the channels the event broadcasts on, keyed by connection.
     *
     * @return array<string, array<int, \Crustum\Broadcasting\Channel\Channel>>
     */
    public function broadcastOn(): array
    {
        return [
            'blazecast' => [new PrivateChannel('orders.1')],
            'pusher' => [new PrivateChannel('pusher.orders.1')],
        ];
    }
}
