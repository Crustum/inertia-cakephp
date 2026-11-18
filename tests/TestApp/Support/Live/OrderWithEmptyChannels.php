<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

/**
 * Order with empty channels event stub.
 */
class OrderWithEmptyChannels
{
    /**
     * Get the channels the event broadcasts on.
     *
     * @return array<int, mixed>
     */
    public function broadcastOn(): array
    {
        return [];
    }
}
