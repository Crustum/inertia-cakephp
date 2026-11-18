<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp;

use Authentication\Middleware\AuthenticationMiddleware;
use Cake\Console\CommandCollection;
use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Core\PluginApplicationInterface;
use Cake\Http\MiddlewareQueue;
use Cake\Routing\RouteBuilder;
use Crustum\InertiaCakephp\Command\CheckSsrCommand;
use Crustum\InertiaCakephp\Command\StartSsrCommand;
use Crustum\InertiaCakephp\Command\StopSsrCommand;
use Crustum\InertiaCakephp\DevTool\DevTool;
use Crustum\InertiaCakephp\DevTool\EntriesRepository;
use Crustum\InertiaCakephp\DevTool\EntryStore;
use Crustum\InertiaCakephp\DevTool\RequestRecorder;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;
use Crustum\InertiaCakephp\Page\PageFactory;
use Crustum\InertiaCakephp\Ssr\Gateway;
use Crustum\InertiaCakephp\Ssr\HttpGateway;
use Crustum\InertiaCakephp\Ssr\SsrState;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use Override;

/**
 * Plugin for Crustum/InertiaCakephp
 */
class InertiaCakephpPlugin extends BasePlugin
{
    /**
     * @inheritDoc
     */
    #[Override]
    public function bootstrap(PluginApplicationInterface $app): void
    {
        parent::bootstrap($app);

        if (!Configure::check('InertiaCakephp')) {
            if (file_exists(CONFIG . 'inertia_cakephp.php')) {
                Configure::load('inertia_cakephp', 'default');
            } elseif (file_exists($this->getConfigPath() . 'inertia_cakephp.php')) {
                Configure::load('Crustum/InertiaCakephp.inertia_cakephp', 'default', false);
            }
        }
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function routes(RouteBuilder $routes): void
    {
        parent::routes($routes);

        if (!DevTool::enabled()) {
            return;
        }

        $routes->connect(
            '/_inertia/devtools/entries',
            ['plugin' => 'Crustum/InertiaCakephp', 'controller' => 'DevToolEntries', 'action' => 'index'],
        );
        $routes->connect(
            '/_inertia/devtools/entries/{id}',
            ['plugin' => 'Crustum/InertiaCakephp', 'controller' => 'DevToolEntries', 'action' => 'view'],
        )->setPass(['id']);
    }

    /**
     * Register the Inertia middleware.
     *
     * Positioned right after the authentication middleware so the shared
     * `auth` prop resolves from the request identity; routing, body parser
     * and CSRF always run earlier (application queue). Falls back to queue
     * end (no-op `insertAfter` fallback) when no authentication middleware
     * is present. Never registers twice.
     *
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue Middleware queue
     * @return \Cake\Http\MiddlewareQueue
     */
    #[Override]
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        foreach ($middlewareQueue as $middleware) {
            if ($middleware instanceof InertiaMiddleware) {
                return $middlewareQueue;
            }
        }

        return $middlewareQueue->insertAfter(AuthenticationMiddleware::class, new InertiaMiddleware());
    }

    /**
     * Plugin name.
     *
     * @var string|null
     */
    protected ?string $name = 'Crustum/InertiaCakephp';

    /**
     * Get plugin name.
     *
     * @return string
     */
    #[Override]
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function console(CommandCollection $commands): CommandCollection
    {
        $commands = parent::console($commands);

        $commands->add(CheckSsrCommand::defaultName(), CheckSsrCommand::class);
        $commands->add(StartSsrCommand::defaultName(), StartSsrCommand::class);
        $commands->add(StopSsrCommand::defaultName(), StopSsrCommand::class);

        return $commands;
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function services(ContainerInterface $container): void
    {
        ContainerRegistry::setInstance($container);

        $container->addShared(Gateway::class, HttpGateway::class);
        $container->addShared(PageFactory::class);
        $container->addShared(SsrState::class)->addArgument(Gateway::class);
        $container->addShared(EntryStore::class);
        $container->addShared(EntriesRepository::class, function (): EntriesRepository {
            $path = (string)Configure::read(
                'InertiaCakephp.devtools.storage.path',
                sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inertia-devtools',
            );
            $ttl = (int)Configure::read('InertiaCakephp.devtools.storage.ttl', 24);

            return new EntriesRepository(path: $path !== '' ? $path : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inertia-devtools', autoPruneHours: $ttl);
        });
        $container->addShared(RequestRecorder::class, function (): RequestRecorder {
            $container = ContainerRegistry::getInstance();
            $store = $container->get(EntryStore::class);
            assert($store instanceof EntryStore);
            $repository = $container->get(EntriesRepository::class);
            assert($repository instanceof EntriesRepository);

            $recorder = new RequestRecorder(store: $store);
            $recorder->setRepository($repository);

            return $recorder;
        });
    }
}
