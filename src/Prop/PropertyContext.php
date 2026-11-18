<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

use Cake\Http\ServerRequest;

/**
 * Property context.
 */
class PropertyContext
{
    /**
     * Create a new property context instance.
     *
     * @param string $key Property key
     * @param array<string, mixed> $props Sibling props
     * @param \Cake\Http\ServerRequest $request Current request
     */
    public function __construct(
        public string $key,
        public array $props,
        public ServerRequest $request,
    ) {
    }
}
