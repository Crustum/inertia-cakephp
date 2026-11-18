<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Closure;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use InvalidArgumentException;
use ReflectionFunction;
use ReflectionNamedType;

/**
 * Resolves callables trait.
 *
 * Cake port of container call: zero-arg callables run directly,
 * class dependencies resolve from the container registry
 * (the application registers the current request there per request),
 * `ServerRequest` falls back to the request cycle outside one.
 */
trait ResolvesCallablesTrait
{
    /**
     * Call the given value if callable, injecting dependencies.
     *
     * @param mixed $value Value to resolve
     * @return mixed
     */
    protected function resolveCallable(mixed $value): mixed
    {
        if (!$this->useAsCallable($value)) {
            return $value;
        }

        $reflection = new ReflectionFunction(Closure::fromCallable($value));
        if ($reflection->getNumberOfParameters() === 0) {
            return $value();
        }

        $container = ContainerRegistry::getInstance();
        $args = [];
        foreach ($reflection->getParameters() as $param) {
            $type = $param->getType();
            $typeName = $type instanceof ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
            if ($typeName !== null && $container->has($typeName)) {
                $args[] = $container->get($typeName);
            } elseif ($typeName !== null && is_a($typeName, ServerRequest::class, true)) {
                $args[] = $this->currentRequest();
            } elseif ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
            } elseif ($param->allowsNull()) {
                $args[] = null;
            } else {
                throw new InvalidArgumentException(sprintf(
                    'Unable to resolve parameter [%s] for callable.',
                    $param->getName(),
                ));
            }
        }

        return $value(...$args);
    }

    /**
     * Get the current request, falling back outside a request cycle.
     *
     * @return \Cake\Http\ServerRequest
     */
    protected function currentRequest(): ServerRequest
    {
        return Router::getRequest() ?? new ServerRequest();
    }

    /**
     * Determine if the given value is callable, but not a string.
     *
     * @param mixed $value Value to check
     * @return bool
     */
    protected function useAsCallable(mixed $value): bool
    {
        return is_object($value) && is_callable($value);
    }
}
