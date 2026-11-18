<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Middleware;

use ArrayAccess;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Closure;
use Crustum\InertiaCakephp\DevTool\DevTool;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Page\PageFactory;
use Crustum\InertiaCakephp\Prop\OnceProp;
use Crustum\InertiaCakephp\Ssr\ExcludesSsrPaths;
use Crustum\InertiaCakephp\Ssr\Gateway;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Support\SessionKey;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Inertia protocol middleware.
 *
 * Shares validation errors, resolves the asset version, and post-processes
 * responses for Inertia visits: version conflicts, empty responses, method
 * preservation on redirects, and fragment redirects.
 */
class InertiaMiddleware implements MiddlewareInterface
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected string $rootView = 'app';

    /**
     * The paths that should be excluded from server-side rendering.
     *
     * @var array<int, string>
     */
    protected array $withoutSsr = [];

    /**
     * Create a new middleware instance.
     *
     * @param \Crustum\InertiaCakephp\Page\PageFactory|null $factory Page factory
     */
    public function __construct(protected ?PageFactory $factory = null)
    {
    }

    /**
     * Get the page factory.
     *
     * @return \Crustum\InertiaCakephp\Page\PageFactory
     */
    protected function factory(): PageFactory
    {
        return $this->factory ??= Inertia::getInstance();
    }

    /**
     * Determine the current asset version.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return string|null
     */
    public function version(ServerRequest $request): ?string
    {
        $assetUrl = (string)Configure::read('App.assetUrl', '');

        if ($assetUrl !== '') {
            return hash('xxh128', $assetUrl);
        }

        $manifest = $this->manifestPath('build/manifest.json');

        if ($manifest !== null) {
            return hash_file('xxh128', $manifest) ?: null;
        }

        $manifest = $this->manifestPath('mix-manifest.json');

        if ($manifest !== null) {
            return hash_file('xxh128', $manifest) ?: null;
        }

        return null;
    }

    /**
     * Find a manifest file under the webroot.
     *
     * @param string $relative Relative path
     * @return string|null
     */
    protected function manifestPath(string $relative): ?string
    {
        $candidates = [];
        $webroot = (string)Configure::read('App.webroot', '');

        if ($webroot !== '') {
            $candidates[] = rtrim($webroot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $relative;
        }

        if (defined('WWW_ROOT')) {
            $candidates[] = WWW_ROOT . $relative;
        }

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Define the props that are shared by default.
     *
     * Errors resolve lazily: controllers write the session `errors` key
     * during the action (after this middleware ran), so the read must happen
     * at page build time, not at share registration time.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<string, mixed>
     */
    public function share(ServerRequest $request): array
    {
        return [
            'errors' => $this->factory()->always(fn(): object => $this->resolveValidationErrors($request)),
            'auth' => fn(): array => $this->resolveAuthUser($request),
            'csrfToken' => $request->getAttribute('csrfToken'),
        ];
    }

    /**
     * Resolve the shared `auth` prop from the request identity.
     *
     * Logged out requests share `{user: null}`. Logged in requests share
     * `{user: {...}}` with only whitelisted fields (`InertiaCakephp.authFields`)
     * minus sensitive keys (`InertiaCakephp.authHidden`, always wins).
     * Duck-typed on `getIdentifier()` / `getOriginalData()`, so anything
     * setting the `identity` request attribute works (authentication plugin,
     * CakeDC Users, custom identities, tests) with no new dependency.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<string, mixed>
     */
    protected function resolveAuthUser(ServerRequest $request): array
    {
        $identity = $request->getAttribute('identity');
        if (!is_object($identity) || !method_exists($identity, 'getIdentifier') || !method_exists($identity, 'getOriginalData')) {
            return ['user' => null];
        }

        $data = $identity->getOriginalData();
        if ($data instanceof EntityInterface) {
            $data = $data->toArray();
        }

        if (!is_array($data) && !$data instanceof ArrayAccess) {
            return ['user' => ['id' => $identity->getIdentifier()]];
        }

        $fields = (array)Configure::read('InertiaCakephp.authFields', ['id', 'name', 'email', 'avatar']);
        $hidden = (array)Configure::read(
            'InertiaCakephp.authHidden',
            ['password', 'passwd', 'token', 'api_token', 'remember_token', 'secret', 'two_factor_secret', 'two_factor_recovery_codes', 'email_token'],
        );

        $user = ['id' => $identity->getIdentifier()];
        foreach ($fields as $field) {
            if (!is_string($field) || in_array($field, $hidden, true)) {
                continue;
            }

            $exists = is_array($data) ? array_key_exists($field, $data) : $data->offsetExists($field);
            if ($exists) {
                $user[$field] = is_array($data) ? $data[$field] : $data->offsetGet($field);
            }
        }

        return ['user' => $user];
    }

    /**
     * Define the props that are shared once and remembered across navigations.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<string, callable|\Crustum\InertiaCakephp\Prop\OnceProp>
     */
    public function shareOnce(ServerRequest $request): array
    {
        return [];
    }

    /**
     * Set the root template that is loaded on the first page visit.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return string
     */
    public function rootView(ServerRequest $request): string
    {
        return $this->rootView;
    }

    /**
     * Define a callback that returns the relative URL.
     *
     * @return \Closure|null
     */
    public function urlResolver(): ?Closure
    {
        return null;
    }

    /**
     * Process the request and post-process the response for Inertia visits.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        assert($request instanceof ServerRequest);

        $recorder = DevTool::recorder($request);
        $recorder?->requestStarted($request);

        $this->registerDetectors($request);

        $factory = $this->factory();

        $factory->version(fn(): ?string => $this->version($request));

        $shared = $this->share($request);
        $factory->share($shared);
        $recorder?->sharedPropsResolved($this, $shared);

        foreach ($this->shareOnce($request) as $key => $value) {
            if ($value instanceof OnceProp) {
                $factory->share($key, $value);
            } else {
                $factory->shareOnce($key, $value);
            }
        }

        $factory->setRootView($this->rootView($request));

        $urlResolver = $this->urlResolver();

        if ($urlResolver instanceof Closure) {
            $factory->resolveUrlUsing($urlResolver);
        }

        $gateway = $this->resolveGateway();

        if ($this->withoutSsr !== [] && $gateway instanceof ExcludesSsrPaths) {
            $gateway->except($this->withoutSsr);
        }

        $response = $handler->handle($request);
        assert($response instanceof Response);

        $response = $this->withVary($response);

        $isRedirect = $this->isRedirect($response);

        if ($isRedirect) {
            $this->reflash($request);
        }

        if ($request->getHeaderLine(Header::INERTIA) === '') {
            return $recorder?->respondedWith($request, $response) ?? $response;
        }

        $this->storeCurrentUrl($request, $response);

        if ($request->getMethod() === 'GET' && $request->getHeaderLine(Header::VERSION) !== $factory->getVersion()) {
            $response = $this->onVersionChange($request, $response);
        }

        if ($response->getStatusCode() === 200 && (string)$response->getBody() === '' && !$response->hasHeader('Content-Disposition')) {
            $response = $this->onEmptyResponse($request, $response);
        }

        if ($response->getStatusCode() === 302 && in_array($request->getMethod(), ['PUT', 'PATCH', 'DELETE', 'QUERY'], true)) {
            $response = $response->withStatus(303);
        }

        if ($isRedirect && $this->redirectHasFragment($response) && !$this->isPrefetch($request)) {
            $response = $this->onRedirectWithFragment($request, $response);
        }

        return $recorder?->respondedWith($request, $response) ?? $response;
    }

    /**
     * Register Inertia request detectors on the request.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return void
     */
    protected function registerDetectors(ServerRequest $request): void
    {
        $request->addDetector('inertia', fn(ServerRequest $request): bool => $request->hasHeader(Header::INERTIA));
        $request->addDetector('inertia-partial-component', fn(ServerRequest $request): bool => $request->hasHeader(Header::PARTIAL_COMPONENT));
        $request->addDetector('inertia-partial-data', fn(ServerRequest $request): bool => $request->hasHeader(Header::PARTIAL_ONLY));
    }

    /**
     * Resolve the SSR gateway from the container.
     *
     * @return \Crustum\InertiaCakephp\Ssr\Gateway|null
     */
    protected function resolveGateway(): ?Gateway
    {
        $container = ContainerRegistry::getInstance();

        if (!$container->has(Gateway::class)) {
            return null;
        }

        $gateway = $container->get(Gateway::class);

        return $gateway instanceof Gateway ? $gateway : null;
    }

    /**
     * Add the Inertia vary header, preserving existing values.
     *
     * @param \Cake\Http\Response $response Response
     * @return \Cake\Http\Response
     */
    protected function withVary(Response $response): Response
    {
        $vary = array_filter(array_map(
            trim(...),
            explode(',', $response->getHeaderLine('Vary')),
        ));

        if (!in_array(Header::INERTIA, $vary, true)) {
            $vary[] = Header::INERTIA;
        }

        return $response->withHeader('Vary', implode(', ', $vary));
    }

    /**
     * Determine if the response is a redirect.
     *
     * @param \Cake\Http\Response $response Response
     * @return bool
     */
    protected function isRedirect(Response $response): bool
    {
        $status = $response->getStatusCode();

        return $status >= 300 && $status < 400 && $response->hasHeader('Location');
    }

    /**
     * Reflash the session data for the next request.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return void
     */
    protected function reflash(ServerRequest $request): void
    {
        $flashed = $this->factory()->getFlashed($request);

        if ($flashed !== []) {
            $request->getSession()->write(SessionKey::FLASH_DATA, $flashed);
        }
    }

    /**
     * Store the current URL and route name as the previous location.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Response
     * @return void
     */
    protected function storeCurrentUrl(ServerRequest $request, Response $response): void
    {
        if (!$this->shouldStoreCurrentUrl($request, $response)) {
            return;
        }

        $session = $request->getSession();
        $session->write('inertia.previous_url', (string)$request->getUri());
        $session->write('inertia.previous_route', $request->getParam('_name'));
    }

    /**
     * Determine if the visit should be stored as the previous location.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Response
     * @return bool
     */
    public function shouldStoreCurrentUrl(ServerRequest $request, Response $response): bool
    {
        if (
            !(bool)Configure::read('InertiaCakephp.store_previous_url', false) ||
            $request->getMethod() !== 'GET' ||
            !$this->isAjax($request) ||
            $this->isPrefetch($request) ||
            $this->isPrecognitive($request)
        ) {
            return false;
        }

        return !$this->isPartialReload($request, $response);
    }

    /**
     * Determine if the request is an Ajax request.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return bool
     */
    protected function isAjax(ServerRequest $request): bool
    {
        return strtolower($request->getHeaderLine('X-Requested-With')) === 'xmlhttprequest'
            || $request->getHeaderLine(Header::INERTIA) !== '';
    }

    /**
     * Determine if the request is a prefetch request.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return bool
     */
    protected function isPrefetch(ServerRequest $request): bool
    {
        return strtolower($request->getHeaderLine('Purpose')) === 'prefetch';
    }

    /**
     * Determine if the request is a precognitive request.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return bool
     */
    protected function isPrecognitive(ServerRequest $request): bool
    {
        return strtolower($request->getHeaderLine(Header::PRECOGNITION)) === 'true'
            || (bool)$request->getAttribute('precognitive', false);
    }

    /**
     * Determine if the request is a partial reload of the rendered component.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Response
     * @return bool
     */
    protected function isPartialReload(ServerRequest $request, Response $response): bool
    {
        $component = $request->getHeaderLine(Header::PARTIAL_COMPONENT);

        if ($component === '') {
            return false;
        }

        if (!str_contains($response->getHeaderLine('Content-Type'), 'json')) {
            return false;
        }

        $data = json_decode((string)$response->getBody(), true);

        return is_array($data) && ($data['component'] ?? null) === $component;
    }

    /**
     * Determine if the redirect response contains a URL fragment.
     *
     * @param \Cake\Http\Response $response Response
     * @return bool
     */
    protected function redirectHasFragment(Response $response): bool
    {
        return str_contains($response->getHeaderLine('Location'), '#');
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
        return $this->factory()->back($request);
    }

    /**
     * Handle redirects with URL fragments.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Response
     * @return \Cake\Http\Response
     */
    public function onRedirectWithFragment(ServerRequest $request, Response $response): Response
    {
        return (new Response())
            ->withStatus(409)
            ->withHeader(Header::REDIRECT, $response->getHeaderLine('Location'));
    }

    /**
     * Handle version changes.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Response
     * @return \Cake\Http\Response
     */
    public function onVersionChange(ServerRequest $request, Response $response): Response
    {
        $factory = $this->factory();
        $location = $factory->location((string)$request->getUri(), $request);

        return $location->withHeader(Header::VERSION, $factory->getVersion());
    }

    /**
     * Resolve validation errors for client-side use.
     *
     * Session `errors` shape: flat `[field => [messages]]` for the default
     * bag, or `[bag => [field => [messages]]]` for named bags.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return object
     */
    public function resolveValidationErrors(ServerRequest $request): object
    {
        $errors = (array)$request->getSession()->read('errors', []);

        if ($errors === []) {
            return (object)[];
        }

        $bags = $this->isFlatErrorMap($errors) ? ['default' => $errors] : $errors;

        $mapped = [];
        foreach ($bags as $bag => $fields) {
            $mapped[$bag] = $this->mapErrorBag((array)$fields);
        }

        if (array_key_exists('default', $mapped) && $request->getHeaderLine(Header::ERROR_BAG) !== '') {
            return (object)[$request->getHeaderLine(Header::ERROR_BAG) => $mapped['default']];
        }

        if (array_key_exists('default', $mapped)) {
            return $mapped['default'];
        }

        return (object)$mapped;
    }

    /**
     * Determine if the error map is a flat field map of the default bag.
     *
     * @param array<string, mixed> $errors Errors
     * @return bool
     */
    protected function isFlatErrorMap(array $errors): bool
    {
        foreach ($errors as $value) {
            if (!is_array($value) || !array_is_list($value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Map an error bag to message lists.
     *
     * Every field carries all of its messages, mirroring the form helper
     * which renders the full list instead of truncating to the first one.
     *
     * @param array<string, mixed> $fields Fields
     * @return object
     */
    protected function mapErrorBag(array $fields): object
    {
        $mapped = [];
        foreach ($fields as $field => $messages) {
            $mapped[$field] = array_values((array)$messages);
        }

        return (object)$mapped;
    }
}
