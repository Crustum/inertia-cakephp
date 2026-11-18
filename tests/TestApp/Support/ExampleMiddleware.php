<?php
declare(strict_types=1);

namespace TestApp\Support;

use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;
use LogicException;

/**
 * Example middleware stub.
 */
class ExampleMiddleware extends InertiaMiddleware
{
    /**
     * Create a new middleware instance.
     *
     * @param mixed $version Version
     * @param array<string, mixed> $shared Shared props
     */
    public function __construct(
        protected mixed $version = null,
        protected array $shared = [],
    ) {
        parent::__construct();
    }

    /**
     * Determine the current asset version.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return string|null
     */
    public function version(ServerRequest $request): ?string
    {
        return $this->version === null ? null : (string)$this->version;
    }

    /**
     * Define the props that are shared by default.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<string, mixed>
     */
    public function share(ServerRequest $request): array
    {
        return array_merge(parent::share($request), $this->shared);
    }

    /**
     * Handle empty responses.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Response
     * @return \Cake\Http\Response
     */
    public function onEmptyResponse(ServerRequest $request, Response $response): Response
    {
        throw new LogicException('An empty Inertia response was returned.');
    }
}
