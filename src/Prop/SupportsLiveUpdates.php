<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

use Crustum\Broadcasting\Channel\Channel;

/**
 * Supports live updates contract.
 */
interface SupportsLiveUpdates
{
    /**
     * Mark the property as live, refreshing it whenever one of the given events is received.
     *
     * @param object|array<int, object|class-string|string>|class-string|string|null $on Events to listen for
     * @param \Crustum\Broadcasting\Channel\Channel|array<int, string|\Crustum\Broadcasting\Channel\Channel>|string|null $channel Channels to listen on
     * @param int|null $throttle Throttle in milliseconds
     * @return static
     */
    public function live(mixed $on = null, string|Channel|array|null $channel = null, ?int $throttle = null): static;

    /**
     * Determine if the property should receive live updates.
     *
     * @return bool
     */
    public function isLive(): bool;

    /**
     * Get the live-update listeners that should refresh the property.
     *
     * @return array<int, array{channel: array{name: string, type: string}, events: array<int, string>}>
     */
    public function liveListeners(): array;

    /**
     * Get the number of milliseconds to throttle live updates by.
     *
     * @return int|null
     */
    public function liveThrottle(): ?int;
}
