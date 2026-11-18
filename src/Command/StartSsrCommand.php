<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Crustum\InertiaCakephp\Ssr\BundleDetector;
use Crustum\InertiaCakephp\Ssr\SsrException;
use Override;

/**
 * Start SSR server command.
 *
 * Starts the Inertia SSR server.
 *
 * Usage:
 * ```
 * bin/cake inertia start-ssr
 * bin/cake inertia start-ssr --runtime bun
 * ```
 */
class StartSsrCommand extends Command
{
    /**
     * Process runner callback for tests.
     *
     * @var callable|null
     */
    protected mixed $runner = null;

    /**
     * @inheritDoc
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'inertia start-ssr';
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Start the Inertia SSR server';
    }

    /**
     * Set the process runner.
     *
     * @param callable|null $runner Runner receiving the command list
     * @return void
     */
    public function setRunner(?callable $runner): void
    {
        $this->runner = $runner;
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
            ->setDescription('Start the Inertia SSR server')
            ->addOption('runtime', [
                'help' => 'The runtime to use (e.g. `node`, `bun`, or an absolute path)',
            ])
            ->addOption('no-stop-before-start', [
                'boolean' => true,
                'help' => 'Do not send a shutdown request to the configured SSR URL before starting',
            ]);
    }

    /**
     * Start the Inertia SSR server.
     *
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console I/O
     * @return int|null
     */
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        if (!(bool)Configure::read('InertiaCakephp.ssr.enabled', true)) {
            $io->error('Inertia SSR is not enabled. Enable it via the `InertiaCakephp.ssr.enabled` config option.');

            return static::CODE_ERROR;
        }

        $bundle = (new BundleDetector())->detect();
        $configuredBundle = (string)Configure::read('InertiaCakephp.ssr.bundle', '');

        if ($bundle === null) {
            if ($configuredBundle !== '') {
                $io->error('Inertia SSR bundle not found at the configured path: "' . $configuredBundle . '"');
            } else {
                $io->error('Inertia SSR bundle not found. Set the correct Inertia SSR bundle path in your `InertiaCakephp.ssr.bundle` config.');
            }

            return static::CODE_ERROR;
        }

        if ($configuredBundle !== '' && $bundle !== $configuredBundle) {
            $io->warning('Inertia SSR bundle not found at the configured path: "' . $configuredBundle . '"');
            $io->warning('Using a default bundle instead: "' . $bundle . '"');
        }

        $runtime = $args->getOption('runtime') ?? (string)Configure::read('InertiaCakephp.ssr.runtime', 'node');

        if ((bool)Configure::read('InertiaCakephp.ssr.ensure_runtime_exists', false) && !$this->executableFound((string)$runtime)) {
            $io->error('SSR runtime "' . $runtime . '" could not be found.');

            return static::CODE_ERROR;
        }

        if (!(bool)$args->getOption('no-stop-before-start')) {
            $this->stopSsr($args, $io);
        }

        $this->runProcess([(string)$runtime, $bundle], $io);

        return static::CODE_SUCCESS;
    }

    /**
     * Stop a running SSR server before starting.
     *
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console I/O
     * @return void
     */
    protected function stopSsr(Arguments $args, ConsoleIo $io): void
    {
        $command = new StopSsrCommand();
        $command->run(['--quiet'], $io);
    }

    /**
     * Run the SSR process.
     *
     * @param list<string> $command Command list
     * @param \Cake\Console\ConsoleIo $io Console I/O
     * @return void
     */
    protected function runProcess(array $command, ConsoleIo $io): void
    {
        if ($this->runner !== null) {
            ($this->runner)($command, $io);

            return;
        }

        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (!is_resource($process)) {
            throw new SsrException('Unable to start the Inertia SSR server.');
        }

        $output = stream_get_contents($pipes[1]);
        $errorOutput = stream_get_contents($pipes[2]);

        foreach ([$pipes[1], $pipes[2]] as $pipe) {
            fclose($pipe);
        }

        proc_close($process);

        if (is_string($output) && trim($output) !== '') {
            $io->out(trim($output));
        }

        if (is_string($errorOutput) && trim($errorOutput) !== '') {
            $io->error(trim($errorOutput));
        }
    }

    /**
     * Determine if an executable exists on the system path.
     *
     * @param string $runtime Runtime name or path
     * @return bool
     */
    protected function executableFound(string $runtime): bool
    {
        if (is_file($runtime) && is_executable($runtime)) {
            return true;
        }

        $paths = explode(PATH_SEPARATOR, (string)getenv('PATH'));

        foreach ($paths as $path) {
            $candidate = rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $runtime;

            if (is_file($candidate) && is_executable($candidate)) {
                return true;
            }
        }

        return false;
    }
}
