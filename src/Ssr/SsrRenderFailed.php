<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Ssr;

use Cake\Event\EventManager;
use Crustum\InertiaCakephp\Event\SsrRenderFailedEvent;

/**
 * SSR render failed event.
 *
 * Dispatched through the Cake event manager.
 * Listen on `Inertia.ssrRenderFailed` and read the subject.
 */
class SsrRenderFailed
{
    /**
     * Cake event name fired by {@see dispatch()}.
     *
     * @var string
     */
    public const CAKE_EVENT_NAME = SsrRenderFailedEvent::NAME;

    /**
     * Create a new event instance.
     *
     * @param array<string, mixed> $page Page data that was being rendered
     * @param string $error Error message
     * @param \Crustum\InertiaCakephp\Ssr\SsrErrorType $type Error type
     * @param string|null $hint Helpful hint on how to fix the error
     * @param string|null $browserApi Browser API that was accessed (if type is browser-api)
     * @param string|null $stack Stack trace
     * @param string|null $sourceLocation Source location (file:line:column) where the error occurred
     */
    public function __construct(
        public array $page,
        public string $error,
        public SsrErrorType $type = SsrErrorType::Unknown,
        public ?string $hint = null,
        public ?string $browserApi = null,
        public ?string $stack = null,
        public ?string $sourceLocation = null,
    ) {
    }

    /**
     * Create the event and dispatch it through the Cake event manager.
     *
     * @param array<string, mixed> $page Page data that was being rendered
     * @param string $error Error message
     * @param \Crustum\InertiaCakephp\Ssr\SsrErrorType $type Error type
     * @param string|null $hint Helpful hint on how to fix the error
     * @param string|null $browserApi Browser API that was accessed (if type is browser-api)
     * @param string|null $stack Stack trace
     * @param string|null $sourceLocation Source location (file:line:column) where the error occurred
     * @return static
     */
    public static function dispatch(
        array $page,
        string $error,
        SsrErrorType $type = SsrErrorType::Unknown,
        ?string $hint = null,
        ?string $browserApi = null,
        ?string $stack = null,
        ?string $sourceLocation = null,
    ): static {
        $event = new static($page, $error, $type, $hint, $browserApi, $stack, $sourceLocation);
        EventManager::instance()->dispatch(new SsrRenderFailedEvent($event));

        return $event;
    }

    /**
     * Get the component name from the page data.
     *
     * @return string
     */
    public function component(): string
    {
        return $this->page['component'] ?? 'Unknown';
    }

    /**
     * Get the URL from the page data.
     *
     * @return string
     */
    public function url(): string
    {
        return $this->page['url'] ?? '/';
    }

    /**
     * Convert the event to an array for logging.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'component' => $this->component(),
            'url' => $this->url(),
            'error' => $this->error,
            'type' => $this->type->value,
            'hint' => $this->hint,
            'browser_api' => $this->browserApi,
            'source_location' => $this->sourceLocation,
        ]);
    }
}
