<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool\Data;

/**
 * Request type.
 */
enum RequestType: string
{
    /**
     * Full navigation.
     */
    case Navigate = 'navigate';

    /**
     * Partial reload.
     */
    case Partial = 'partial';

    /**
     * Deferred follow-up.
     */
    case Deferred = 'deferred';

    /**
     * Poll tick.
     */
    case Poll = 'poll';

    /**
     * Prefetch visit.
     */
    case Prefetch = 'prefetch';

    /**
     * Initial page load.
     */
    case Initial = 'initial';

    /**
     * Plain HTTP request.
     */
    case Http = 'http';

    /**
     * Precognition request.
     */
    case Precognition = 'precognition';
}
