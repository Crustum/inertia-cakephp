<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

use BackedEnum;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use UnitEnum;

/**
 * Resolves once trait.
 */
trait ResolvesOnceTrait
{
    /**
     * Indicates if the prop should be resolved only once.
     *
     * @var bool
     */
    protected bool $once = false;

    /**
     * Indicates if the prop should be forcefully refreshed.
     *
     * @var bool
     */
    protected bool $refresh = false;

    /**
     * The expiration time in seconds.
     *
     * @var int|null
     */
    protected ?int $ttl = null;

    /**
     * The custom key for resolving the once prop.
     *
     * @var string|null
     */
    protected ?string $key = null;

    /**
     * Mark the prop to be resolved only once.
     *
     * @param bool $value Flag value
     * @param string|null $as Custom key
     * @param \DateTimeInterface|\DateInterval|int|null $until Expiration
     * @return static
     */
    public function once(bool $value = true, ?string $as = null, DateTimeInterface|DateInterval|int|null $until = null): static
    {
        $this->once = $value;

        if ($as !== null) {
            $this->as($as);
        }

        if ($until !== null) {
            $this->until($until);
        }

        return $this;
    }

    /**
     * Determine if the prop should be resolved only once.
     *
     * @return bool
     */
    public function shouldResolveOnce(): bool
    {
        return $this->once;
    }

    /**
     * Determine if the prop should be forcefully refreshed.
     *
     * @return bool
     */
    public function shouldBeRefreshed(): bool
    {
        return $this->refresh;
    }

    /**
     * Get the custom key for resolving the once prop.
     *
     * @return string|null
     */
    public function getKey(): ?string
    {
        return $this->key;
    }

    /**
     * Set a custom key for resolving the once prop.
     *
     * @param \BackedEnum|\UnitEnum|string $key Custom key
     * @return static
     */
    public function as(BackedEnum|UnitEnum|string $key): static
    {
        $this->key = match (true) {
            $key instanceof BackedEnum => (string)$key->value,
            $key instanceof UnitEnum => $key->name,
            default => $key,
        };

        return $this;
    }

    /**
     * Mark the property to be forcefully sent to the client.
     *
     * @param bool $value Flag value
     * @return static
     */
    public function fresh(bool $value = true): static
    {
        $this->refresh = $value;

        return $this;
    }

    /**
     * Set the expiration for the once prop.
     *
     * @param \DateTimeInterface|\DateInterval|int $delay Delay value
     * @return static
     */
    public function until(DateTimeInterface|DateInterval|int $delay): static
    {
        $this->ttl = $this->secondsUntil($delay);

        return $this;
    }

    /**
     * Get the expiration timestamp in milliseconds for the once prop.
     *
     * @return int|null
     */
    public function expiresAt(): ?int
    {
        if ($this->ttl === null) {
            return null;
        }

        return $this->availableAt($this->ttl) * 1000;
    }

    /**
     * Get the number of seconds until the given delay.
     *
     * @param \DateTimeInterface|\DateInterval|int $delay Delay value
     * @return int
     */
    protected function secondsUntil(DateTimeInterface|DateInterval|int $delay): int
    {
        if ($delay instanceof DateInterval) {
            return (new DateTimeImmutable())->add($delay)->getTimestamp() - time();
        }

        if ($delay instanceof DateTimeInterface) {
            return max(0, $delay->getTimestamp() - time());
        }

        return $delay;
    }

    /**
     * Get the timestamp for the given number of seconds from now.
     *
     * @param int $seconds Seconds from now
     * @return int
     */
    protected function availableAt(int $seconds): int
    {
        return time() + $seconds;
    }
}
