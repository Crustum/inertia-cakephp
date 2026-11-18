<?php
declare(strict_types=1);

namespace TestApp\Controller\Requests;

use Cake\Form\Form;
use Cake\Validation\Validator;
use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\ValidatedBy;
use TestApp\Form\ContactForm;

/**
 * Form-backed request fixture with a request-only addition.
 */
#[ValidatedBy(form: ContactForm::class)]
class HookBackedWidgetData extends RequestData
{
    /**
     * Require the request-only code field.
     *
     * @param \Cake\Validation\Validator|\Cake\Form\Form $rules Resolved rules
     * @return \Cake\Validation\Validator|\Cake\Form\Form Extended rules
     */
    protected function rules(Validator|Form $rules): Validator|Form
    {
        if ($rules instanceof Form) {
            $rules->getValidator()->requirePresence('code', true);
        }

        return $rules;
    }
}
