<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Support;

use Cake\Core\Exception\CakeException;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\View\Form\EntityContext;
use Exception;
use InvalidArgumentException;

/**
 * Entity form state for Inertia pages.
 *
 * Controllers pass entities; validation state travels inside them. The view
 * layer reads that state through entity-context semantics (like `FormHelper`
 * does for HTML forms) and maps it onto page props — never hand-written by
 * controllers, never flattened from validators.
 *
 * A single error-bearing entity maps to the flat default bag; several map
 * to named bags keyed by view-var name (selected client-side via the
 * `error-bag` form attribute). `required` lists schema columns flagged by
 * the table default validator, so unrendered-but-required fields surface.
 * Action-specific validator sets may demand more than the default set —
 * those extras stay page-author knowledge (like `FormHelper` output does).
 */
final class EntityForm
{
    /**
     * Describe one entity: validation errors plus required columns.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return array{errors: array<string, mixed>, required: array<int, string>}
     */
    public static function describe(EntityInterface $entity): array
    {
        $errors = [];
        foreach ($entity->getErrors() as $field => $messages) {
            $errors[$field] = array_values((array)$messages);
        }

        return ['errors' => $errors, 'required' => self::required($entity)];
    }

    /**
     * Collect form state from view vars.
     *
     * @param array<string, mixed> $vars View vars
     * @return array{errors?: array<string, mixed>, required?: array<int|string, mixed>} Errors and required flags
     */
    public static function collect(array $vars): array
    {
        $entities = [];
        foreach ($vars as $name => $value) {
            if (str_starts_with($name, '_') || !$value instanceof EntityInterface) {
                continue;
            }

            $entities[$name] = $value;
        }

        if ($entities === []) {
            return [];
        }

        $described = [];
        foreach ($entities as $name => $entity) {
            $described[$name] = self::describe($entity);
        }

        $errored = array_filter($described, static fn(array $state): bool => $state['errors'] !== []);

        $result = [];
        if ($errored !== []) {
            $result['errors'] = count($errored) === 1
                ? reset($errored)['errors']
                : array_map(static fn(array $state): array => $state['errors'], $errored);
        }

        $result['required'] = count($described) === 1
            ? reset($described)['required']
            : array_map(static fn(array $state): array => $state['required'], $described);

        return $result;
    }

    /**
     * Required schema columns for the entity table.
     *
     * Mirrors `FormHelper` behavior: the table default validator decides,
     * honoring new/existing state. Degrades to an empty list when no table
     * resolves for the entity instead of failing page rendering.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return array<int, string>
     */
    protected static function required(EntityInterface $entity): array
    {
        try {
            $table = self::tableFor($entity);
            if (!$table instanceof Table) {
                return [];
            }

            $context = new EntityContext(['entity' => $entity, 'table' => $table]);

            $required = [];
            foreach ($table->getSchema()->columns() as $column) {
                if ($context->isRequired($column) === true) {
                    $required[] = $column;
                }
            }

            return $required;
        } catch (CakeException | InvalidArgumentException | Exception) {
            return [];
        }
    }

    /**
     * Resolve the table backing the entity without throwing.
     *
     * Mirrors `EntityContext` source conventions: entity source first, then
     * the entity class name.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity
     * @return \Cake\ORM\Table|null
     */
    protected static function tableFor(EntityInterface $entity): ?Table
    {
        try {
            $source = $entity->getSource();
            if ($source !== '') {
                return TableRegistry::getTableLocator()->get($source);
            }
        } catch (Exception) {
            return null;
        }

        return null;
    }
}
