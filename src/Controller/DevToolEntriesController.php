<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Controller;

use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\DevTool\EntriesReader;
use Crustum\InertiaCakephp\DevTool\EntriesRepository;
use Crustum\InertiaCakephp\DevTool\Middleware\AuthorizeMiddleware;
use Crustum\InertiaCakephp\DevTool\Middleware\PreserveFlashDataMiddleware;
use Crustum\InertiaCakephp\DevTool\Middleware\PreventPreviousUrlTrackingMiddleware;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * DevTool entries controller.
 *
 * Serves recorded entries to the devtools extension.
 */
class DevToolEntriesController extends Controller
{
    /**
     * List entries.
     *
     * @return \Cake\Http\Response|null
     */
    public function index(): ?Response
    {
        return $this->throughMiddleware(function (ServerRequest $request): Response {
            $data = (new EntriesReader($this->repository()))->index($request);

            return $this->json($data);
        });
    }

    /**
     * Show an entry.
     *
     * @param string $id Entry id
     * @return \Cake\Http\Response|null
     */
    public function view(string $id): ?Response
    {
        return $this->throughMiddleware(function (ServerRequest $request) use ($id): Response {
            try {
                $data = (new EntriesReader($this->repository()))->show($id);
            } catch (NotFoundException) {
                return $this->json(['message' => 'Not found.'], 404);
            }

            return $this->json($data);
        });
    }

    /**
     * Run the action through the devtools middleware stack.
     *
     * @param callable(\Cake\Http\ServerRequest): \Cake\Http\Response $action Action
     * @return \Cake\Http\Response
     */
    protected function throughMiddleware(callable $action): Response
    {
        $request = $this->getRequest();

        $handler = new class ($action) implements RequestHandlerInterface {
            /**
             * Create a new handler instance.
             *
             * @param callable $action Action
             */
            public function __construct(protected $action)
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

                return ($this->action)($request);
            }
        };

        $response = (new PreventPreviousUrlTrackingMiddleware())->process($request, new class ($handler) implements RequestHandlerInterface {
            /**
             * Create a new handler instance.
             *
             * @param \Psr\Http\Server\RequestHandlerInterface $inner Inner handler
             */
            public function __construct(protected RequestHandlerInterface $inner)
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

                $preserve = new PreserveFlashDataMiddleware();

                return $preserve->process($request, new class ($this->inner) implements RequestHandlerInterface {
                    /**
                     * Create a new handler instance.
                     *
                     * @param \Psr\Http\Server\RequestHandlerInterface $inner Inner handler
                     */
                    public function __construct(protected RequestHandlerInterface $inner)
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
                        return (new AuthorizeMiddleware())->process($request, $this->inner);
                    }
                });
            }
        });

        assert($response instanceof Response);

        return $response;
    }

    /**
     * Build a JSON response.
     *
     * @param mixed $data Data
     * @param int $status Status
     * @return \Cake\Http\Response
     */
    protected function json(mixed $data, int $status = 200): Response
    {
        return (new Response())
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody((string)json_encode($data));
    }

    /**
     * Resolve the entries repository.
     *
     * @return \Crustum\InertiaCakephp\DevTool\EntriesRepository
     */
    protected function repository(): EntriesRepository
    {
        $container = ContainerRegistry::getInstance();

        if ($container->has(EntriesRepository::class)) {
            $repo = $container->get(EntriesRepository::class);
            assert($repo instanceof EntriesRepository);

            return $repo;
        }

        $path = (string)Configure::read('InertiaCakephp.devtools.storage.path', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inertia-devtools');
        $ttl = (int)Configure::read('InertiaCakephp.devtools.storage.ttl', 24);

        return new EntriesRepository(path: $path !== '' ? $path : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inertia-devtools', autoPruneHours: $ttl);
    }
}
