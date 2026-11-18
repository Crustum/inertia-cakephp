<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Middleware;

use Crustum\InertiaCakephp\Inertia;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Encrypt history middleware.
 *
 * Enables encryption of the browser history state for the current request.
 */
class EncryptHistoryMiddleware implements MiddlewareInterface
{
    /**
     * Process the request with history encryption enabled.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        Inertia::getInstance()->encryptHistory();

        return $handler->handle($request);
    }
}
