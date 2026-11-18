<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Precognition;

use Cake\Http\Response;
use Cake\Http\ServerRequest;

/**
 * Precognition response helpers.
 */
final class Precognition
{
    /**
     * Response header flagging a precognitive response.
     *
     * @var string
     */
    public const HEADER = 'Precognition';

    /**
     * Response header flagging a successful precognitive validation.
     *
     * @var string
     */
    public const SUCCESS_HEADER = 'Precognition-Success';

    /**
     * Request header selecting the validated field subset.
     *
     * @var string
     */
    public const VALIDATE_ONLY_HEADER = 'Precognition-Validate-Only';

    /**
     * Default failure message.
     *
     * @var string
     */
    public const FAILURE_MESSAGE = 'The given data was invalid.';

    /**
     * Build the empty success response.
     *
     * @return \Cake\Http\Response Empty success response
     */
    public static function success(): Response
    {
        return (new Response())
            ->withStatus(204)
            ->withHeader(self::HEADER, 'true')
            ->withHeader(self::SUCCESS_HEADER, 'true');
    }

    /**
     * Build the validation failure response.
     *
     * @param array<string, list<string>> $errors Dotted field-keyed messages
     * @param string|null $message Failure message
     * @return \Cake\Http\Response Failure response
     */
    public static function failed(array $errors, ?string $message = null): Response
    {
        $body = (string)json_encode([
            'message' => $message ?? self::FAILURE_MESSAGE,
            'errors' => $errors,
        ]);

        return (new Response())
            ->withStatus(422)
            ->withType('application/json')
            ->withStringBody($body)
            ->withHeader(self::HEADER, 'true');
    }

    /**
     * Flatten a nested validator error map to dotted field keys.
     *
     * @param array<string, mixed> $errors Nested errors
     * @param string $prefix Dotted prefix for recursion
     * @return array<string, list<string>> Dotted field-keyed messages
     */
    public static function flattenErrors(array $errors, string $prefix = ''): array
    {
        $flat = [];

        foreach ($errors as $field => $messages) {
            $key = $prefix === '' ? (string)$field : $prefix . '.' . $field;

            if (!is_array($messages)) {
                $flat[$key] = [(string)$messages];

                continue;
            }

            if (self::isMessageList($messages)) {
                $flat[$key] = array_values(array_map(strval(...), $messages));

                continue;
            }

            foreach (self::flattenErrors($messages, $key) as $nested => $nestedMessages) {
                $flat[$nested] = $nestedMessages;
            }
        }

        return $flat;
    }

    /**
     * Filter dotted errors to the requested Validate-Only subset.
     *
     * Each `*` matches a single path segment, same single-segment rule as the framework.
     *
     * @param array<string, list<string>> $errors Dotted field-keyed messages
     * @param array<int, string> $only Requested field patterns
     * @return array<string, list<string>> Filtered messages
     */
    public static function filterErrors(array $errors, array $only): array
    {
        if ($only === []) {
            return $errors;
        }

        $patterns = array_map(
            static fn(string $pattern): string => '/^' . str_replace(
                '\*',
                '[^.]+',
                preg_quote(trim($pattern), '/'),
            ) . '$/',
            $only,
        );

        $filtered = [];

        foreach ($errors as $field => $messages) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $field) === 1) {
                    $filtered[$field] = $messages;

                    break;
                }
            }
        }

        return $filtered;
    }

    /**
     * Read the Validate-Only field subset from the request.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<int, string> Requested field patterns
     */
    public static function onlyFromRequest(ServerRequest $request): array
    {
        $header = $request->getHeaderLine(self::VALIDATE_ONLY_HEADER);

        if ($header === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            trim(...),
            explode(',', $header),
        )));
    }

    /**
     * Check whether an error node is a message list rather than nested fields.
     *
     * @param array<array-key, mixed> $node Error node
     * @return bool True for message lists
     */
    private static function isMessageList(array $node): bool
    {
        if ($node === []) {
            return true;
        }

        foreach ($node as $value) {
            if (is_array($value)) {
                return false;
            }
        }

        return true;
    }
}
