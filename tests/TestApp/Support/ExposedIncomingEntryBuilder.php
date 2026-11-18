<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\DevTool\IncomingEntryBuilder;
use Crustum\InertiaCakephp\DevTool\SourceLocator;

/**
 * Exposed entry builder for tests.
 */
class ExposedIncomingEntryBuilder extends IncomingEntryBuilder
{
    /**
     * Create a new builder instance.
     */
    public function __construct()
    {
        parent::__construct(new SourceLocator());
    }

    /**
     * Expose body value capture.
     *
     * @param mixed $value Value
     * @return array{status: string, value?: mixed, reason?: string}
     */
    public function exposeCaptureBodyValue(mixed $value): array
    {
        return $this->captureBodyValue($value);
    }

    /**
     * Expose JSON sanitization.
     *
     * @param array<array-key, mixed> $data Data
     * @return array<array-key, mixed>
     */
    public function exposeSanitizeForJson(array $data): array
    {
        return $this->sanitizeForJson($data);
    }
}
