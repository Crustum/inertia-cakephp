<?php
declare(strict_types=1);

namespace TestApp\Controller\Requests;

use Cake\Validation\Validator;
use Crustum\InertiaCakephp\Validation\ValidatableRequest;

/**
 * Widget request fixture with table-independent rules.
 */
class PrecognitionWidgetData implements ValidatableRequest
{
    /**
     * @param array<string, mixed> $data Request data
     */
    private function __construct(
        private array $data,
    ) {
    }

    /**
     * Build the fixture from raw request data.
     *
     * @param array<string, mixed> $data Request data
     * @return static
     */
    public static function createFromArray(array $data): static
    {
        return new self($data);
    }

    /**
     * Read the fixture data back.
     *
     * @return array<string, mixed> Request data
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Rules: name is required, email must read as an email address.
     *
     * @return \Cake\Validation\Validator Fixture validator
     */
    public function validator(): Validator
    {
        return (new Validator())
            ->requirePresence('name', true)
            ->notEmptyString('name')
            ->email('email');
    }
}
