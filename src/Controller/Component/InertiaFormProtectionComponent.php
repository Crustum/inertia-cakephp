<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Controller\Component;

use Cake\Controller\Component;
use Cake\Controller\Component\FormProtectionComponent;
use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Form\Form;
use Cake\Form\FormProtector;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\ValidatableRequest;
use Crustum\InertiaCakephp\Validation\ValidatedBy;
use Crustum\InertiaCakephp\Validation\ValidateRequest;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * FormProtection token provider for Inertia pages.
 *
 * Static Vue pages have no FormHelper, so the locked-field list cannot be
 * built at render time. This component owns both sides of the contract:
 * the bypass allowlist handed to the tamper component on the way in and
 * the token handed to the page on the way out.
 *
 * Two field sources, one component. Actions with a request-object parameter
 * derive their bypasses from that class: validator field names plus the
 * owning table columns and `BelongsToMany` `_ids` keys, so adding a field
 * to the request or the schema needs no controller change. Actions listed in
 * the `fields` setting keep explicit locked tokens exactly as configured.
 */
class InertiaFormProtectionComponent extends Component
{
    /**
     * Default configuration.
     *
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'fields' => [],
        'viewVar' => 'formToken',
    ];

    /**
     * Actions already granted bypasses for the current request.
     *
     * @var array<string, bool>
     */
    protected array $_applied = [];

    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->applyBypasses();
    }

    /**
     * Grant bypasses before the tamper component validates.
     *
     * Covers the load order where this component runs first: both hooks are
     * idempotent per action, so exactly one of them wins per request.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Startup event
     * @return void
     */
    public function startup(EventInterface $event): void
    {
        $this->applyBypasses();
    }

    /**
     * Expose the page token for the current action.
     *
     * request actions receive a generic token: field names travel in the
     * bypass allowlist, so the token only binds the URL and the session.
     * Configured actions receive locked tokens exactly as configured.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Before render event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        $controller = $this->getController();
        $action = (string)$controller->getRequest()->getParam('action');
        $locked = $this->lockedFields($action);
        if ($locked === null) {
            return;
        }

        $controller->set(
            (string)$this->getConfig('viewVar'),
            $this->buildTokenData($controller, $locked),
        );
    }

    /**
     * Locked token fields for the action, null when no token applies.
     *
     * Configured actions use their preset. request actions use a generic token.
     * Anything else stays tokenless.
     *
     * @param string $action Action name
     * @return array<int, string>|null Locked fields or null
     */
    protected function lockedFields(string $action): ?array
    {
        $preset = $this->getConfig('fields');
        if (is_array($preset) && array_key_exists($action, $preset) && is_array($preset[$action])) {
            return array_values($preset[$action]);
        }

        if ($this->requestClass($this->getController(), $action) !== null) {
            return [];
        }

        return null;
    }

    /**
     * Grant the tamper component its bypass allowlist for request actions.
     *
     * Runs from both initialize and startup to stay ahead of the tamper
     * component regardless of load order. Configured actions are skipped:
     * their locked tokens already carry the exact contract.
     *
     * @return void
     */
    protected function applyBypasses(): void
    {
        $controller = $this->getController();
        $action = (string)$controller->getRequest()->getParam('action');
        if (isset($this->_applied[$action])) {
            return;
        }

        $preset = $this->getConfig('fields');
        if (is_array($preset) && array_key_exists($action, $preset)) {
            return;
        }

        if (!$controller->components()->has('FormProtection')) {
            return;
        }

        $requestClass = $this->requestClass($controller, $action);
        if ($requestClass === null) {
            return;
        }

        $fields = $this->requestFields($controller, $action, $requestClass);
        if ($fields === []) {
            return;
        }

        $formProtection = $controller->components()->get('FormProtection');
        if ($formProtection instanceof FormProtectionComponent) {
            $formProtection->unlockFields($fields);
        }

        $this->_applied[$action] = true;
    }

    /**
     * Resolve the request-object class for the action, if any.
     *
     * Accepts the explicit attribute with an optional class override and
     * the bare contract type-hint handled by the validating factory.
     *
     * @param \Cake\Controller\Controller $controller Controller
     * @param string $action Action name
     * @return class-string<\Crustum\InertiaCakephp\Validation\ValidatableRequest>|null request class
     */
    protected function requestClass(Controller $controller, string $action): ?string
    {
        if (!method_exists($controller, $action)) {
            return null;
        }

        $method = new ReflectionMethod($controller, $action);
        foreach ($method->getParameters() as $parameter) {
            foreach ($parameter->getAttributes(ValidateRequest::class) as $attribute) {
                $arguments = $attribute->getArguments();
                $class = $arguments['class'] ?? $arguments[0] ?? null;
                if (is_string($class) && $class !== '' && is_subclass_of($class, ValidatableRequest::class)) {
                    return $class;
                }
            }

            $type = $parameter->getType();
            if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            $name = $type->getName();
            if ($name !== ValidatableRequest::class && is_subclass_of($name, ValidatableRequest::class)) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Bypass field names for a request-object class.
     *
     * Validator names cover virtual inputs; table columns cover rule-less
     * tables; association keys cover multi-selects. All three are optional
     * on submit, so schema drift never breaks an older page.
     *
     * @param \Cake\Controller\Controller $controller Controller
     * @param string $action Action name
     * @param class-string<\Crustum\InertiaCakephp\Validation\ValidatableRequest> $requestClass request class
     * @return array<int, string> Field names
     */
    protected function requestFields(Controller $controller, string $action, string $requestClass): array
    {
        $request = $requestClass::createFromArray([]);
        $source = $this->requestSource($controller, $action);
        if ($source instanceof ValidatedBy && $request instanceof RequestData) {
            $request = $request->withSource($source);
        }

        $rules = $request->validator();
        if ($rules instanceof Form) {
            $rules = $rules->getValidator();
        }

        $fields = [];
        foreach ($rules as $field => $set) {
            $fields[] = (string)$field;
        }

        foreach ($this->tableFields($controller, $action, $requestClass) as $field) {
            $fields[] = $field;
        }

        return array_values(array_unique($fields));
    }

    /**
     * Resolve the rule source declared for an action.
     *
     * Attribute parameters win over the class attribute; hand-written
     * request objects without either contribute nothing.
     *
     * @param \Cake\Controller\Controller $controller Controller
     * @param string $action Action name
     * @return \Crustum\InertiaCakephp\Validation\ValidatedBy|null Rule source
     */
    protected function requestSource(Controller $controller, string $action): ?ValidatedBy
    {
        if (!method_exists($controller, $action)) {
            return null;
        }

        $requestClass = null;
        $method = new ReflectionMethod($controller, $action);
        foreach ($method->getParameters() as $parameter) {
            foreach ($parameter->getAttributes(ValidateRequest::class) as $attribute) {
                $arguments = $attribute->getArguments();
                $table = $arguments['table'] ?? null;
                $form = $arguments['form'] ?? null;
                if ($table !== null || $form !== null) {
                    return RequestData::sourceFromConfig(
                        is_string($table) ? $table : null,
                        is_string($arguments['set'] ?? null) ? $arguments['set'] : 'default',
                        is_string($form) ? $form : null,
                        'action ' . $action,
                    );
                }

                $class = $arguments['class'] ?? $arguments[0] ?? null;
                if (is_string($class) && $class !== '') {
                    $requestClass = $class;
                }
            }

            if ($requestClass === null) {
                $type = $parameter->getType();
                if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                    $name = $type->getName();
                    if ($name !== ValidatableRequest::class) {
                        $requestClass = $name;
                    }
                }
            }
        }

        if ($requestClass === null || !is_a($requestClass, RequestData::class, true)) {
            return null;
        }

        return $requestClass::sourceFor($requestClass);
    }

    /**
     * Submittable table fields for a table-backed request object.
     *
     * Mirrors the baked form inputs: every column except the primary key
     * and the timestamp columns, plus one `_ids` key per `BelongsToMany`
     * association. Non-table requests contribute nothing here.
     *
     * @param \Cake\Controller\Controller $controller Controller
     * @param string $action Action name
     * @param class-string<\Crustum\InertiaCakephp\Validation\ValidatableRequest> $requestClass request class
     * @return array<int, string> Field names
     */
    protected function tableFields(Controller $controller, string $action, string $requestClass): array
    {
        $alias = $this->tableAlias($controller, $action, $requestClass);
        if ($alias === null) {
            return [];
        }

        $table = TableRegistry::getTableLocator()->get($alias);
        $primary = (array)$table->getPrimaryKey();

        $fields = [];
        foreach ($table->getSchema()->columns() as $column) {
            if (in_array($column, $primary, true)) {
                continue;
            }

            if (in_array($column, ['created', 'modified', 'updated'], true)) {
                continue;
            }

            $fields[] = $column;
        }

        foreach ($table->associations()->getByType('BelongsToMany') as $association) {
            $fields[] = $association->getProperty() . '._ids';
        }

        return $fields;
    }

    /**
     * Resolve the registry alias for a table-backed request object.
     *
     * Request objects without a table source contribute nothing here.
     *
     * @param \Cake\Controller\Controller $controller Controller
     * @param string $action Action name
     * @param class-string<\Crustum\InertiaCakephp\Validation\ValidatableRequest> $requestClass request class
     * @return string|null Registry alias
     */
    protected function tableAlias(Controller $controller, string $action, string $requestClass): ?string
    {
        if (!is_a($requestClass, RequestData::class, true)) {
            return null;
        }

        $source = $this->requestSource($controller, $action);
        if (!$source instanceof ValidatedBy || !is_string($source->table) || $source->table === '') {
            return null;
        }

        return $requestClass::registryAlias($source);
    }

    /**
     * Build a token binding the URL and the session to the locked fields.
     *
     * Mirrors the controller sugar so pages keep working without locked
     * inputs: the session id is read after ensuring a started
     * session, and the debug part only ships in debug mode.
     *
     * @param \Cake\Controller\Controller $controller Controller
     * @param array<int, string> $fields Locked field names
     * @return array{fields: string, unlocked: string, debug?: string} Token data
     */
    protected function buildTokenData(Controller $controller, array $fields): array
    {
        $protector = new FormProtector();
        foreach ($fields as $field) {
            $protector->addField($field);
        }

        $request = $controller->getRequest();
        $session = $request->getSession();
        $session->start();

        $token = $protector->buildTokenData(
            Router::url($request->getRequestTarget()),
            $session->id(),
        );
        if (!Configure::read('debug')) {
            unset($token['debug']);
        }

        return $token;
    }
}
