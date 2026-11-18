<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Validation;

use Cake\Form\Form;
use Cake\Validation\Validator;

/**
 * Validatable request data contract.
 *
 * The Cake equivalent of a form request: the single rule source shared by
 * the normal flow and the precognitive flow. The validating controller
 * factory builds it from request data and validates it before the action
 * runs, so actions only ever receive valid data. Rule defaults belong to
 * the model layer (see `RequestData`); services and multi-table
 * actions extend the resolved rules through `rules()`.
 */
interface ValidatableRequest
{
    /**
     * Build the request object from raw request data.
     *
     * @param array<string, mixed> $data Request data
     * @return static
     */
    public static function createFromArray(array $data): static;

    /**
     * Return the data handed to the validator.
     *
     * @return array<string, mixed> Validatable data
     */
    public function toArray(): array;

    /**
     * Return the validator for this request.
     *
     * @return \Cake\Validation\Validator|\Cake\Form\Form Validator or form
     */
    public function validator(): Validator|Form;
}
