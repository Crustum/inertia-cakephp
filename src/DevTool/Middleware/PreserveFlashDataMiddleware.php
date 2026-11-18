<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool\Middleware;

use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Support\SessionKey;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Preserve flash data middleware.
 */
class PreserveFlashDataMiddleware implements MiddlewareInterface
{
    /**
     * Reflash the session around the entry request.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        assert($request instanceof ServerRequest);

        $session = $request->getSession();
        $flashed = $session->read(SessionKey::FLASH_DATA);

        $response = $handler->handle($request);
        assert($response instanceof Response);

        if ($flashed !== null) {
            $session->write(SessionKey::FLASH_DATA, $flashed);
        }

        return $response;
    }
}
