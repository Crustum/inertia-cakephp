<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\View;

use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Page\Page;
use Crustum\InertiaCakephp\Support\EntityForm;

/**
 * Inertia view trait.
 *
 * Add to the application view class to keep host integrations
 * (helpers from `AppView::initialize()`, layout, events) while gaining
 * Inertia page building by convention (`{Controller}/{action}`,
 * props from view vars):
 *
 * ```php
 * class AppView extends View
 * {
 *     use InertiaViewTrait;
 * }
 * ```
 */
trait InertiaViewTrait
{
    /**
     * View vars excluded from page props.
     *
     * @var array<int, string>
     */
    protected array $reservedVars = ['component', 'inertiaPage', 'page'];

    /**
     * Render the root template with the page.
     *
     * Error rendering bypasses page building and renders stock: building
     * an Inertia page during error handling is wasted work on a degenerate
     * request state, and any throw there recurses the error renderer until
     * memory exhaustion. Explicit view names render untouched; the
     * convention path (null view) targets the shared root template under
     * `templates/Inertia/`, mirroring `ControllerTrait::inertia()`.
     *
     * @param string|null $view View name
     * @param string|false|null $layout Layout name
     * @return string
     */
    public function render(?string $view = null, string|false|null $layout = null): string
    {
        $template = $view ?? $this->getTemplate();
        if ($template !== '' && str_starts_with($template, 'error')) {
            return parent::render($view, $layout);
        }

        if ((string)$this->getRequest()->getParam('controller') === 'Error') {
            return parent::render($view, $layout);
        }

        if ($this->getTemplatePath() === 'Error') {
            return parent::render($view, $layout);
        }

        if (!$this->isInertia()) {
            return parent::render($view, $layout);
        }

        $request = $this->getRequest();

        $page = $this->buildPage($request);

        $this->set('page', $page);

        if ($view === null) {
            $this->setTemplatePath('Inertia');
            $view = $this->rootView();
        }

        return parent::render($view, $layout);
    }

    /**
     * Determine if the view should build an Inertia page.
     *
     * Single AppView stays default for mixed apps. The controller
     * marker (`inertia()` option) or an explicit page
     * (`component` / `inertiaPage` var) opts in, no view class switch.
     *
     * @return bool
     */
    protected function isInertia(): bool
    {
        if ($this->getConfig('inertia') !== null) {
            return (bool)$this->getConfig('inertia');
        }

        return $this->get('component') !== null || $this->get('inertiaPage') !== null;
    }

    /**
     * Get the root view name.
     *
     * @return string
     */
    protected function rootView(): string
    {
        return Inertia::getInstance()->getRootView();
    }

    /**
     * Build the page array from the explicit page or view vars.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<string, mixed>
     */
    protected function buildPage(ServerRequest $request): array
    {
        $explicit = $this->get('inertiaPage');

        if ($explicit instanceof Page) {
            return $explicit->toArray($request);
        }

        $props = [];
        foreach ($this->viewVars as $name => $value) {
            if (str_starts_with($name, '_') || in_array($name, $this->reservedVars, true)) {
                continue;
            }

            $props[$name] = $value;
        }

        foreach (EntityForm::collect($this->viewVars) as $key => $value) {
            $props[$key] = $value;
        }

        return Inertia::getInstance()->render($this->getComponentName(), $props)->toArray($request);
    }

    /**
     * Get the component name from the `component` view var or the controller/action convention.
     *
     * @return string
     */
    protected function getComponentName(): string
    {
        $component = $this->get('component');

        if (is_string($component) && $component !== '') {
            return $component;
        }

        return sprintf(
            '%s/%s',
            (string)$this->getRequest()->getParam('controller'),
            ucwords((string)$this->getRequest()->getParam('action')),
        );
    }
}
