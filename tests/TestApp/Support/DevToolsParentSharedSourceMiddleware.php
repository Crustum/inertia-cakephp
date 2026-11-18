<?php
declare(strict_types=1);

namespace TestApp\Support;

use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;

/**
 * Parent middleware with a shared key stub.
 */
class DevToolsParentSharedSourceMiddleware extends InertiaMiddleware
{
    /**
     * Define the props that are shared by default.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<string, mixed>
     */
    public function share(ServerRequest $request): array
    {
        return [
            'parent_shared' => 'parent',
        ];
    }
}
