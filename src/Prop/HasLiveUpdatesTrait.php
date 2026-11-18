<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

use BackedEnum;
use Cake\Core\Configure;
use Crustum\Broadcasting\Channel\Channel;
use Crustum\Broadcasting\Channel\EncryptedPrivateChannel;
use Crustum\Broadcasting\Channel\PresenceChannel;
use Crustum\Broadcasting\Channel\PrivateChannel;
use Crustum\Broadcasting\Event\BroadcastableInterface;
use ErrorException;
use LogicException;
use ReflectionClass;
use Throwable;
use UnitEnum;

/**
 * Has live updates trait.
 */
trait HasLiveUpdatesTrait
{
    /**
     * The prefix channel classes add to a channel name, keyed by type.
     *
     * @var array<string, string>
     */
    protected const CHANNEL_PREFIXES = [
        'public' => '',
        'private' => 'private-',
        'presence' => 'presence-',
        'encrypted-private' => 'private-encrypted-',
    ];

    /**
     * Indicates if the property should receive live updates.
     *
     * @var bool
     */
    protected bool $live = false;

    /**
     * The events and channels each [live] call declared.
     *
     * @var array<int, array{events: array<int, object|class-string|string>, channels: array<int, string|\Crustum\Broadcasting\Channel\Channel>}>
     */
    protected array $liveDeclarations = [];

    /**
     * The number of milliseconds to throttle live updates by.
     *
     * @var int|null
     */
    protected ?int $liveThrottle = null;

    /**
     * Mark the property as live.
     *
     * @param object|array<int, object|class-string|string>|class-string|string|null $on Events to listen for
     * @param \Crustum\Broadcasting\Channel\Channel|array<int, string|\Crustum\Broadcasting\Channel\Channel>|string|null $channel Channels to listen on
     * @param int|null $throttle Throttle in milliseconds
     * @return static
     */
    public function live(mixed $on = null, string|Channel|array|null $channel = null, ?int $throttle = null): static
    {
        if ($this instanceof Mergeable && $this->shouldMerge()) {
            throw new LogicException('Live updates are not supported on merge properties.');
        }

        $this->live = true;
        $this->liveDeclarations[] = ['events' => $this->wrap($on), 'channels' => $this->wrap($channel)];

        if ($throttle !== null) {
            $this->liveThrottle = $throttle;
        }

        return $this;
    }

    /**
     * Determine if the property should receive live updates.
     *
     * @return bool
     */
    public function isLive(): bool
    {
        return $this->live;
    }

    /**
     * Get the number of milliseconds to throttle live updates by.
     *
     * @return int|null
     */
    public function liveThrottle(): ?int
    {
        return $this->liveThrottle;
    }

    /**
     * Get the live-update listeners that should refresh the property.
     *
     * @return array<int, array{channel: array{name: string, type: string}, events: array<int, string>}>
     */
    public function liveListeners(): array
    {
        $hasEvents = !collection($this->liveDeclarations)->filter(
            fn(array $declaration): bool => count($declaration['events']) > 0,
        )->isEmpty();

        if (!$hasEvents) {
            throw new LogicException('A live property must listen for at least one event. Pass the event to the [on] argument.');
        }

        $listeners = [];

        foreach ($this->liveDeclarations as $declaration) {
            $hasChannels = count($declaration['channels']) > 0;

            foreach ($declaration['events'] as $event) {
                $eventName = $this->resolveEventName($event);

                $channels = $hasChannels ? $declaration['channels'] : $this->channelsFromEvent($event);

                foreach ($channels as $channel) {
                    $this->addLiveListener($listeners, $this->resolveChannel($channel), [$eventName]);
                }
            }
        }

        return array_values($listeners);
    }

    /**
     * Resolve the name the given event is broadcast as.
     *
     * @param object|string $event Event instance or class-string
     * @return string
     */
    protected function resolveEventName(object|string $event): string
    {
        if (is_object($event)) {
            if ($event instanceof BroadcastableInterface) {
                return $this->enumValue($event->broadcastEvent());
            }

            if (method_exists($event, 'broadcastAs')) {
                $method = 'broadcastAs';

                return $this->enumValue($event->{$method}());
            }

            return $event::class;
        }

        if (str_contains($event, '\\') && !class_exists($event)) {
            throw new LogicException("The [{$event}] event class does not exist. Pass an existing event class to the [on] argument, or its broadcast name as a string.");
        }

        if (class_exists($event)) {
            $reflection = new ReflectionClass($event);
            if ($reflection->hasMethod('broadcastAs')) {
                try {
                    $fresh = $reflection->newInstanceWithoutConstructor();

                    return $this->enumValue($reflection->getMethod('broadcastAs')->invoke($fresh));
                } catch (Throwable) {
                    throw new LogicException("Unable to resolve the broadcast name for the [{$event}] event because it builds it from its payload. Pass an event instance to the [on] argument instead of its class name.");
                }
            }
        }

        return $event;
    }

    /**
     * Gather the channels the given event broadcasts on.
     *
     * @param object|string $event Event instance or class-string
     * @return array<int, string|\Crustum\Broadcasting\Channel\Channel>
     */
    protected function channelsFromEvent(object|string $event): array
    {
        if (!is_string($event)) {
            return $this->broadcastChannels($event);
        }

        if (!class_exists($event)) {
            throw new LogicException("Unable to resolve the channels for the [{$event}] event because it was given as a string. Pass the [channel] argument, or pass an event instance to the [on] argument.");
        }

        try {
            $instance = (new ReflectionClass($event))->newInstanceWithoutConstructor();
            set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
                throw new ErrorException($message, 0, $severity, $file, $line);
            });

            try {
                return $this->broadcastChannels($instance);
            } finally {
                restore_error_handler();
            }
        } catch (LogicException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new LogicException("Unable to resolve the channels for the [{$event}] event because it builds them from its payload. Pass an event instance to the [on] argument, or pass the [channel] argument.");
        }
    }

    /**
     * Read the channels off an event instance.
     *
     * @param object $event Event instance
     * @return array<int, string|\Crustum\Broadcasting\Channel\Channel>
     */
    protected function broadcastChannels(object $event): array
    {
        if ($event instanceof BroadcastableInterface) {
            $channels = $event->broadcastChannel();

            return is_array($channels) ? array_values($channels) : [$channels];
        }

        if (!method_exists($event, 'broadcastOn')) {
            throw new LogicException('The [' . $event::class . '] event does not define a [broadcastOn] method. Pass the [channel] argument instead.');
        }

        $channels = $event->broadcastOn();
        if (!is_array($channels)) {
            $channels = [$channels];
        }

        if (!collection($channels)->filter(fn(mixed $channel): bool => is_array($channel))->isEmpty()) {
            $channels = $this->channelsForDefaultConnection($event, $channels);
        }

        if (count($channels) === 0) {
            throw new LogicException('The [' . $event::class . '] event does not broadcast on any channels. Pass the [channel] argument instead.');
        }

        return array_values($channels);
    }

    /**
     * Get the channels the given event broadcasts on for the default connection.
     *
     * @param object $event Event instance
     * @param array<array-key, mixed> $channels Channels keyed by connection
     * @return array<int, string|\Crustum\Broadcasting\Channel\Channel>
     */
    protected function channelsForDefaultConnection(object $event, array $channels): array
    {
        $connection = Configure::read('Broadcasting.default');

        if (!isset($channels[$connection]) || !is_array($channels[$connection])) {
            throw new LogicException('The [' . $event::class . "] event keys its channels by connection, but has none for the default [{$connection}] connection. Pass the [channel] argument instead.");
        }

        return array_values($channels[$connection]);
    }

    /**
     * Add a live listener entry.
     *
     * @param array<string, array{channel: array{name: string, type: string}, events: array<int, string>}> $listeners Listeners
     * @param array{name: string, type: string} $channel Channel data
     * @param array<int, string> $events Event names
     * @return void
     */
    protected function addLiveListener(array &$listeners, array $channel, array $events): void
    {
        $key = "{$channel['type']}:{$channel['name']}";

        $listeners[$key] ??= [
            'channel' => $channel,
            'events' => [],
        ];

        foreach ($events as $event) {
            if (!in_array($event, $listeners[$key]['events'], true)) {
                $listeners[$key]['events'][] = $event;
            }
        }
    }

    /**
     * Resolve the given channel into its unprefixed name and type.
     *
     * @param object|string $channel Channel value
     * @return array{name: string, type: string}
     */
    protected function resolveChannel(string|object $channel): array
    {
        if (is_object($channel) && !$channel instanceof Channel && method_exists($channel, 'broadcastChannel')) {
            $channel = $channel->broadcastChannel();
            if (is_array($channel)) {
                $channel = reset($channel);
            }
        }

        if (is_string($channel)) {
            return ['name' => $channel, 'type' => 'public'];
        }

        $type = $this->channelType($channel);

        return [
            'name' => $this->channelName($channel, $type),
            'type' => $type,
        ];
    }

    /**
     * Resolve the type of the given channel.
     *
     * @param \Crustum\Broadcasting\Channel\Channel $channel Channel instance
     * @return string
     */
    protected function channelType(Channel $channel): string
    {
        return match (true) {
            $channel instanceof EncryptedPrivateChannel => 'encrypted-private',
            $channel instanceof PresenceChannel => 'presence',
            $channel instanceof PrivateChannel => 'private',
            default => 'public',
        };
    }

    /**
     * Resolve the name of the given channel, without the prefix the channel class added to it.
     *
     * @param \Crustum\Broadcasting\Channel\Channel $channel Channel instance
     * @param string $type Channel type
     * @return string
     */
    protected function channelName(Channel $channel, string $type): string
    {
        $prefix = self::CHANNEL_PREFIXES[$type];

        return $prefix !== '' && str_starts_with($channel->name, $prefix)
            ? substr($channel->name, strlen($prefix))
            : $channel->name;
    }

    /**
     * Unwrap a backed enum, unit enum, or plain value to string.
     *
     * @param \BackedEnum|\UnitEnum|string $value Value to unwrap
     * @return string
     */
    protected function enumValue(BackedEnum|UnitEnum|string $value): string
    {
        return match (true) {
            $value instanceof BackedEnum => (string)$value->value,
            $value instanceof UnitEnum => $value->name,
            default => $value,
        };
    }

    /**
     * Wrap the given value in an array.
     *
     * @param mixed $value Value to wrap
     * @return array<int, mixed>
     */
    protected function wrap(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        return is_array($value) ? $value : [$value];
    }
}
