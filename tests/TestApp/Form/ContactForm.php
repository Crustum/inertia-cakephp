<?php
declare(strict_types=1);

namespace TestApp\Form;

use Cake\Form\Form;
use Cake\Validation\Validator;

/**
 * Table-independent contact fixture.
 */
class ContactForm extends Form
{
    /**
     * Default rules: name is required, email must read as an email address.
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence('name', true)
            ->notEmptyString('name')
            ->email('email');
    }
}
