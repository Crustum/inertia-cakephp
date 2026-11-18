<?php
declare(strict_types=1);

namespace TestApp\Support;

use Cake\Http\Client\AdapterInterface;
use Cake\Http\Client\Response as ClientResponse;
use Psr\Http\Message\RequestInterface;
use Throwable;

/**
 * Queue fake HTTP adapter stub.
 */
class FakeAdapter implements AdapterInterface
{
    /**
     * Queued responses or throwables.
     *
     * @var array<int, \Cake\Http\Client\Response|\Throwable>
     */
    protected array $queue = [];

    /**
     * Sent requests.
     *
     * @var array<int, \Psr\Http\Message\RequestInterface>
     */
    public array $sent = [];

    /**
     * Sent options.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $optionsSent = [];

    /**
     * Queue a response or throwable.
     *
     * @param \Cake\Http\Client\Response|\Throwable $response Response or throwable
     * @return void
     */
    public function push(ClientResponse|Throwable $response): void
    {
        $this->queue[] = $response;
    }

    /**
     * Send a request and get a response back.
     *
     * @param \Psr\Http\Message\RequestInterface $request Request
     * @param array<string, mixed> $options Options
     * @return array<\Cake\Http\Client\Response>
     */
    public function send(RequestInterface $request, array $options): array
    {
        $this->sent[] = $request;
        $this->optionsSent[] = $options;

        $next = array_shift($this->queue);

        if ($next instanceof Throwable) {
            throw $next;
        }

        assert($next instanceof ClientResponse);

        return [$next];
    }

    /**
     * Build a client response.
     *
     * @param string $body Body
     * @param int $status Status code
     * @return \Cake\Http\Client\Response
     */
    public static function response(string $body, int $status = 200): ClientResponse
    {
        return (new ClientResponse([], $body))->withStatus($status);
    }
}
