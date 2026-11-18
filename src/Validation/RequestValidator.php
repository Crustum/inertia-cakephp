<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Validation;

use Cake\Form\Form;
use Crustum\InertiaCakephp\Precognition\Precognition;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Shared request-object validation routine.
 *
 * Single execution point used by the validating attribute and the
 * validating factory: files are stripped before validation, nested
 * validator maps are flattened to dotted keys, and the result is filtered
 * to the Validate-Only subset when one is given.
 */
final class RequestValidator
{
    /**
     * Validate a request object and return dotted field errors.
     *
     * @param \Crustum\InertiaCakephp\Validation\ValidatableRequest $request Request object
     * @param array<int, string> $only Requested field patterns
     * @return array<string, list<string>> Dotted field-keyed messages
     */
    public static function validate(ValidatableRequest $request, array $only = []): array
    {
        $data = self::withoutFiles($request->toArray());
        $validator = $request->validator();

        if ($validator instanceof Form) {
            $errors = $validator->validate($data) ? [] : $validator->getErrors();
        } else {
            $errors = $validator->validate($data);
        }

        return Precognition::filterErrors(Precognition::flattenErrors($errors), $only);
    }

    /**
     * Strip uploaded files from data recursively.
     *
     * Files are never uploaded or validated on precognitive requests.
     *
     * @param array<array-key, mixed> $data Request data
     * @return array<array-key, mixed> Data without files
     */
    private static function withoutFiles(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($value instanceof UploadedFileInterface) {
                unset($data[$key]);

                continue;
            }

            if (is_array($value)) {
                $data[$key] = self::withoutFiles($value);
            }
        }

        return $data;
    }
}
