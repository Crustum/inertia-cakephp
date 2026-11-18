<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\View;

use Cake\View\JsonView;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Support\Header;

/**
 * Inertia JSON view.
 *
 * Serializes the Inertia page for client-side visits.
 */
class InertiaJsonView extends JsonView
{
    /**
     * Render the page as JSON.
     *
     * @param string|null $view View name
     * @param string|false|null $layout Layout name
     * @return string
     */
    public function render(?string $view = null, string|false|null $layout = null): string
    {
        $request = $this->getRequest();

        $only = array_filter(array_map(
            trim(...),
            explode(',', $request->getHeaderLine(Header::PARTIAL_ONLY)),
        ));

        $props = [];
        foreach ($only !== [] ? $only : array_keys($this->viewVars) as $name) {
            if (!array_key_exists($name, $this->viewVars)) {
                continue;
            }

            $props[$name] = $this->viewVars[$name];
        }

        $page = Inertia::getInstance()->render($this->getComponentName(), $props)->toArray($request);

        $this->setConfig('serialize', 'page');
        $this->set('page', $page);

        return parent::render($view, $layout);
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
            unset($this->viewVars['component']);

            return $component;
        }

        return sprintf(
            '%s/%s',
            (string)$this->getRequest()->getParam('controller'),
            ucwords((string)$this->getRequest()->getParam('action')),
        );
    }
}
