<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Ssr;

/**
 * SSR state, request-scoped via the container.
 */
class SsrState
{
    /**
     * The page data for the current request.
     *
     * @var array<string, mixed>
     */
    public array $page = [];

    /**
     * The SSR response for the current request.
     *
     * @var \Crustum\InertiaCakephp\Ssr\Response|null
     */
    public ?Response $response = null;

    /**
     * Whether the SSR gateway has been dispatched.
     *
     * @var bool
     */
    protected bool $dispatched = false;

    /**
     * Create a new SSR state instance.
     *
     * @param \Crustum\InertiaCakephp\Ssr\Gateway $gateway SSR gateway
     */
    public function __construct(protected Gateway $gateway)
    {
    }

    /**
     * Set the page data for the current request.
     *
     * @param array<string, mixed> $page Page data
     * @return static
     */
    public function setPage(array $page): static
    {
        if ($page !== $this->page) {
            $this->dispatched = false;
            $this->response = null;
        }

        $this->page = $page;

        return $this;
    }

    /**
     * Dispatch the page to the SSR gateway, or return the cached response.
     *
     * @return \Crustum\InertiaCakephp\Ssr\Response|null
     */
    public function dispatch(): ?Response
    {
        if (!$this->dispatched) {
            $this->dispatched = true;
            $this->response = $this->gateway->dispatch($this->page);
        }

        return $this->response;
    }
}
