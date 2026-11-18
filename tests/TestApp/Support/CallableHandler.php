<?php
declare(strict_types=1);

namespace TestApp\Support;

use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Callable request handler stub.
 */
class CallableHandler implements RequestHandlerInterface
{
    /**
     * Create a new handler instance.
     *
     * @param callable $callback Handler callback
     */
    public function __construct(protected $callback)
    {
    }

    /**
     * Handle the request.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        assert($request instanceof ServerRequest);

        $result = ($this->callback)($request);

        return $result instanceof Response ? $result : new Response();
    }
}
