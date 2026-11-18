<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Controller;

use Cake\Controller\Component\FormProtectionComponent;
use Cake\Controller\Controller;
use Cake\Controller\ControllerFactory;
use Cake\Controller\Exception\InvalidParameterException;
use Cake\Http\ServerRequest;
use Closure;
use Crustum\InertiaCakephp\Precognition\Precognition;
use Crustum\InertiaCakephp\Validation\ValidatableRequest;
use Crustum\InertiaCakephp\Validation\ValidateRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionFunction;
use ReflectionNamedType;

/**
 * Validating controller factory with precognition support.
 *
 * Drop-in replacement for the core factory, passed to the application
 * constructor. Argument resolution mirrors the core order — attributes,
 * then the `ValidatableRequest` contract branch, then container DI, passed
 * params, defaults with coercion — with a single inserted branch, nothing
 * else copied by drift. On `Precognition: true` the routed action is never
 * invoked: arguments resolve (validating and throwing 422 on failure) and
 * the request ends as an empty success instead.
 */
final class ValidatingControllerFactory extends ControllerFactory
{
    /**
     * Invoke the action or abort precognitive validation.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request instance.
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        assert($request instanceof ServerRequest);

        if (!$this->isAttemptingPrecognition($request)) {
            return $this->withVary(parent::handle($request));
        }

        $controller = $this->controller;
        $request = $request->withAttribute('precognitive', true);
        $controller->setRequest($request);

        $this->skipTamperCheck($controller);

        $result = $controller->startupProcess();

        if ($result instanceof ResponseInterface) {
            return $this->withVary($result);
        }

        $action = $controller->getAction();
        $this->getActionArgs(
            $action,
            array_values((array)$request->getParam('pass')),
        );

        return $this->withVary(Precognition::success());
    }

    /**
     * Get the arguments for the controller action invocation.
     *
     * Core resolution order with one inserted branch: attributes first, then
     * plain `ValidatableRequest` type-hints (zero-declaration binding,
     * validated through the shared attribute routine), then container DI,
     * passed params, and defaults exactly as the core resolves them.
     *
     * @param \Closure $action Controller action.
     * @param array<array-key, mixed> $passedParams Params passed by the router.
     * @return array<array-key, mixed>
     */
    protected function getActionArgs(Closure $action, array $passedParams): array
    {
        $resolved = [];
        $function = new ReflectionFunction($action);
        $request = $this->controller->getRequest();
        foreach ($function->getParameters() as $parameter) {
            $attributeValue = $this->resolveParameterAttribute($parameter, $request);
            if ($attributeValue !== null) {
                $resolved[] = $attributeValue;
                continue;
            }

            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && $this->isRequestObject($type)) {
                $resolved[] = (new ValidateRequest())->resolve($parameter, $request);
                continue;
            }

            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $typeName = $type->getName();
                if ($this->container->has($typeName)) {
                    $resolved[] = $this->container->get($typeName);
                    continue;
                }

                if ($passedParams && $passedParams[0] instanceof $typeName) {
                    $resolved[] = array_shift($passedParams);
                    continue;
                }

                if ($parameter->isDefaultValueAvailable()) {
                    $resolved[] = $parameter->getDefaultValue();
                    continue;
                }

                throw new InvalidParameterException([
                    'template' => 'missing_dependency',
                    'parameter' => $parameter->getName(),
                    'type' => $typeName,
                    'controller' => $this->controller->getName(),
                    'action' => $this->controller->getRequest()->getParam('action'),
                    'prefix' => $this->controller->getRequest()->getParam('prefix'),
                    'plugin' => $this->controller->getRequest()->getParam('plugin'),
                ]);
            }

            if ($passedParams !== []) {
                $argument = array_shift($passedParams);
                if (is_string($argument) && $type instanceof ReflectionNamedType) {
                    $typedArgument = $this->coerceStringToType($argument, $type);

                    if ($typedArgument === null) {
                        throw new InvalidParameterException([
                            'template' => 'failed_coercion',
                            'passed' => $argument,
                            'type' => $type->getName(),
                            'parameter' => $parameter->getName(),
                            'controller' => $this->controller->getName(),
                            'action' => $this->controller->getRequest()->getParam('action'),
                            'prefix' => $this->controller->getRequest()->getParam('prefix'),
                            'plugin' => $this->controller->getRequest()->getParam('plugin'),
                        ]);
                    }

                    $argument = $typedArgument;
                }

                $resolved[] = $argument;
                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                $resolved[] = $parameter->getDefaultValue();
                continue;
            }

            if ($parameter->isVariadic()) {
                continue;
            }

            throw new InvalidParameterException([
                'template' => 'missing_parameter',
                'parameter' => $parameter->getName(),
                'controller' => $this->controller->getName(),
                'action' => $this->controller->getRequest()->getParam('action'),
                'prefix' => $this->controller->getRequest()->getParam('prefix'),
                'plugin' => $this->controller->getRequest()->getParam('plugin'),
            ]);
        }

        return array_merge($resolved, $passedParams);
    }

    /**
     * Check whether a parameter type is a request object.
     *
     * @param \ReflectionNamedType $type Parameter type
     * @return bool True for instantiable contract implementations
     */
    protected function isRequestObject(ReflectionNamedType $type): bool
    {
        if ($type->isBuiltin()) {
            return false;
        }

        $name = $type->getName();

        return $name !== ValidatableRequest::class
            && class_exists($name)
            && is_subclass_of($name, ValidatableRequest::class);
    }

    /**
     * Skip the tamper check for precognitive requests.
     *
     * The action never runs, so there is no state change to protect and no
     * token longevity to depend on: stale or rotated tokens must not fail
     * background validation. CSRF stays enforced by the middleware layer.
     *
     * @param \Cake\Controller\Controller $controller Controller
     * @return void
     */
    protected function skipTamperCheck(Controller $controller): void
    {
        if (!$controller->components()->has('FormProtection')) {
            return;
        }

        $component = $controller->components()->get('FormProtection');
        if ($component instanceof FormProtectionComponent) {
            $component->setConfig('validate', false);
        }
    }

    /**
     * Determine if the request attempts precognition.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return bool
     */
    protected function isAttemptingPrecognition(ServerRequest $request): bool
    {
        return strtolower($request->getHeaderLine(Precognition::HEADER)) === 'true';
    }

    /**
     * Append the Precognition vary header, preserving existing values.
     *
     * @param \Psr\Http\Message\ResponseInterface $response Response
     * @return \Psr\Http\Message\ResponseInterface
     */
    protected function withVary(ResponseInterface $response): ResponseInterface
    {
        $vary = array_filter(array_map(
            trim(...),
            explode(',', $response->getHeaderLine('Vary')),
        ));

        if (!in_array(Precognition::HEADER, $vary, true)) {
            $vary[] = Precognition::HEADER;
        }

        return $response->withHeader('Vary', implode(', ', $vary));
    }
}
