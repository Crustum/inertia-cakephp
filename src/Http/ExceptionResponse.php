<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Http;

use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;
use Crustum\InertiaCakephp\Page\PageFactory;
use Crustum\InertiaCakephp\Prop\OnceProp;
use Throwable;

/**
 * Exception response builder.
 *
 * Renders HTTP exceptions as Inertia pages, optionally with the shared
 * data of an Inertia middleware.
 */
class ExceptionResponse
{
    /**
     * Component name.
     *
     * @var string|null
     */
    protected ?string $component = null;

    /**
     * Component props.
     *
     * @var array<string, mixed>
     */
    protected array $props = [];

    /**
     * Whether to include shared data.
     *
     * @var bool
     */
    protected bool $includeSharedData = false;

    /**
     * Root view override.
     *
     * @var string|null
     */
    protected ?string $rootView = null;

    /**
     * Middleware class name.
     *
     * @var class-string<\Crustum\InertiaCakephp\Middleware\InertiaMiddleware>|null
     */
    protected ?string $middlewareClass = null;

    /**
     * Create a new exception response instance.
     *
     * @param \Throwable $exception Exception
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Original response
     * @param \Crustum\InertiaCakephp\Page\PageFactory|null $factory Page factory
     */
    public function __construct(
        public readonly Throwable $exception,
        public readonly ServerRequest $request,
        public readonly Response $response,
        protected readonly ?PageFactory $factory = null,
    ) {
    }

    /**
     * Render the given component for the exception.
     *
     * @param string $component Component name
     * @param array<string, mixed> $props Props
     * @return static
     */
    public function render(string $component, array $props = []): static
    {
        $this->component = $component;
        $this->props = $props;

        return $this;
    }

    /**
     * Use the given middleware for shared data and version.
     *
     * @param class-string<\Crustum\InertiaCakephp\Middleware\InertiaMiddleware> $middlewareClass Middleware class
     * @return static
     */
    public function usingMiddleware(string $middlewareClass): static
    {
        $this->middlewareClass = $middlewareClass;

        return $this;
    }

    /**
     * Include shared data in the exception page.
     *
     * @return static
     */
    public function withSharedData(): static
    {
        $this->includeSharedData = true;

        return $this;
    }

    /**
     * Set the root view for the exception page.
     *
     * @param string $rootView Root view
     * @return static
     */
    public function rootView(string $rootView): static
    {
        $this->rootView = $rootView;

        return $this;
    }

    /**
     * Get the HTTP status code.
     *
     * @return int
     */
    public function statusCode(): int
    {
        return $this->response->getStatusCode();
    }

    /**
     * Convert the exception response to an HTTP response.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return \Cake\Http\Response
     */
    public function toCakeResponse(ServerRequest $request): Response
    {
        if ($this->component === null) {
            return $this->response;
        }

        $factory = $this->factory ?? Inertia::getInstance();
        $middleware = $this->resolveMiddleware($factory);

        if ($middleware instanceof InertiaMiddleware) {
            $factory->version(fn(): ?string => $middleware->version($this->request));
            $factory->setRootView($this->rootView ?? $middleware->rootView($this->request));
        } elseif ($this->rootView !== null) {
            $factory->setRootView($this->rootView);
        }

        if ($this->includeSharedData && $middleware instanceof InertiaMiddleware) {
            $factory->share($middleware->share($this->request));

            foreach ($middleware->shareOnce($this->request) as $key => $value) {
                if ($value instanceof OnceProp) {
                    $factory->share($key, $value);
                } else {
                    $factory->shareOnce($key, $value);
                }
            }
        }

        return $factory->toCakeResponse(
            $factory->render($this->component, $this->props),
            $this->request,
        )->withStatus($this->response->getStatusCode());
    }

    /**
     * Resolve the Inertia middleware for shared data.
     *
     * @param \Crustum\InertiaCakephp\Page\PageFactory $factory Page factory
     * @return \Crustum\InertiaCakephp\Middleware\InertiaMiddleware|null
     */
    protected function resolveMiddleware(PageFactory $factory): ?InertiaMiddleware
    {
        if ($this->middlewareClass !== null) {
            return new ($this->middlewareClass)($factory);
        }

        return null;
    }
}
