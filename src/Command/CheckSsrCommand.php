<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Crustum\InertiaCakephp\Ssr\Gateway;
use Crustum\InertiaCakephp\Ssr\HasHealthCheck;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use Override;

/**
 * Check SSR server command.
 *
 * Checks the Inertia SSR server health status.
 *
 * Usage:
 * ```
 * bin/cake inertia check-ssr
 * ```
 */
class CheckSsrCommand extends Command
{
    /**
     * @inheritDoc
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'inertia check-ssr';
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Check the Inertia SSR server health status';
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
        return $parser->setDescription('Check the Inertia SSR server health status');
    }

    /**
     * Check the Inertia SSR server health status.
     *
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console I/O
     * @return int|null
     */
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $gateway = $this->gateway();

        if (!$gateway instanceof HasHealthCheck) {
            $io->error('The SSR gateway does not support health checks.');

            return static::CODE_ERROR;
        }

        if ($gateway->isHealthy()) {
            $io->out('Inertia SSR server is running.');

            return static::CODE_SUCCESS;
        }

        $io->error('Inertia SSR server is not running.');

        return static::CODE_ERROR;
    }

    /**
     * Resolve the SSR gateway.
     *
     * @return \Crustum\InertiaCakephp\Ssr\Gateway
     */
    protected function gateway(): Gateway
    {
        return ContainerRegistry::getInstance()->get(Gateway::class);
    }
}
