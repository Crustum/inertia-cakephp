<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

use BackedEnum;
use DateInterval;
use DateTimeInterface;
use UnitEnum;

/**
 * Onceable contract.
 */
interface Onceable
{
    /**
     * Mark the prop to be resolved only once.
     *
     * @param bool $value Flag value
     * @return static
     */
    public function once(bool $value = true): static;

    /**
     * Determine if the prop should be resolved only once.
     *
     * @return bool
     */
    public function shouldResolveOnce(): bool;

    /**
     * Determine if the prop was marked as fresh.
     *
     * @return bool
     */
    public function shouldBeRefreshed(): bool;

    /**
     * Get the custom key for resolving the once prop.
     *
     * @return string|null
     */
    public function getKey(): ?string;

    /**
     * Set a custom key for resolving the once prop.
     *
     * @param \BackedEnum|\UnitEnum|string $key Custom key
     * @return static
     */
    public function as(BackedEnum|UnitEnum|string $key): static;

    /**
     * Set the expiration for the once prop.
     *
     * @param \DateTimeInterface|\DateInterval|int $delay Delay value
     * @return static
     */
    public function until(DateTimeInterface|DateInterval|int $delay): static;

    /**
     * Get the expiration timestamp in milliseconds for the once prop.
     *
     * @return int|null
     */
    public function expiresAt(): ?int;
}
