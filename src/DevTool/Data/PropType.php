<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool\Data;

/**
 * Inertia prop type.
 */
enum PropType: string
{
    /**
     * Always prop.
     */
    case Always = 'always';

    /**
     * Deferred prop.
     */
    case Defer = 'defer';

    /**
     * Optional prop.
     */
    case Optional = 'optional';

    /**
     * Merge prop.
     */
    case Merge = 'merge';

    /**
     * Scroll prop.
     */
    case Scroll = 'scroll';

    /**
     * Once prop.
     */
    case Once = 'once';
}
