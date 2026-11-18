<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\Inertia;

/**
 * Broadcast order updated stub.
 */
class BroadcastOrderUpdated
{
    /**
     * Get the broadcast payload with Inertia props.
     *
     * @return array{id: int, event: string, __inertia: array{props: array<string, mixed>}}
     */
    public function broadcastWith(): array
    {
        return [
            'id' => 1,
            'event' => 'order.updated',
            ...Inertia::broadcastProps([
                'status' => 'paid',
            ]),
        ];
    }
}
