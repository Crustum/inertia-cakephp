<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

use Crustum\Broadcasting\Channel\Channel;
use Crustum\Broadcasting\Channel\PrivateChannel;
use Crustum\Broadcasting\Event\BroadcastableInterface;

/**
 * Order broadcastable event stub (Cake-native contract).
 */
class OrderBroadcastable implements BroadcastableInterface
{
    /**
     * Get the event name for broadcasting.
     *
     * @return string
     */
    public function broadcastEvent(): string
    {
        return 'order.broadcastable';
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return \Crustum\Broadcasting\Channel\Channel|array<\Crustum\Broadcasting\Channel\Channel>
     */
    public function broadcastChannel(): Channel|array
    {
        return new PrivateChannel('orders.5');
    }

    /**
     * Get the socket ID to exclude from receiving the event.
     *
     * @return string|null
     */
    public function broadcastSocket(): ?string
    {
        return null;
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>|null
     */
    public function broadcastData(): ?array
    {
        return null;
    }
}
