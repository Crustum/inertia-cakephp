<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\View\Helper;

use Cake\View\Helper;
use Crustum\InertiaCakephp\Ssr\Gateway;
use Crustum\InertiaCakephp\Ssr\Response;
use Crustum\InertiaCakephp\Ssr\SsrState;
use Crustum\InertiaCakephp\Support\ContainerRegistry;

/**
 * Inertia helper.
 *
 * Renders the root element with the page data and the head content,
 * using server-side rendering when enabled.
 *
 * @extends \Cake\View\Helper<\Cake\View\View>
 */
class InertiaHelper extends Helper
{
    /**
     * Request-scoped SSR state cache.
     *
     * @var \Crustum\InertiaCakephp\Ssr\SsrState|null
     */
    protected ?SsrState $ssrState = null;

    /**
     * Render the root element with the page data.
     *
     * @param array<string, mixed> $page Page data
     * @param string $id Root element id
     * @return string
     */
    public function root(array $page, string $id = 'app'): string
    {
        $ssr = $this->ssrState()->setPage($page)->dispatch();

        if ($ssr instanceof Response) {
            return $ssr->body;
        }

        $json = (string)json_encode($page, JSON_HEX_TAG);

        return sprintf(
            '<script data-page="%s" type="application/json">%s</script><div id="%s"></div>',
            h($id),
            $json,
            h($id),
        );
    }

    /**
     * Render the head content.
     *
     * @param array<string, mixed> $page Page data
     * @param string $slot Fallback content when SSR is disabled
     * @return string
     */
    public function head(array $page, string $slot = ''): string
    {
        $ssr = $this->ssrState()->setPage($page)->dispatch();

        if ($ssr instanceof Response) {
            return $ssr->head;
        }

        return $slot;
    }

    /**
     * Get the request-scoped SSR state.
     *
     * @return \Crustum\InertiaCakephp\Ssr\SsrState
     */
    protected function ssrState(): SsrState
    {
        if ($this->ssrState instanceof SsrState) {
            return $this->ssrState;
        }

        $container = ContainerRegistry::getInstance();

        if ($container->has(SsrState::class)) {
            $state = $container->get(SsrState::class);
            assert($state instanceof SsrState);

            return $this->ssrState = $state;
        }

        return $this->ssrState = new SsrState($container->get(Gateway::class));
    }
}
