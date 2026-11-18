<?php
declare(strict_types=1);

namespace TestApp\Support\Live;

/**
 * Order refunded event name.
 */
enum OrderEvent: string
{
    /**
     * Refunded case.
     */
    case Refunded = 'order.refunded';
}
