<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

use Crustum\Broadcasting\Channel\Channel;

/**
 * Live prop.
 *
 * Refreshed with a partial reload whenever one of the given events is received.
 */
class LiveProp implements SupportsLiveUpdates
{
    use HasLiveUpdatesTrait;
    use ResolvesCallablesTrait;

    /**
     * The property value.
     *
     * @var mixed
     */
    protected mixed $value;

    /**
     * Create a new live property instance.
     *
     * @param mixed $value Property value
     * @param object|array<int, object|class-string|string>|class-string|string|null $on Events to listen for
     * @param \Crustum\Broadcasting\Channel\Channel|array<int, string|\Crustum\Broadcasting\Channel\Channel>|string|null $channel Channels to listen on
     * @param int|null $throttle Throttle in milliseconds
     */
    public function __construct(mixed $value, mixed $on = null, string|Channel|array|null $channel = null, ?int $throttle = null)
    {
        $this->value = $value;
        $this->live($on, $channel, $throttle);
    }

    /**
     * Resolve the property value.
     *
     * @return mixed
     */
    public function __invoke(): mixed
    {
        return $this->resolveCallable($this->value);
    }
}
