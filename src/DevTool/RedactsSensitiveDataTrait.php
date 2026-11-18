<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool;

use Cake\Core\Configure;

/**
 * Sensitive data redaction.
 */
trait RedactsSensitiveDataTrait
{
    /**
     * Redaction marker.
     *
     * @var string
     */
    protected const REDACTED = '[REDACTED]';

    /**
     * Unserializable marker.
     *
     * @var string
     */
    protected const UNSERIALIZABLE = '[UNSERIALIZABLE]';

    /**
     * Redact sensitive keys recursively.
     *
     * @param array<array-key, mixed> $data Data
     * @param array<array-key, mixed> $keys Keys
     * @return array<array-key, mixed>
     */
    protected function redact(array $data, array $keys): array
    {
        $lowered = $this->normalizeSensitiveKeys($keys);

        if ($lowered === []) {
            return $data;
        }

        return $this->redactRecursive($data, $lowered);
    }

    /**
     * Final storage pass for entry payloads.
     *
     * @param array<string, mixed> $payload Payload
     * @return array<string, mixed>
     */
    protected function redactSensitiveStoragePayload(array $payload): array
    {
        $keys = (array)Configure::read('InertiaCakephp.devtools.redact.keys', []);

        $payload = $this->redact($payload, $keys);
        $payload = $this->redactUrls($payload, $keys);
        $payload = $this->redactHeaderBags($payload);

        return $this->sanitizeForJsonEncoding($payload);
    }

    /**
     * Redact sensitive keys recursively.
     *
     * @param array<array-key, mixed> $data Data
     * @param array<int, string> $loweredKeys Lowered keys
     * @return array<array-key, mixed>
     */
    protected function redactRecursive(array $data, array $loweredKeys): array
    {
        /** @var \Cake\Collection\CollectionInterface<array-key, mixed> $collection */
        $collection = collection($data);

        return $collection->map(function (mixed $value, mixed $key) use ($loweredKeys): mixed {
            if (is_string($key) && in_array(strtolower($key), $loweredKeys, true)) {
                return static::REDACTED;
            }

            return is_array($value) ? $this->redactRecursive($value, $loweredKeys) : $value;
        })->toArray();
    }

    /**
     * Redact sensitive headers.
     *
     * @param array<array-key, mixed> $headers Headers
     * @return array<array-key, string>
     */
    protected function redactHeaders(array $headers): array
    {
        $sensitive = $this->normalizeSensitiveKeys((array)Configure::read('InertiaCakephp.devtools.redact.headers', []));

        /** @var \Cake\Collection\CollectionInterface<array-key, mixed> $collection */
        $collection = collection($headers);

        return $collection->map(function (mixed $value, mixed $name) use ($sensitive): string {
            if (is_string($name) && in_array(strtolower($name), $sensitive, true)) {
                return static::REDACTED;
            }

            return is_array($value) ? implode(', ', $value) : (string)$value;
        })->toArray();
    }

    /**
     * Normalize sensitive keys.
     *
     * @param array<array-key, mixed> $keys Keys
     * @return array<int, string>
     */
    protected function normalizeSensitiveKeys(array $keys): array
    {
        $normalized = [];

        foreach ($keys as $key) {
            if (!is_string($key) || $key === '') {
                continue;
            }

            $normalized[] = strtolower($key);
        }

        return array_values(array_unique($normalized));
    }

    /**
     * Redact sensitive query parameters in URL fields.
     *
     * @param array<array-key, mixed> $data Data
     * @param array<array-key, mixed> $keys Keys
     * @return array<array-key, mixed>
     */
    protected function redactUrls(array $data, array $keys): array
    {
        $lowered = $this->normalizeSensitiveKeys($keys);

        if ($lowered === []) {
            return $data;
        }

        /** @var \Cake\Collection\CollectionInterface<array-key, mixed> $collection */
        $collection = collection($data);

        return $collection->map(function (mixed $value, mixed $key) use ($lowered): mixed {
            if (is_array($value)) {
                return $this->redactUrls($value, $lowered);
            }

            if (is_string($value) && is_string($key) && in_array(strtolower($key), ['url', 'redirectlocation'], true)) {
                return $this->redactUrl($value, $lowered);
            }

            return $value;
        })->toArray();
    }

    /**
     * Redact sensitive query parameters, preserving scheme, host, path and fragment.
     *
     * @param string $url URL
     * @param array<int, string> $keys Keys
     * @return string
     */
    protected function redactUrl(string $url, array $keys): string
    {
        $lowered = $this->normalizeSensitiveKeys($keys);

        if ($lowered === [] || !str_contains($url, '?') || preg_match('/\s/', $url) === 1) {
            return $url;
        }

        /** @var array<string, mixed>|false $parts */
        $parts = parse_url($url);

        if ($parts === false || !isset($parts['query']) || !is_string($parts['query'])) {
            return $url;
        }

        parse_str($parts['query'], $params);

        if ($params === []) {
            return $url;
        }

        $params = $this->redactQueryParameters($params, $lowered);
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        $rebuilt = '';

        if (isset($parts['scheme'])) {
            $rebuilt .= $parts['scheme'] . '://';
        }

        if (isset($parts['host'])) {
            $rebuilt .= $parts['host'];
        }

        if (isset($parts['port'])) {
            $rebuilt .= ':' . $parts['port'];
        }

        $rebuilt .= ($parts['path'] ?? '') . '?' . $query;

        if (isset($parts['fragment'])) {
            $rebuilt .= '#' . $parts['fragment'];
        }

        return $rebuilt;
    }

    /**
     * Walk the parsed query parameters and replace sensitive values.
     *
     * @param array<array-key, mixed> $params Params
     * @param array<int, string> $loweredKeys Lowered keys
     * @return array<array-key, mixed>
     */
    protected function redactQueryParameters(array $params, array $loweredKeys): array
    {
        $result = [];

        foreach ($params as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), $loweredKeys, true)) {
                $result[$key] = static::REDACTED;

                continue;
            }

            $result[$key] = is_array($value) ? $this->redactQueryParameters($value, $loweredKeys) : $value;
        }

        return $result;
    }

    /**
     * Redact header bags nested in the payload.
     *
     * @param array<array-key, mixed> $data Data
     * @return array<array-key, mixed>
     */
    protected function redactHeaderBags(array $data): array
    {
        /** @var \Cake\Collection\CollectionInterface<array-key, mixed> $collection */
        $collection = collection($data);

        return $collection->map(function (mixed $value, mixed $key): mixed {
            if (!is_array($value)) {
                return $value;
            }

            if (is_string($key) && in_array(strtolower($key), ['requestheaders', 'responseheaders'], true)) {
                return $this->redactHeaders($value);
            }

            return $this->redactHeaderBags($value);
        })->toArray();
    }

    /**
     * Replace non-encodable leaves with a marker.
     *
     * @param array<array-key, mixed> $data Data
     * @return array<array-key, mixed>
     */
    protected function sanitizeForJsonEncoding(array $data): array
    {
        /** @var \Cake\Collection\CollectionInterface<array-key, mixed> $collection */
        $collection = collection($data);

        return $collection->map(function (mixed $value): mixed {
            if (is_array($value)) {
                return $this->sanitizeForJsonEncoding($value);
            }

            return $this->isJsonEncodable($value) ? $value : static::UNSERIALIZABLE;
        })->toArray();
    }

    /**
     * Determine if a value survives JSON encoding.
     *
     * @param mixed $value Value
     * @return bool
     */
    protected function isJsonEncodable(mixed $value): bool
    {
        if (is_object($value) || is_resource($value)) {
            return false;
        }

        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !== false;
    }
}
