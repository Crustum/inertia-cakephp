<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Controller;

use Cake\Core\Configure;
use Cake\Form\FormProtector;
use Cake\Http\Response;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Page\Page;
use Crustum\InertiaCakephp\Page\PageFactory;
use Crustum\InertiaCakephp\Support\EntityForm;
use Crustum\InertiaCakephp\Support\Header;

/**
 * Inertia controller sugar.
 *
 * Explicit rendering for custom cases. The default path is glue-free:
 * actions set view vars and the application view (with `InertiaViewTrait`)
 * builds the page by convention. This trait never replaces the view class,
 * so host `AppView` integrations (helpers, layout, events) are preserved.
 * Controllers defining their own `render()` keep it: the class method wins
 * over the trait method.
 */
trait ControllerTrait
{
    /**
     * Render an Inertia page for a custom case.
     *
     * Defers page building to rendering: the component and props are stored
     * as view vars and the page is built by convention in `render()`, so
     * `Controller.beforeRender` listeners (shared props) always run first.
     * Building the page in the action would freeze it before those shares
     * exist. Returns null so the controller renders normally.
     *
     * @param string|null $component Component name, null for the shared factory
     * @param array<array-key, mixed> $props Props
     * @phpstan-return ($component is null ? \Crustum\InertiaCakephp\Page\PageFactory : null)
     * @return \Crustum\InertiaCakephp\Page\PageFactory|null
     */
    public function inertia(?string $component = null, array $props = []): ?PageFactory
    {
        $factory = Inertia::getInstance();

        if ($component === null) {
            return $factory;
        }

        /** @var \Cake\Controller\Controller $this */
        $this->viewBuilder()->setOption('inertia', true);
        if ($this->getRequest()->getHeaderLine(Header::INERTIA) === '') {
            // Single shared mount template (templates/Inertia/<root view>),
            // rendered inside the application's layout like any other view.
            // No per-controller copies: the layout is resolved by Cake
            // conventions (app default, overridable per controller).
            $this->viewBuilder()->setTemplatePath('Inertia');
            $this->viewBuilder()->setTemplate($factory->getRootView());
        }

        $this->set('component', $component);
        $this->set($props);

        return null;
    }

    /**
     * Build a FormProtection token for the given target URL and fields.
     *
     * The page submits it as `_Token` hidden inputs; the component validates
     * it untouched, so tamper protection stays fully enabled, no unlocks.
     * Session handling stays in framework code: the id is read after
     * ensuring a started session, mirroring the component, so generation
     * and validation always observe the same id. The `debug` part is only
     * valid in debug mode and omitted otherwise.
     *
     * @param string $url Form target URL
     * @param array<int, string> $fields Locked field names
     * @return array{fields: string, unlocked: string, debug?: string}
     */
    public function formTokenData(string $url, array $fields): array
    {
        $protector = new FormProtector();
        foreach ($fields as $field) {
            $protector->addField($field);
        }

        /** @var \Cake\Controller\Controller $this */
        $session = $this->getRequest()->getSession();
        $session->start();

        $token = $protector->buildTokenData($url, $session->id());
        if (!Configure::read('debug')) {
            unset($token['debug']);
        }

        return $token;
    }

    /**
     * Create an Inertia location response.
     *
     * @param \Cake\Http\Response|string $url URL or redirect response
     * @return \Cake\Http\Response
     */
    public function inertiaLocation(Response|string $url): Response
    {
        /** @var \Cake\Controller\Controller $this */
        return Inertia::getInstance()->location($url, $this->getRequest());
    }

    /**
     * Render the action result.
     *
     * Inertia (XHR) visits receive the JSON page directly: convention
     * actions fall through to view rendering, which only produces the HTML
     * shell — the client would show its error overlay instead of navigating.
     * Initial visits keep the stock HTML shell render. A non-200 status set
     * during the action (422 validation failures) is preserved. An explicit
     * `inertiaPage` view var wins over the convention page.
     *
     * @param string|null $template Template name
     * @param string|false|null $layout Layout name
     * @return \Cake\Http\Response
     */
    public function render(?string $template = null, string|false|null $layout = null): Response
    {
        /** @var \Cake\Controller\Controller $this */
        if ($this->getRequest()->getHeaderLine(Header::INERTIA) === '') {
            return parent::render($template, $layout);
        }

        $event = $this->dispatchEvent('Controller.beforeRender');
        if ($event->getResult() instanceof Response) {
            return $event->getResult();
        }

        if ($event->isStopped()) {
            return $this->getResponse();
        }

        $vars = $this->viewBuilder()->getVars();
        $explicit = $vars['inertiaPage'] ?? null;
        if ($explicit instanceof Page) {
            $page = $explicit;
        } else {
            $props = [];
            foreach ($vars as $name => $value) {
                if (str_starts_with($name, '_') || in_array($name, ['component', 'inertiaPage', 'page'], true)) {
                    continue;
                }

                $props[$name] = $value;
            }

            $component = $vars['component'] ?? null;
            if (!is_string($component) || $component === '') {
                $component = sprintf(
                    '%s/%s',
                    (string)$this->getRequest()->getParam('controller'),
                    ucwords((string)$this->getRequest()->getParam('action')),
                );
            }

            foreach (EntityForm::collect($vars) as $key => $value) {
                $props[$key] = $value;
            }

            $page = Inertia::getInstance()->render($component, $props);
        }

        $response = Inertia::getInstance()->toCakeResponse($page, $this->getRequest());
        $status = $this->getResponse()->getStatusCode();

        return $status === 200 ? $response : $response->withStatus($status);
    }
}
