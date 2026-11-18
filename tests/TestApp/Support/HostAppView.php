<?php
declare(strict_types=1);

namespace TestApp\Support;

use Cake\View\View;
use Crustum\InertiaCakephp\View\InertiaViewTrait;

/**
 * Host-like view stub: custom initialization plus the Inertia trait.
 */
class HostAppView extends View
{
    use InertiaViewTrait;

    /**
     * Marker set by host initialization.
     *
     * @var bool
     */
    public bool $hostInitialized = false;

    /**
     * @inheritDoc
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->hostInitialized = true;
        $this->addHelper('Html');
    }
}
