<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Http\Client as HttpClient;
use Crustum\InertiaCakephp\Ssr\Gateway;
use Crustum\InertiaCakephp\Ssr\HttpGateway;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use Exception;
use Override;

/**
 * Stop SSR server command.
 *
 * Stops the Inertia SSR server.
 *
 * Usage:
 * ```
 * bin/cake inertia stop-ssr
 * bin/cake inertia stop-ssr --graceful
 * ```
 */
class StopSsrCommand extends Command
{
    /**
     * The HTTP client.
     *
     * @var \Cake\Http\Client|null
     */
    protected ?HttpClient $client = null;

    /**
     * @inheritDoc
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'inertia stop-ssr';
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Stop the Inertia SSR server';
    }

    /**
     * Set the command options.
     *
     * @param \Cake\Console\ConsoleOptionParser $parser Option parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    #[Override]
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Stop the Inertia SSR server')
            ->addOption('graceful', [
                'boolean' => true,
                'help' => 'Return a successful exit code when the SSR server is not running',
            ]);
    }

    /**
     * Stop the Inertia SSR server.
     *
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console I/O
     * @return int|null
     */
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        try {
            $response = $this->client()->get($this->gateway()->getProductionUrl('/shutdown'));
        } catch (Exception) {
            return $this->notRunning($args, $io);
        }

        if ($response->isOk() && (string)$response->getBody() === '') {
            $io->out('Inertia SSR server stopped.');

            return static::CODE_SUCCESS;
        }

        $io->error('Unable to connect to Inertia SSR server.');

        return static::CODE_ERROR;
    }

    /**
     * Report that the server is not running.
     *
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console I/O
     * @return int
     */
    protected function notRunning(Arguments $args, ConsoleIo $io): int
    {
        if ((bool)$args->getOption('graceful')) {
            $io->comment('Inertia SSR server is not running.');

            return static::CODE_SUCCESS;
        }

        $io->error('Unable to connect to Inertia SSR server.');

        return static::CODE_ERROR;
    }

    /**
     * Resolve the SSR gateway.
     *
     * @return \Crustum\InertiaCakephp\Ssr\HttpGateway
     */
    protected function gateway(): HttpGateway
    {
        $gateway = ContainerRegistry::getInstance()->get(Gateway::class);
        assert($gateway instanceof HttpGateway);

        return $gateway;
    }

    /**
     * Get the HTTP client.
     *
     * @return \Cake\Http\Client
     */
    protected function client(): HttpClient
    {
        return $this->client ?? new HttpClient();
    }

    /**
     * Set the HTTP client.
     *
     * @param \Cake\Http\Client $client HTTP client
     * @return void
     */
    public function setClient(HttpClient $client): void
    {
        $this->client = $client;
    }
}
