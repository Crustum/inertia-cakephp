<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\TestSuite;

/**
 * Precognition request helpers for integration tests.
 *
 * Use alongside `IntegrationTestTrait`: `withPrecognition()` flags the next
 * requests as precognitive, `assertSuccessfulPrecognition()` verifies the
 * empty success short-circuit without the action running.
 *
 * @mixin \Cake\TestSuite\IntegrationTestTrait
 */
trait PrecognitionTestTrait
{
    /**
     * Flag requests as precognitive, optionally limited to fields.
     *
     * @param array<int, string> $only Validate-Only field patterns
     * @return $this
     */
    protected function withPrecognition(array $only = []): static
    {
        $headers = ['Precognition' => 'true'];

        if ($only !== []) {
            $headers['Precognition-Validate-Only'] = implode(',', $only);
        }

        $this->configRequest(['headers' => $headers]);

        return $this;
    }

    /**
     * Assert the last response is a successful precognitive validation.
     *
     * @return void
     */
    protected function assertSuccessfulPrecognition(): void
    {
        $this->assertResponseCode(204);
        $this->assertHeader('Precognition', 'true');
    }
}
