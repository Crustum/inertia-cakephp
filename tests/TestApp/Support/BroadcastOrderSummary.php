<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\Prop\ArrayableInterface;

/**
 * Broadcast order summary stub.
 *
 * @implements \Crustum\InertiaCakephp\Prop\ArrayableInterface<string, mixed>
 */
class BroadcastOrderSummary implements ArrayableInterface
{
    /**
     * Get the instance as an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => 1,
            'total' => 125,
        ];
    }
}
