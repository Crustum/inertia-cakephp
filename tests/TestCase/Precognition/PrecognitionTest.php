<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Precognition;

use Crustum\InertiaCakephp\Precognition\Precognition;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;

/**
 * Precognition response and error-shape helpers test.
 */
final class PrecognitionTest extends InertiaTestCase
{
    /**
     * Success is an empty 204 with both precognition headers.
     *
     * @return void
     */
    public function testSuccessResponse(): void
    {
        $response = Precognition::success();

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('true', $response->getHeaderLine(Precognition::HEADER));
        $this->assertSame('true', $response->getHeaderLine(Precognition::SUCCESS_HEADER));
        $this->assertSame('', (string)$response->getBody());
    }

    /**
     * Failure renders.
     *
     * @return void
     */
    public function testFailedResponse(): void
    {
        $errors = ['email' => ['The provided value must be an e-mail address.']];
        $response = Precognition::failed($errors);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('application/json', $response->getHeaderLine('Content-Type'));
        $this->assertSame('true', $response->getHeaderLine(Precognition::HEADER));
        $this->assertSame(
            ['message' => Precognition::FAILURE_MESSAGE, 'errors' => $errors],
            json_decode((string)$response->getBody(), true),
        );
    }

    /**
     * Nested validator maps flatten to dotted keys.
     *
     * @return void
     */
    public function testFlattenErrors(): void
    {
        $flat = Precognition::flattenErrors([
            'email' => ['email' => 'The provided value must be an e-mail address.'],
            'address' => ['city' => ['required' => 'Fill the city in.']],
        ]);

        $this->assertSame(
            ['email' => ['The provided value must be an e-mail address.'], 'address.city' => ['Fill the city in.']],
            $flat,
        );
    }

    /**
     * Validate-Only keeps single-segment wildcards only.
     *
     * @return void
     */
    public function testFilterErrors(): void
    {
        $errors = [
            'users' => ['Must be a list.'],
            'users.name' => ['Fill the name in.'],
            'users.address.city' => ['Fill the city in.'],
        ];

        $this->assertSame(
            ['users.name' => ['Fill the name in.']],
            Precognition::filterErrors($errors, ['users.*']),
        );
        $this->assertSame($errors, Precognition::filterErrors($errors, []));
    }

    /**
     * Validate-Only subset reads from the request header.
     *
     * @return void
     */
    public function testOnlyFromRequest(): void
    {
        $request = $this->makeRequest('/widgets', 'POST')
            ->withHeader(Precognition::VALIDATE_ONLY_HEADER, 'name,users.*');

        $this->assertSame(['name', 'users.*'], Precognition::onlyFromRequest($request));
        $this->assertSame([], Precognition::onlyFromRequest($this->makeRequest('/widgets', 'POST')));
    }
}
