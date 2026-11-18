<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use TestApp\Support\ExposedIncomingEntryBuilder;

/**
 * Incoming entry builder test.
 */
class IncomingEntryBuilderTest extends DevToolTestCase
{
    /**
     * Capture keeps encodable payloads.
     *
     * @return void
     */
    public function testCaptureBodyValueKeepsEncodablePayloads(): void
    {
        $result = (new ExposedIncomingEntryBuilder())->exposeCaptureBodyValue(['name' => 'John', 'items' => [1, 2, 3]]);

        $this->assertSame('present', $result['status']);
        $this->assertSame(['name' => 'John', 'items' => [1, 2, 3]], $result['value']);
    }

    /**
     * Capture omits unserializable payloads.
     *
     * @return void
     */
    public function testCaptureBodyValueOmitsUnserializablePayloads(): void
    {
        $result = (new ExposedIncomingEntryBuilder())->exposeCaptureBodyValue(['blob' => "\xB1\x31"]);

        $this->assertSame('omitted', $result['status']);
        $this->assertSame('unserializable', $result['reason']);
        $this->assertArrayNotHasKey('value', $result);
    }

    /**
     * Sanitize marks unserializable leaves and keeps siblings.
     *
     * @return void
     */
    public function testSanitizeForJsonMarksUnserializableLeaves(): void
    {
        $sanitized = (new ExposedIncomingEntryBuilder())->exposeSanitizeForJson([
            'name' => 'John',
            'user' => ['email' => 'john@example.com', 'avatar' => "\xB1\x31"],
            'items' => [1, 2, 3],
        ]);

        $this->assertSame([
            'name' => 'John',
            'user' => ['email' => 'john@example.com', 'avatar' => '[UNSERIALIZABLE]'],
            'items' => [1, 2, 3],
        ], $sanitized);
    }
}
