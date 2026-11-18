<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Ssr;

/**
 * SSR response value object.
 */
class Response
{
    /**
     * The HTML head content from server-side rendering.
     *
     * @var string
     */
    public string $head;

    /**
     * The HTML body content from server-side rendering.
     *
     * @var string
     */
    public string $body;

    /**
     * Create a new SSR response instance.
     *
     * @param string $head Head content
     * @param string $body Body content
     */
    public function __construct(string $head, string $body)
    {
        $this->head = $head;
        $this->body = $body;
    }
}
