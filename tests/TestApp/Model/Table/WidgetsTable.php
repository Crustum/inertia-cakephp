<?php
declare(strict_types=1);

namespace TestApp\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Table-backed widget fixture without database reads.
 */
class WidgetsTable extends Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('widgets');
        $this->setPrimaryKey('id');
    }

    /**
     * Default rules: name is required.
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence('name', true)
            ->notEmptyString('name');
    }

    /**
     * Strict rules: name is required with a minimum length.
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator Validator
     */
    public function validationStrict(Validator $validator): Validator
    {
        return $this->validationDefault($validator)->minLength('name', 5);
    }
}
