<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Command;

use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\Core\Configure;
use Crustum\InertiaCakephp\Command\StartSsrCommand;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;

/**
 * Start SSR command test.
 */
class StartSsrCommandTest extends InertiaTestCase
{
    /**
     * Reset config after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Configure::delete('InertiaCakephp.ssr');

        parent::tearDown();
    }

    /**
     * Run the command.
     *
     * @param array<int, string> $argv Arguments
     * @param callable|null $runner Process runner
     * @param \Cake\Console\ConsoleIo|null $io Console I/O
     * @return array{exit: int|null, out: \Cake\Console\TestSuite\StubConsoleOutput, err: \Cake\Console\TestSuite\StubConsoleOutput}
     */
    protected function runCommand(array $argv = ['start-ssr'], ?callable $runner = null, ?ConsoleIo $io = null): array
    {
        $command = new StartSsrCommand();
        $command->setRunner($runner ?? function (array $command): void {
        });

        $out = new StubConsoleOutput();
        $err = new StubConsoleOutput();
        $io ??= new ConsoleIo($out, $err);
        $exit = $command->run($argv, $io);

        return ['exit' => $exit, 'out' => $out, 'err' => $err];
    }

    /**
     * Error when SSR is disabled.
     *
     * @return void
     */
    public function testErrorWhenSsrIsDisabled(): void
    {
        Configure::write('InertiaCakephp.ssr.enabled', false);

        $result = $this->runCommand();

        $this->assertSame(StartSsrCommand::CODE_ERROR, $result['exit']);
        $this->assertContains(
            '<error>Inertia SSR is not enabled. Enable it via the `InertiaCakephp.ssr.enabled` config option.</error>',
            $result['err']->messages(),
        );
    }

    /**
     * Error when the configured bundle is not found.
     *
     * @return void
     */
    public function testErrorWhenConfiguredBundleNotFound(): void
    {
        Configure::write('InertiaCakephp.ssr.enabled', true);
        Configure::write('InertiaCakephp.ssr.bundle', '/nonexistent/path/ssr.mjs');

        $result = $this->runCommand();

        $this->assertSame(StartSsrCommand::CODE_ERROR, $result['exit']);
        $this->assertContains(
            '<error>Inertia SSR bundle not found at the configured path: "/nonexistent/path/ssr.mjs"</error>',
            $result['err']->messages(),
        );
    }

    /**
     * Error when no bundle is configured and detection fails.
     *
     * @return void
     */
    public function testErrorWhenNoBundleAndDetectionFails(): void
    {
        Configure::write('InertiaCakephp.ssr.enabled', true);
        Configure::write('InertiaCakephp.ssr.bundle');

        $result = $this->runCommand();

        $this->assertSame(StartSsrCommand::CODE_ERROR, $result['exit']);
        $this->assertContains(
            '<error>Inertia SSR bundle not found. Set the correct Inertia SSR bundle path in your `InertiaCakephp.ssr.bundle` config.</error>',
            $result['err']->messages(),
        );
    }

    /**
     * Error when the runtime cannot be found.
     *
     * @return void
     */
    public function testErrorWhenRuntimeCannotBeFound(): void
    {
        Configure::write('InertiaCakephp.ssr.enabled', true);
        Configure::write('InertiaCakephp.ssr.bundle', TESTS . 'TestApp' . DS . 'Support' . DS . 'ssr-bundle.js');
        Configure::write('InertiaCakephp.ssr.ensure_runtime_exists', true);

        $result = $this->runCommand(['start-ssr', '--runtime', 'definitely-not-a-runtime-xyz']);

        $this->assertSame(StartSsrCommand::CODE_ERROR, $result['exit']);
        $this->assertContains(
            '<error>SSR runtime "definitely-not-a-runtime-xyz" could not be found.</error>',
            $result['err']->messages(),
        );
    }

    /**
     * Starts the server with the configured bundle and runtime.
     *
     * @return void
     */
    public function testStartsServerWithBundleAndRuntime(): void
    {
        Configure::write('InertiaCakephp.ssr.enabled', true);
        Configure::write('InertiaCakephp.ssr.bundle', $bundle = TESTS . 'TestApp' . DS . 'Support' . DS . 'ssr-bundle.js');

        $seen = null;
        $result = $this->runCommand(
            ['start-ssr', '--runtime', 'node', '--no-stop-before-start'],
            function (array $command) use (&$seen): void {
                $seen = $command;
            },
        );

        $this->assertSame(StartSsrCommand::CODE_SUCCESS, $result['exit']);
        $this->assertSame(['node', $bundle], $seen);
    }
}
