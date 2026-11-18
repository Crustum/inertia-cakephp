<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Ssr;

/**
 * SSR error type.
 */
enum SsrErrorType: string
{
    /**
     * Browser API accessed during SSR.
     */
    case BrowserApi = 'browser-api';

    /**
     * Component resolution failure.
     */
    case ComponentResolution = 'component-resolution';

    /**
     * Render failure.
     */
    case Render = 'render';

    /**
     * Connection failure to the SSR server.
     */
    case Connection = 'connection';

    /**
     * Unknown error.
     */
    case Unknown = 'unknown';

    /**
     * Create an instance from a string value, defaulting to Unknown.
     *
     * @param string|null $value Raw error type value
     * @return self
     */
    public static function fromString(?string $value): self
    {
        if ($value === null) {
            return self::Unknown;
        }

        return self::tryFrom($value) ?? self::Unknown;
    }
}
