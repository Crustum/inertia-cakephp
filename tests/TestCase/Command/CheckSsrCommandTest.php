<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Command;

use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\Core\Container;
use Crustum\InertiaCakephp\Command\CheckSsrCommand;
use Crustum\InertiaCakephp\Ssr\Gateway;
use Crustum\InertiaCakephp\Ssr\HasHealthCheck;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use TestApp\Support\FakeGateway;

/**
 * Check SSR command test.
 */
class CheckSsrCommandTest extends InertiaTestCase
{
    /**
     * Run the command and return output.
     *
     * @param \Crustum\InertiaCakephp\Ssr\Gateway $gateway Gateway
     * @return array{exit: int|null, messages: array<int, string>}
     */
    protected function runCommand(Gateway $gateway): array
    {
        $container = new Container();
        $container->add(Gateway::class, $gateway);
        ContainerRegistry::setInstance($container);

        $out = new StubConsoleOutput();
        $io = new ConsoleIo($out, $out);
        $exit = (new CheckSsrCommand())->run(['check-ssr'], $io);

        return ['exit' => $exit, 'messages' => $out->messages()];
    }

    /**
     * Success on a healthy SSR server.
     *
     * @return void
     */
    public function testSuccessOnHealthyServer(): void
    {
        $gateway = new class extends FakeGateway implements HasHealthCheck {
            /**
             * Determine if the SSR server is healthy.
             *
             * @return bool
             */
            public function isHealthy(): bool
            {
                return true;
            }
        };

        $result = $this->runCommand($gateway);

        $this->assertSame(CheckSsrCommand::CODE_SUCCESS, $result['exit']);
        $this->assertContains('Inertia SSR server is running.', $result['messages']);
    }

    /**
     * Failure on an unhealthy SSR server.
     *
     * @return void
     */
    public function testFailureOnUnhealthyServer(): void
    {
        $gateway = new class extends FakeGateway implements HasHealthCheck {
            /**
             * Determine if the SSR server is healthy.
             *
             * @return bool
             */
            public function isHealthy(): bool
            {
                return false;
            }
        };

        $result = $this->runCommand($gateway);

        $this->assertSame(CheckSsrCommand::CODE_ERROR, $result['exit']);
        $this->assertContains('<error>Inertia SSR server is not running.</error>', $result['messages']);
    }

    /**
     * Failure on an unsupported gateway.
     *
     * @return void
     */
    public function testFailureOnUnsupportedGateway(): void
    {
        $result = $this->runCommand(new FakeGateway());

        $this->assertSame(CheckSsrCommand::CODE_ERROR, $result['exit']);
        $this->assertContains('<error>The SSR gateway does not support health checks.</error>', $result['messages']);
    }
}
