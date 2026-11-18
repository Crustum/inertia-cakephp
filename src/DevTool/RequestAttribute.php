<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool;

/**
 * Keys for values stashed during the devtools request lifecycle.
 */
class RequestAttribute
{
    /**
     * High-resolution start time stamped when the request begins.
     *
     * @var string
     */
    public const START = 'inertia_devtools_start';

    /**
     * The collector payload captured during rendering.
     *
     * @var string
     */
    public const PAYLOAD = 'inertia_devtools_payload';
}
