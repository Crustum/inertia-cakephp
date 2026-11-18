<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

use Cake\Http\ServerRequest;

/**
 * Render context.
 */
class RenderContext
{
    /**
     * Create a new render context instance.
     *
     * @param string $component Component name
     * @param \Cake\Http\ServerRequest $request Current request
     */
    public function __construct(
        public string $component,
        public ServerRequest $request,
    ) {
    }
}
