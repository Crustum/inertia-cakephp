<?php
declare(strict_types=1);

namespace TestApp\Support;

use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;

/**
 * HTTP exception middleware stub.
 */
class HttpExceptionMiddleware extends InertiaMiddleware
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
            'appName' => 'My App',
        ]);
    }
}
