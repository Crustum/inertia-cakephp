<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\View;

use Cake\View\View;

/**
 * Inertia view.
 *
 * Thin stock implementation of {@see InertiaViewTrait} for applications
 * without a custom `AppView`. Applications with their own view class
 * should use the trait directly instead of switching to this class,
 * so host helpers and initialization are preserved.
 */
class InertiaView extends View
{
    use InertiaViewTrait;
}
