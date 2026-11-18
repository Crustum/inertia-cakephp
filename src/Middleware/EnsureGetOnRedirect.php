<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Middleware;

use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Support\Header;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Ensure GET on redirect middleware.
 *
 * Converts 302 responses to 303 for Inertia visits after state-changing
 * methods so the client follows the redirect with a GET request.
 */
class EnsureGetOnRedirect implements MiddlewareInterface
{
    /**
     * Process the request and normalize redirect statuses.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        assert($request instanceof ServerRequest);
        assert($response instanceof Response);

        if (
            $response->getStatusCode() === 302
            && $request->getHeaderLine(Header::INERTIA) !== ''
            && in_array($request->getMethod(), ['PUT', 'PATCH', 'DELETE', 'QUERY'], true)
        ) {
            return $response->withStatus(303);
        }

        return $response;
    }
}
