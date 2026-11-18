<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Validation;

use Cake\Http\Exception\UnprocessableContentException;
use Crustum\InertiaCakephp\Precognition\Precognition;
use Throwable;

/**
 * Shared request validation failure.
 *
 * Thrown by the validating attribute and the validating factory whenever a
 * `ValidatableRequest` does not validate. The exception renderer maps it to
 * the `{message, errors: {field: [messages]}}` JSON shape
 * so precognition clients and form slots consume it unadapted.
 */
final class RequestValidationException extends UnprocessableContentException
{
    /**
     * Dotted field-keyed validation messages.
     *
     * @var array<string, list<string>>
     */
    protected array $errors;

    /**
     * @param array<string, list<string>> $errors Dotted field-keyed messages
     * @param string|null $message Failure message
     * @param \Throwable|null $previous Previous exception
     */
    public function __construct(array $errors, ?string $message = null, ?Throwable $previous = null)
    {
        $this->errors = $errors;

        parent::__construct($message ?? Precognition::FAILURE_MESSAGE, 422, $previous);
    }

    /**
     * Read the dotted field-keyed validation messages.
     *
     * @return array<string, list<string>> Field errors
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
