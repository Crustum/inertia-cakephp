<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Ssr;

use Exception;

/**
 * SSR exception.
 */
class SsrException extends Exception
{
    /**
     * The SSR render failed event containing error details.
     *
     * @var \Crustum\InertiaCakephp\Ssr\SsrRenderFailed|null
     */
    public ?SsrRenderFailed $event = null;

    /**
     * Create a new SSR exception from a render failure event.
     *
     * @param \Crustum\InertiaCakephp\Ssr\SsrRenderFailed $event Render failure event
     * @return self
     */
    public static function fromEvent(SsrRenderFailed $event): self
    {
        $message = sprintf(
            'SSR render failed for component [%s]: %s',
            $event->component(),
            $event->error,
        );

        if ($event->sourceLocation) {
            $message .= sprintf(' at %s', $event->sourceLocation);
        }

        $exception = new self($message);
        $exception->event = $event;

        return $exception;
    }

    /**
     * Get the component that failed to render.
     *
     * @return string|null
     */
    public function component(): ?string
    {
        return $this->event?->component();
    }

    /**
     * Get the error type.
     *
     * @return \Crustum\InertiaCakephp\Ssr\SsrErrorType|null
     */
    public function type(): ?SsrErrorType
    {
        return $this->event?->type;
    }

    /**
     * Get the hint for fixing the error.
     *
     * @return string|null
     */
    public function hint(): ?string
    {
        return $this->event?->hint;
    }

    /**
     * Get the source location where the error occurred.
     *
     * @return string|null
     */
    public function sourceLocation(): ?string
    {
        return $this->event?->sourceLocation;
    }
}
