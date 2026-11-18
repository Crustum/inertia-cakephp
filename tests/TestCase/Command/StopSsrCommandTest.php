<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Command;

use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\Core\Configure;
use Cake\Core\Container;
use Cake\Http\Client as HttpClient;
use Crustum\InertiaCakephp\Command\StopSsrCommand;
use Crustum\InertiaCakephp\Ssr\Gateway;
use Crustum\InertiaCakephp\Ssr\HttpGateway;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use TestApp\Support\FakeAdapter;

/**
 * Stop SSR command test.
 */
class StopSsrCommandTest extends InertiaTestCase
{
    /**
     * Run the command.
     *
     * @param array<int, string> $argv Arguments
     * @param \Cake\Http\Client|null $client HTTP client
     * @return array{exit: int|null, messages: array<int, string>, errors: array<int, string>}
     */
    protected function runCommand(array $argv = ['stop-ssr'], ?HttpClient $client = null): array
    {
        Configure::write('InertiaCakephp.ssr.url', 'http://127.0.0.1:1');

        $container = new Container();
        $container->add(Gateway::class, new HttpGateway());
        ContainerRegistry::setInstance($container);

        $command = new StopSsrCommand();

        if ($client instanceof HttpClient) {
            $command->setClient($client);
        }

        $out = new StubConsoleOutput();
        $err = new StubConsoleOutput();
        $io = new ConsoleIo($out, $err);
        $exit = $command->run($argv, $io);

        return ['exit' => $exit, 'messages' => $out->messages(), 'errors' => $err->messages()];
    }

    /**
     * Build a faked client.
     *
     * @param \TestApp\Support\FakeAdapter $adapter Adapter
     * @return \Cake\Http\Client
     */
    protected function fakedClient(FakeAdapter $adapter): HttpClient
    {
        return new HttpClient(['adapter' => $adapter]);
    }

    /**
     * Failure when the SSR server is not running.
     *
     * @return void
     */
    public function testFailureWhenServerIsNotRunning(): void
    {
        $result = $this->runCommand();

        $this->assertSame(StopSsrCommand::CODE_ERROR, $result['exit']);
        $this->assertContains('<error>Unable to connect to Inertia SSR server.</error>', $result['errors']);
    }

    /**
     * Success when the server is not running and graceful is used.
     *
     * @return void
     */
    public function testSuccessWhenNotRunningWithGraceful(): void
    {
        $result = $this->runCommand(['stop-ssr', '--graceful']);

        $this->assertSame(StopSsrCommand::CODE_SUCCESS, $result['exit']);
        $this->assertContains('<comment>Inertia SSR server is not running.</comment>', $result['messages']);
    }

    /**
     * Failure when another service responds on the SSR URL.
     *
     * @return void
     */
    public function testFailureWhenAnotherServiceResponds(): void
    {
        $adapter = new FakeAdapter();
        $adapter->push(FakeAdapter::response('Hello from another service'));

        $result = $this->runCommand(['stop-ssr'], $this->fakedClient($adapter));

        $this->assertSame(StopSsrCommand::CODE_ERROR, $result['exit']);
        $this->assertContains('<error>Unable to connect to Inertia SSR server.</error>', $result['errors']);
    }

    /**
     * Failure when another service responds and graceful is used.
     *
     * @return void
     */
    public function testFailureWhenAnotherServiceRespondsWithGraceful(): void
    {
        $adapter = new FakeAdapter();
        $adapter->push(FakeAdapter::response('Hello from another service'));

        $result = $this->runCommand(['stop-ssr', '--graceful'], $this->fakedClient($adapter));

        $this->assertSame(StopSsrCommand::CODE_ERROR, $result['exit']);
        $this->assertContains('<error>Unable to connect to Inertia SSR server.</error>', $result['errors']);
    }

    /**
     * Success when the server stops.
     *
     * @return void
     */
    public function testSuccessWhenServerStops(): void
    {
        $adapter = new FakeAdapter();
        $adapter->push(FakeAdapter::response(''));

        $result = $this->runCommand(['stop-ssr'], $this->fakedClient($adapter));

        $this->assertSame(StopSsrCommand::CODE_SUCCESS, $result['exit']);
        $this->assertContains('Inertia SSR server stopped.', $result['messages']);
    }
}
