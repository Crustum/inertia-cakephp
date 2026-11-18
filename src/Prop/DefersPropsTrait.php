<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

/**
 * Defers props trait.
 */
trait DefersPropsTrait
{
    /**
     * Indicates if the property should be deferred.
     *
     * @var bool
     */
    protected bool $deferred = false;

    /**
     * The defer group.
     *
     * @var string|null
     */
    protected ?string $deferGroup = null;

    /**
     * Mark this property as deferred.
     *
     * @param string|null $group Defer group
     * @return static
     */
    public function defer(?string $group = null): static
    {
        $this->deferred = true;
        $this->deferGroup = $group;

        return $this;
    }

    /**
     * Determine if this property should be deferred.
     *
     * @return bool
     */
    public function shouldDefer(): bool
    {
        return $this->deferred;
    }

    /**
     * Get the defer group for this property.
     *
     * @return string
     */
    public function group(): string
    {
        return $this->deferGroup ?? 'default';
    }
}
