<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Support;

/**
 * Inertia protocol header names.
 */
class Header
{
    /**
     * The main Inertia request header.
     *
     * @var string
     */
    public const INERTIA = 'X-Inertia';

    /**
     * Header for specifying which error bag to use for validation errors.
     *
     * @var string
     */
    public const ERROR_BAG = 'X-Inertia-Error-Bag';

    /**
     * Header for external redirects.
     *
     * @var string
     */
    public const LOCATION = 'X-Inertia-Location';

    /**
     * Header for hash fragment redirects.
     *
     * @var string
     */
    public const REDIRECT = 'X-Inertia-Redirect';

    /**
     * Header for the current asset version.
     *
     * @var string
     */
    public const VERSION = 'X-Inertia-Version';

    /**
     * Header specifying the component for partial reloads.
     *
     * @var string
     */
    public const PARTIAL_COMPONENT = 'X-Inertia-Partial-Component';

    /**
     * Header for Precognition validation requests.
     *
     * @var string
     */
    public const PRECOGNITION = 'Precognition';

    /**
     * Header specifying which props to include in partial reloads.
     *
     * @var string
     */
    public const PARTIAL_ONLY = 'X-Inertia-Partial-Data';

    /**
     * Header specifying which props to exclude from partial reloads.
     *
     * @var string
     */
    public const PARTIAL_EXCEPT = 'X-Inertia-Partial-Except';

    /**
     * Header for resetting the page state.
     *
     * @var string
     */
    public const RESET = 'X-Inertia-Reset';

    /**
     * Header for specifying the merge intent when paginating on infinite scroll.
     *
     * @var string
     */
    public const INFINITE_SCROLL_MERGE_INTENT = 'X-Inertia-Infinite-Scroll-Merge-Intent';

    /**
     * Header specifying which once props to exclude from the response.
     *
     * @var string
     */
    public const EXCEPT_ONCE_PROPS = 'X-Inertia-Except-Once-Props';
}
