<?php
declare(strict_types=1);

namespace TestApp\Support;

use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;

/**
 * Middleware with shared source keys stub.
 */
class DevToolsSharedSourceMiddleware extends InertiaMiddleware
{
    /**
     * Define the props that are shared by default.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<string, mixed>
     */
    public function share(ServerRequest $request): array
    {
        return array_merge(parent::share($request), [
            'middleware_first_shared' => 'one',
            'middleware_second_shared' => 'two',
        ]);
    }
}
