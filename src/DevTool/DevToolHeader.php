<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool;

use Cake\Http\ServerRequest;

/**
 * DevTool protocol headers.
 */
class DevToolHeader
{
    /**
     * Response header stamped on every response with the entry id.
     *
     * @var string
     */
    public const DEVTOOLS_ID = 'X-Inertia-Devtools-Id';

    /**
     * Response header carrying the path the app is served from.
     *
     * @var string
     */
    public const DEVTOOLS_BASE_PATH = 'X-Inertia-Devtools-Base-Path';

    /**
     * Response header carrying the batch root id.
     *
     * @var string
     */
    public const DEVTOOLS_OUTGOING_PARENT = 'X-Inertia-Devtools-Parent-Out';

    /**
     * Request header stamping the entry's batch id.
     *
     * @var string
     */
    public const DEVTOOLS_INCOMING_PARENT = 'X-Inertia-Devtools-Parent';

    /**
     * Request header carrying the per-tab UUID.
     *
     * @var string
     */
    public const DEVTOOLS_TAB = 'X-Inertia-Devtools-Tab';

    /**
     * Request header carrying the client visit id.
     *
     * @var string
     */
    public const DEVTOOLS_VISIT = 'X-Inertia-Devtools-Visit';

    /**
     * Request header stamped on a deferred-prop follow-up visit.
     *
     * @var string
     */
    public const DEVTOOLS_DEFERRED = 'X-Inertia-Devtools-Deferred';

    /**
     * Request header stamped on a polling visit.
     *
     * @var string
     */
    public const DEVTOOLS_POLL = 'X-Inertia-Devtools-Poll';

    /**
     * Read a request header, returning null when it is absent or empty.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param string $header Header name
     * @return string|null
     */
    public static function read(ServerRequest $request, string $header): ?string
    {
        $value = $request->getHeaderLine($header);

        return $value !== '' ? $value : null;
    }
}
