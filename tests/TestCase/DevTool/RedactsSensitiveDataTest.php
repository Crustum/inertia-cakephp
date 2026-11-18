<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Core\Configure;
use TestApp\Support\ExposedRedactsSensitiveData;
use TestApp\Support\FakeUploadedFile;

/**
 * Redacts sensitive data test.
 */
class RedactsSensitiveDataTest extends DevToolTestCase
{
    /**
     * Reset config.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Configure::delete('InertiaCakephp.devtools');

        parent::tearDown();
    }

    /**
     * Nested body keys are redacted case insensitively.
     *
     * @return void
     */
    public function testNestedBodyKeysAreRedactedCaseInsensitively(): void
    {
        $redacted = (new ExposedRedactsSensitiveData())->exposeRedact([
            'Password' => 'secret',
            'profile' => [
                'name' => 'John',
                'AUTH' => [
                    'Api_Key' => 'key-1',
                ],
            ],
        ], ['password', 'api_key']);

        $this->assertSame('[REDACTED]', $redacted['Password']);
        $this->assertSame('John', $redacted['profile']['name']);
        $this->assertSame('[REDACTED]', $redacted['profile']['AUTH']['Api_Key']);
    }

    /**
     * Query string secrets are redacted case insensitively.
     *
     * @return void
     */
    public function testQueryStringSecretsAreRedactedCaseInsensitively(): void
    {
        $redacted = (new ExposedRedactsSensitiveData())->exposeRedactUrls([
            '__meta' => [
                'url' => 'https://app.test/users?Token=abc&safe=1&filter[CLIENT_SECRET]=xyz#section',
                'redirectLocation' => '/next?api_key=key-1',
            ],
        ], ['token', 'client_secret', 'api_key']);

        $this->assertSame(
            'https://app.test/users?Token=%5BREDACTED%5D&safe=1&filter%5BCLIENT_SECRET%5D=%5BREDACTED%5D#section',
            $redacted['__meta']['url'],
        );
        $this->assertSame('/next?api_key=%5BREDACTED%5D', $redacted['__meta']['redirectLocation']);
    }

    /**
     * Relative URLs are redacted and unparseable URLs are returned unchanged.
     *
     * @return void
     */
    public function testRelativeUrlsAreRedacted(): void
    {
        $redacted = (new ExposedRedactsSensitiveData())->exposeRedactUrls([
            '__meta' => [
                'url' => '/search?password=secret&q=hi',
                'redirectLocation' => 'http://exa mple.test/?token=abc',
            ],
        ], ['password', 'token']);

        $this->assertSame('/search?password=%5BREDACTED%5D&q=hi', $redacted['__meta']['url']);
        $this->assertSame('http://exa mple.test/?token=abc', $redacted['__meta']['redirectLocation']);
    }

    /**
     * Header bags redact cookies and auth headers case insensitively.
     *
     * @return void
     */
    public function testHeaderBagsRedactSensitiveHeaders(): void
    {
        Configure::write('InertiaCakephp.devtools.redact.headers', ['authorization', 'cookie', 'set-cookie']);

        $redacted = (new ExposedRedactsSensitiveData())->exposeRedactHeaderBags([
            'http' => [
                'requestHeaders' => [
                    'Authorization' => ['Bearer secret'],
                    'Cookie' => ['session=abc'],
                    'Accept' => ['application/json'],
                ],
                'responseHeaders' => [
                    'Set-Cookie' => ['session=abc'],
                    'Content-Type' => ['application/json'],
                ],
            ],
        ]);

        $this->assertSame('[REDACTED]', $redacted['http']['requestHeaders']['Authorization']);
        $this->assertSame('[REDACTED]', $redacted['http']['requestHeaders']['Cookie']);
        $this->assertSame('application/json', $redacted['http']['requestHeaders']['Accept']);
        $this->assertSame('[REDACTED]', $redacted['http']['responseHeaders']['Set-Cookie']);
        $this->assertSame('application/json', $redacted['http']['responseHeaders']['Content-Type']);
    }

    /**
     * Storage payload redacts bodies, uploads, and invalid UTF-8.
     *
     * @return void
     */
    public function testStoragePayloadRedaction(): void
    {
        Configure::write('InertiaCakephp.devtools.redact.keys', ['password', 'token', 'client_secret', 'internal_flag']);
        Configure::write('InertiaCakephp.devtools.redact.headers', ['authorization', 'cookie']);

        $items = array_map(fn(int $i): array => [
            'name' => 'John ' . $i,
            'Internal_Flag' => 'flag-' . $i,
        ], range(1, 1200));

        $redacted = (new ExposedRedactsSensitiveData())->exposeRedactSensitiveStoragePayload([
            '__meta' => [
                'url' => 'https://app.test/users?token=abc&name=Jane',
            ],
            'http' => [
                'requestHeaders' => [
                    'Authorization' => ['Bearer secret'],
                    'Cookie' => ['session=abc'],
                ],
                'requestBody' => [
                    'status' => 'present',
                    'value' => [
                        'Password' => 'secret',
                        'avatar' => FakeUploadedFile::fake('avatar.pdf', 10),
                        'invalid' => "\xB1\x31",
                    ],
                ],
                'responseBody' => [
                    'status' => 'present',
                    'value' => [
                        'CLIENT_SECRET' => 'response-secret',
                        'items' => $items,
                    ],
                ],
            ],
        ]);

        $this->assertSame('https://app.test/users?token=%5BREDACTED%5D&name=Jane', $redacted['__meta']['url']);
        $this->assertSame('[REDACTED]', $redacted['http']['requestHeaders']['Authorization']);
        $this->assertSame('[REDACTED]', $redacted['http']['requestHeaders']['Cookie']);
        $this->assertSame('[REDACTED]', $redacted['http']['requestBody']['value']['Password']);
        $this->assertSame('[UNSERIALIZABLE]', $redacted['http']['requestBody']['value']['avatar']);
        $this->assertSame('[UNSERIALIZABLE]', $redacted['http']['requestBody']['value']['invalid']);
        $this->assertSame('[REDACTED]', $redacted['http']['responseBody']['value']['CLIENT_SECRET']);
        $this->assertCount(1200, $redacted['http']['responseBody']['value']['items']);
        $this->assertSame('John 1', $redacted['http']['responseBody']['value']['items'][0]['name']);
        $this->assertSame('[REDACTED]', $redacted['http']['responseBody']['value']['items'][1199]['Internal_Flag']);
    }
}
