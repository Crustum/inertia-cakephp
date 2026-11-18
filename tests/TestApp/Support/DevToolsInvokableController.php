<?php
declare(strict_types=1);

namespace TestApp\Support;

use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Inertia;

/**
 * Invokable controller stub.
 */
class DevToolsInvokableController
{
    /**
     * Handle the request.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return \Cake\Http\Response
     */
    public function __invoke(ServerRequest $request): Response
    {
        return Inertia::getInstance()->toCakeResponse(
            Inertia::getInstance()->render('Users/Index', ['name' => 'Alice']),
            $request,
        );
    }
}
