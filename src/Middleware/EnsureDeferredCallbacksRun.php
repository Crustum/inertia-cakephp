<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Middleware;

use Cake\Http\Response;
use Crustum\InertiaCakephp\Support\DeferredCallbacks;
use Crustum\InertiaCakephp\Support\Header;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Ensure deferred callbacks run middleware.
 *
 * Marks pending deferred callbacks to always run when the response tells
 * the Inertia client to perform the redirect itself, since those callbacks
 * would otherwise be skipped on the 409 response.
 */
class EnsureDeferredCallbacksRun implements MiddlewareInterface
{
    /**
     * Process the request and mark deferred callbacks on client redirects.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        assert($response instanceof Response);

        if ($this->isClientRedirect($response)) {
            DeferredCallbacks::markAlways();
        }

        return $response;
    }

    /**
     * Determine if the response instructs the client to perform the redirect itself.
     *
     * @param \Cake\Http\Response $response Response
     * @return bool
     */
    protected function isClientRedirect(Response $response): bool
    {
        if ($response->getStatusCode() !== 409) {
            return false;
        }

        if ($response->hasHeader(Header::REDIRECT)) {
            return true;
        }

        return $response->hasHeader(Header::LOCATION) && !$response->hasHeader(Header::VERSION);
    }
}
