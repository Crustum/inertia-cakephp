<?php
declare(strict_types=1);

namespace TestApp\Support;

/**
 * Stub service for container resolution.
 */
class ResolvableService
{
    /**
     * Get the service marker.
     *
     * @return string
     */
    public function marker(): string
    {
        return 'resolved';
    }
}
