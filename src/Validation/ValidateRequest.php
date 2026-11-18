<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Validation;

use Attribute;
use Cake\Controller\Attribute\Enum\RequestToDtoSource;
use Cake\Controller\Attribute\ParameterAttributeInterface;
use Cake\Controller\Exception\InvalidParameterException;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Precognition\Precognition;
use Crustum\InertiaCakephp\Support\Header;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Validating request-data parameter attribute.
 *
 * Explicit sibling of the core `RequestToDto`: resolves the parameter from
 * request data, requires the `ValidatableRequest` contract, validates
 * through the shared routine, and throws the shared 422 exception on
 * failure. Safe methods (display intents) and ordinary Inertia page visits
 * resolve without validating — the action owns the page flow there, while
 * precognitive visits and plain API posts keep the validating short-circuit.
 * Plain type-hints need no attribute — the validating factory applies the
 * same routine with the automatic source.
 *
 * Rule sources may ride on the attribute itself: `table` with an optional
 * named `set`, or `form` for table-independent actions. Such parameters
 * require the shared `RequestData` object, which carries no source of its
 * own; on hand-written request classes they take precedence over the
 * class-level `ValidatedBy` source.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final class ValidateRequest implements ParameterAttributeInterface
{
    /**
     * @param string|null $class Request class name (optional for typed parameters)
     * @param \Cake\Controller\Attribute\Enum\RequestToDtoSource $source Data source
     * @param string|null $table Table class or registry alias
     * @param string $set Named validator set
     * @param string|null $form Form class
     */
    public function __construct(
        protected ?string $class = null,
        protected RequestToDtoSource $source = RequestToDtoSource::Auto,
        protected ?string $table = null,
        protected string $set = 'default',
        protected ?string $form = null,
    ) {
    }

    /**
     * Resolve, validate, or throw the shared validation exception.
     *
     * @param \ReflectionParameter $parameter Action parameter
     * @param \Cake\Http\ServerRequest $request Current request
     * @return \Crustum\InertiaCakephp\Validation\ValidatableRequest Valid request object
     */
    public function resolve(ReflectionParameter $parameter, ServerRequest $request): ValidatableRequest
    {
        $requestClass = $this->class;

        if ($requestClass === null) {
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $requestClass = $type->getName();
            }
        }

        if ($requestClass === null || !class_exists($requestClass) || !method_exists($requestClass, 'createFromArray')) {
            throw new InvalidParameterException([
                'template' => 'missing_dependency',
                'parameter' => $parameter->getName(),
                'type' => $requestClass ?? 'Request',
                'controller' => $this->controllerName($request),
                'action' => (string)$request->getParam('action', ''),
            ]);
        }

        /** @var class-string $requestClass */
        $requestData = $requestClass::createFromArray(RequestParser::extract($request, $this->source));

        if (!$requestData instanceof ValidatableRequest) {
            throw new InvalidParameterException([
                'template' => 'missing_dependency',
                'parameter' => $parameter->getName(),
                'type' => $requestClass,
                'controller' => $this->controllerName($request),
                'action' => (string)$request->getParam('action', ''),
            ]);
        }

        if ($this->table !== null || $this->form !== null) {
            if (!$requestData instanceof RequestData) {
                throw new InvalidParameterException([
                    'template' => 'missing_dependency',
                    'parameter' => $parameter->getName(),
                    'type' => $requestClass,
                    'controller' => $this->controllerName($request),
                    'action' => (string)$request->getParam('action', ''),
                ]);
            }

            $requestData = $requestData->withSource(RequestData::sourceFromConfig(
                $this->table,
                $this->set,
                $this->form,
                'action parameter $' . $parameter->getName(),
            ));
        }

        if ($request->is(['get', 'head']) || $this->isPageVisit($request)) {
            return $requestData;
        }

        $errors = RequestValidator::validate($requestData, Precognition::onlyFromRequest($request));

        if ($errors !== []) {
            throw new RequestValidationException($errors);
        }

        return $requestData;
    }

    /**
     * Check whether validation belongs to the action rather than the factory.
     *
     * Plain Inertia visits submit full forms: the action marshals, flashes,
     * and renders the 422 page itself, so factory validation would only
     * replace that page with a protocol-breaking plain JSON body.
     * Precognitive visits and plain API posts have no page flow and keep
     * the validating short-circuit.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return bool True for ordinary Inertia page visits
     */
    protected function isPageVisit(ServerRequest $request): bool
    {
        if ($request->getHeaderLine(Header::INERTIA) === '') {
            return false;
        }

        return strtolower($request->getHeaderLine(Precognition::HEADER)) !== 'true';
    }

    /**
     * Read the controller name for exception context.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return string Controller name
     */
    protected function controllerName(ServerRequest $request): string
    {
        $controller = $request->getParam('controller');

        return is_string($controller) ? $controller : '';
    }
}
