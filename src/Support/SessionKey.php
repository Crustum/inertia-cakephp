<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Support;

/**
 * Inertia session keys.
 */
class SessionKey
{
    /**
     * Session key for clearing the Inertia history.
     *
     * @var string
     */
    public const CLEAR_HISTORY = 'inertia.clear_history';

    /**
     * Session key for flash data.
     *
     * @var string
     */
    public const FLASH_DATA = 'inertia.flash_data';

    /**
     * Session key for preserving the URL fragment.
     *
     * @var string
     */
    public const PRESERVE_FRAGMENT = 'inertia.preserve_fragment';
}
