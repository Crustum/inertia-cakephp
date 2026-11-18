<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\DevTool\RedactsSensitiveDataTrait;

/**
 * Exposed redactor for tests.
 */
class ExposedRedactsSensitiveData
{
    use RedactsSensitiveDataTrait;

    /**
     * Expose redaction.
     *
     * @param array<array-key, mixed> $data Data
     * @param array<int, string> $keys Keys
     * @return array<array-key, mixed>
     */
    public function exposeRedact(array $data, array $keys): array
    {
        return $this->redact($data, $keys);
    }

    /**
     * Expose URL redaction.
     *
     * @param array<array-key, mixed> $data Data
     * @param array<int, string> $keys Keys
     * @return array<array-key, mixed>
     */
    public function exposeRedactUrls(array $data, array $keys): array
    {
        return $this->redactUrls($data, $keys);
    }

    /**
     * Expose header bag redaction.
     *
     * @param array<array-key, mixed> $data Data
     * @return array<array-key, mixed>
     */
    public function exposeRedactHeaderBags(array $data): array
    {
        return $this->redactHeaderBags($data);
    }

    /**
     * Expose the storage payload pass.
     *
     * @param array<string, mixed> $payload Payload
     * @return array<string, mixed>
     */
    public function exposeRedactSensitiveStoragePayload(array $payload): array
    {
        return $this->redactSensitiveStoragePayload($payload);
    }
}
