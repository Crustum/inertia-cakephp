<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Validation;

use Cake\Core\App;
use Cake\Form\Form;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;
use LogicException;
use ReflectionClass;

/**
 * Shared request object with source-driven rules.
 *
 * Hand-written request classes extend this base and declare their rule
 * source with `ValidatedBy`: a table class with an optional named set, or
 * a form class for table-independent actions. The validating attribute may
 * also attach a source per action through `withSource()`. Construction never
 * validates and never throws on payload shape, so precognitive checks and
 * the validating factory always reach the validator instead of a 500.
 * Request-only additions go through `rules()`.
 */
class RequestData implements ValidatableRequest
{
    /**
     * Resolved rule sources by request class.
     *
     * @var array<class-string, \Crustum\InertiaCakephp\Validation\ValidatedBy>
     */
    private static array $sources = [];

    /**
     * @param array<string, mixed> $data Request data
     * @param \Crustum\InertiaCakephp\Validation\ValidatedBy|null $source Attached rule source
     */
    private function __construct(
        private array $data,
        private ?ValidatedBy $source = null,
    ) {
    }

    /**
     * Build the request object from raw request data.
     *
     * @param array<string, mixed> $data Request data
     * @return static
     */
    public static function createFromArray(array $data): static
    {
        return new static($data);
    }

    /**
     * Attach a rule source to this request object.
     *
     * @param \Crustum\InertiaCakephp\Validation\ValidatedBy $source Rule source
     * @return static
     */
    public function withSource(ValidatedBy $source): static
    {
        $clone = clone $this;
        $clone->source = $source;

        return $clone;
    }

    /**
     * Read the validated data back.
     *
     * @return array<string, mixed> Request data
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Resolve the validator from the attached or declared rule source.
     *
     * Table validators are cloned before request-only additions so hook
     * rules never leak into the shared table instance. Form instances are
     * built fresh per call; a non-default set resolves to its validator.
     *
     * @return \Cake\Validation\Validator|\Cake\Form\Form Validator or form
     */
    public function validator(): Validator|Form
    {
        $source = $this->source ?? static::requestSource();

        $form = $source->form;
        if (is_string($form) && $form !== '') {
            if (!is_subclass_of($form, Form::class)) {
                throw new LogicException('Request class ' . static::class . " names an unknown form {$form}.");
            }

            $instance = new $form();
            if ($source->set !== 'default') {
                return $this->rules($instance->getValidator($source->set));
            }

            return $this->rules($instance);
        }

        $table = $source->table;
        if (!is_string($table) || $table === '') {
            throw new LogicException('Request class ' . static::class . ' is missing its table source.');
        }

        $located = TableRegistry::getTableLocator()->get(static::registryAlias($source));
        $validator = clone $located->getValidator($source->set);

        return $this->rules($validator);
    }

    /**
     * Add request-only rules to the resolved validator.
     *
     * Add fields here; changing inherited table rules belongs to the model
     * layer, where every consumer sees the same rows.
     *
     * @param \Cake\Validation\Validator|\Cake\Form\Form $rules Resolved rules
     * @return \Cake\Validation\Validator|\Cake\Form\Form Extended rules
     */
    protected function rules(Validator|Form $rules): Validator|Form
    {
        return $rules;
    }

    /**
     * Read the declared rule source, cached per request class.
     *
     * @return \Crustum\InertiaCakephp\Validation\ValidatedBy Rule source
     */
    protected static function requestSource(): ValidatedBy
    {
        $source = static::sourceFor(static::class);
        if (!$source instanceof ValidatedBy) {
            throw new LogicException('Request class ' . static::class . ' is missing the ValidatedBy attribute.');
        }

        return $source;
    }

    /**
     * Read the rule source of any request class without requiring it.
     *
     * Missing attributes report null for source-less callers; present but
     * broken attributes throw so misconfiguration stays loud.
     *
     * @param class-string $class Request class
     * @return \Crustum\InertiaCakephp\Validation\ValidatedBy|null Rule source
     */
    public static function sourceFor(string $class): ?ValidatedBy
    {
        if ($class !== static::class && !is_subclass_of($class, static::class)) {
            return null;
        }

        if (isset(self::$sources[$class])) {
            return self::$sources[$class];
        }

        $attributes = (new ReflectionClass($class))->getAttributes(ValidatedBy::class);
        if ($attributes === []) {
            return null;
        }

        $source = static::checkSource($attributes[0]->newInstance(), $class);
        self::$sources[$class] = $source;

        return $source;
    }

    /**
     * Build and check a rule source from explicit configuration.
     *
     * Backs action-attribute parameters; the same checks apply as to the
     * class attribute so both declaration sites behave identically.
     *
     * @param string|null $table Table class or registry alias
     * @param string $set Named validator set
     * @param string|null $form Form class
     * @param string $context Owner description for error messages
     * @return \Crustum\InertiaCakephp\Validation\ValidatedBy Rule source
     */
    public static function sourceFromConfig(
        ?string $table,
        string $set,
        ?string $form,
        string $context,
    ): ValidatedBy {
        return static::checkSource(new ValidatedBy($table, $set, $form), $context);
    }

    /**
     * Resolve the registry alias for a table source.
     *
     * Class names resolve through the application short name so table
     * instances stay shared with the rest of the application; plain aliases
     * pass through for generic tables without a concrete class.
     *
     * @param \Crustum\InertiaCakephp\Validation\ValidatedBy $source Rule source
     * @return string Registry alias
     */
    public static function registryAlias(ValidatedBy $source): string
    {
        $table = (string)$source->table;
        if (!str_contains($table, '\\')) {
            return $table;
        }

        return App::shortName($table, 'Model/Table', 'Table');
    }

    /**
     * Check a rule source and report its owner on failure.
     *
     * @param \Crustum\InertiaCakephp\Validation\ValidatedBy $source Declared source
     * @param string $context Owner description for error messages
     * @return \Crustum\InertiaCakephp\Validation\ValidatedBy Checked source
     */
    protected static function checkSource(ValidatedBy $source, string $context): ValidatedBy
    {
        $table = $source->table;
        $form = $source->form;
        $hasTable = is_string($table) && $table !== '';
        $hasForm = is_string($form) && $form !== '';

        if ($hasTable === $hasForm) {
            throw new LogicException("Request source {$context} must declare exactly one of table or form.");
        }

        if ($hasTable && str_contains($table, '\\') && !$source->hasTableClass()) {
            throw new LogicException("Request source {$context} names an unknown table {$table}.");
        }

        if ($hasForm && !$source->hasFormClass()) {
            throw new LogicException("Request source {$context} names an unknown form {$form}.");
        }

        return $source;
    }
}
