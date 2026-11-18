<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\DevTool\Data\IncomingEntry;
use Crustum\InertiaCakephp\DevTool\Data\RequestType;
use Crustum\InertiaCakephp\DevTool\DevTool;
use Crustum\InertiaCakephp\DevTool\DevToolHeader;
use Crustum\InertiaCakephp\DevTool\EntryStore;
use Crustum\InertiaCakephp\DevTool\IncomingEntryBuilder;
use Crustum\InertiaCakephp\DevTool\PropClassifier;
use Crustum\InertiaCakephp\DevTool\RequestAttribute;
use Crustum\InertiaCakephp\DevTool\RequestRecorder;
use Crustum\InertiaCakephp\DevTool\SourceLocator;
use Crustum\InertiaCakephp\Support\Header;
use TestApp\Support\FakeUploadedFile;
use TestApp\Support\ThrowingIncomingEntryBuilder;

/**
 * Incoming entry builder matrix test.
 */
class IncomingEntryBuilderMatrixTest extends DevToolTestCase
{
    /**
     * Set up config.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        Configure::write('InertiaCakephp.devtools.enabled', true);
        Configure::write('InertiaCakephp.devtools.except', []);
    }

    /**
     * Create a builder.
     *
     * @return \Crustum\InertiaCakephp\DevTool\IncomingEntryBuilder
     */
    protected function builder(): IncomingEntryBuilder
    {
        return new IncomingEntryBuilder(new SourceLocator());
    }

    /**
     * Create a request.
     *
     * @param string $method Method
     * @param string $uri URI
     * @param array<string, string> $headers Headers
     * @param array<string, mixed>|null $payload Collector payload
     * @return \Cake\Http\ServerRequest
     */
    protected function request(
        string $method = 'GET',
        string $uri = 'http://localhost/dashboard',
        array $headers = [],
        ?array $payload = null,
    ): ServerRequest {
        $parts = (array)parse_url($uri);
        $url = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');

        $environment = [
            'REQUEST_METHOD' => $method,
            'HTTP_HOST' => $parts['host'] ?? 'localhost',
        ];

        if (($parts['scheme'] ?? 'http') === 'https') {
            $environment['HTTPS'] = 'on';
        }

        $request = new ServerRequest([
            'url' => $url,
            'environment' => $environment,
        ]);

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        if ($payload !== null) {
            $request = $request->withAttribute(RequestAttribute::PAYLOAD, $payload);
        }

        return $request;
    }

    /**
     * Build an entry.
     *
     * @param \Cake\Http\ServerRequest $request Request
     * @param \Cake\Http\Response $response Response
     * @param bool $isPrefetch Prefetch
     * @return \Crustum\InertiaCakephp\DevTool\Data\IncomingEntry
     */
    protected function build(ServerRequest $request, Response $response, bool $isPrefetch = false): IncomingEntry
    {
        return $this->builder()->build($request, $response, 'entry-id', null, $isPrefetch, $request->getAttribute(RequestAttribute::PAYLOAD));
    }

    /**
     * Request type precedence across the header matrix.
     *
     * @return void
     */
    public function testRequestTypePrecedenceAcrossTheHeaderMatrix(): void
    {
        $response = new Response();

        $precognition = $this->request(headers: [Header::INERTIA => 'true', Header::PRECOGNITION => 'true', Header::PARTIAL_COMPONENT => 'Users/Form']);
        $this->assertSame(RequestType::Precognition, $this->build($precognition, $response)->requestType);

        $http = $this->request();
        $this->assertSame(RequestType::Http, $this->build($http, $response)->requestType);

        $initial = $this->request(payload: ['component' => 'Users/Index']);
        $this->assertSame(RequestType::Initial, $this->build($initial, $response)->requestType);

        $deferred = $this->request(headers: [Header::INERTIA => 'true', DevToolHeader::DEVTOOLS_DEFERRED => '1', Header::PARTIAL_COMPONENT => 'Users/Index']);
        $this->assertSame(RequestType::Deferred, $this->build($deferred, $response)->requestType);

        $poll = $this->request(headers: [Header::INERTIA => 'true', DevToolHeader::DEVTOOLS_POLL => '1', Header::PARTIAL_COMPONENT => 'Users/Index']);
        $this->assertSame(RequestType::Poll, $this->build($poll, $response)->requestType);

        $partial = $this->request(headers: [Header::INERTIA => 'true', Header::PARTIAL_COMPONENT => 'Users/Index']);
        $this->assertSame(RequestType::Partial, $this->build($partial, $response)->requestType);

        $prefetch = $this->request(headers: [Header::INERTIA => 'true']);
        $this->assertSame(RequestType::Prefetch, $this->build($prefetch, $response, isPrefetch: true)->requestType);

        $navigate = $this->request(headers: [Header::INERTIA => 'true']);
        $this->assertSame(RequestType::Navigate, $this->build($navigate, $response)->requestType);
    }

    /**
     * Deferred and poll headers take precedence over partial.
     *
     * @return void
     */
    public function testDeferredAndPollHeadersTakePrecedenceOverPartial(): void
    {
        $response = new Response();

        $deferredPartial = $this->request(headers: [
            Header::INERTIA => 'true',
            Header::PARTIAL_COMPONENT => 'Users/Index',
            DevToolHeader::DEVTOOLS_DEFERRED => '1',
        ]);

        $this->assertSame(RequestType::Deferred, $this->build($deferredPartial, $response)->requestType);
    }

    /**
     * Non-Inertia request without a string component payload stays HTTP.
     *
     * @return void
     */
    public function testNonInertiaRequestWithoutStringComponentStaysHttp(): void
    {
        $response = new Response();

        $emptyComponent = $this->request(payload: ['component' => '']);
        $this->assertSame(RequestType::Http, $this->build($emptyComponent, $response)->requestType);

        $nonStringComponent = $this->request(payload: ['component' => ['nested']]);
        $this->assertSame(RequestType::Http, $this->build($nonStringComponent, $response)->requestType);
    }

    /**
     * Inertia location header wins over status for redirect location.
     *
     * @return void
     */
    public function testInertiaLocationHeaderWinsOverStatus(): void
    {
        $request = $this->request(headers: [Header::INERTIA => 'true']);
        $response = (new Response())->withStatus(409)->withHeader(Header::LOCATION, 'https://example.com/external');

        $entry = $this->build($request, $response);

        $this->assertSame('https://example.com/external', $entry->redirectLocation);
        $this->assertSame(409, $entry->status);
    }

    /**
     * 3xx responses use the standard location header.
     *
     * @return void
     */
    public function test3xxResponsesUseStandardLocationHeader(): void
    {
        foreach ([301, 302, 307, 308] as $status) {
            $response = (new Response())->withStatus($status)->withLocation('/elsewhere');

            $this->assertSame('/elsewhere', $this->build($this->request(), $response)->redirectLocation);
        }
    }

    /**
     * Redirect location is null when no location applies.
     *
     * @return void
     */
    public function testRedirectLocationIsNullWhenNoLocationApplies(): void
    {
        $this->assertNull($this->build($this->request(), new Response())->redirectLocation);
        $this->assertNull($this->build($this->request(), (new Response())->withStatus(302))->redirectLocation);
        $this->assertNull($this->build($this->request(), (new Response())->withStatus(404)->withLocation('/ignored'))->redirectLocation);
        $this->assertNull($this->build($this->request(), (new Response())->withStatus(500))->redirectLocation);
    }

    /**
     * Non-textual and oversized response bodies are omitted.
     *
     * @return void
     */
    public function testNonTextualAndOversizedResponseBodiesAreOmitted(): void
    {
        $binary = (new Response())->withStringBody('DATA')->withType('application/octet-stream');
        $this->assertSame(['status' => 'omitted', 'reason' => 'non-textual'], $this->build($this->request(), $binary)->http['responseBody']);

        $huge = (new Response())->withStringBody(str_repeat('a', 256001))->withType('text/plain');
        $this->assertSame(['status' => 'omitted', 'reason' => 'too-large'], $this->build($this->request(), $huge)->http['responseBody']);
    }

    /**
     * Response body just under the limit is captured.
     *
     * @return void
     */
    public function testResponseBodyJustUnderTheLimitIsCaptured(): void
    {
        $body = str_repeat('a', 256000);
        $response = (new Response())->withStringBody($body)->withType('text/plain');

        $this->assertSame(['status' => 'present', 'value' => $body], $this->build($this->request(), $response)->http['responseBody']);
    }

    /**
     * Textual and empty response bodies are captured.
     *
     * @return void
     */
    public function testTextualAndEmptyResponseBodiesAreCaptured(): void
    {
        $empty = (new Response())->withStringBody('')->withType('text/plain');
        $this->assertSame(['status' => 'empty'], $this->build($this->request(), $empty)->http['responseBody']);

        $json = (new Response())->withStringBody('{"token":"secret","name":"John"}')->withType('application/json');
        Configure::write('InertiaCakephp.devtools.redact.keys', ['token']);
        $this->assertSame([
            'status' => 'present',
            'value' => ['token' => '[REDACTED]', 'name' => 'John'],
        ], $this->build($this->request(), $json)->http['responseBody']);

        $text = (new Response())->withStringBody('plain body')->withType('text/plain');
        $this->assertSame(['status' => 'present', 'value' => 'plain body'], $this->build($this->request(), $text)->http['responseBody']);
    }

    /**
     * Malformed JSON response falls back to the raw string.
     *
     * @return void
     */
    public function testMalformedJsonResponseFallsBackToRawString(): void
    {
        $response = (new Response())->withStringBody('{not valid json')->withType('application/json');

        $this->assertSame(['status' => 'present', 'value' => '{not valid json'], $this->build($this->request(), $response)->http['responseBody']);
    }

    /**
     * Textual response body with invalid UTF-8 is omitted as binary.
     *
     * @return void
     */
    public function testTextualResponseBodyWithInvalidUtf8IsOmittedAsBinary(): void
    {
        $response = (new Response())->withStringBody("valid\xB1\x31text")->withType('text/plain');

        $this->assertSame(['status' => 'omitted', 'reason' => 'binary'], $this->build($this->request(), $response)->http['responseBody']);
    }

    /**
     * Inertia response body variants are captured from the payload.
     *
     * @return void
     */
    public function testInertiaResponseBodyVariantsAreCapturedFromPayload(): void
    {
        $string = $this->request(payload: ['responseBody' => 'rendered html']);
        $this->assertSame(['status' => 'present', 'value' => 'rendered html'], $this->build($string, new Response())->http['responseBody']);

        Configure::write('InertiaCakephp.devtools.redact.keys', ['token']);
        $array = $this->request(payload: ['responseBody' => ['props' => ['token' => 'secret', 'name' => 'John']]]);
        $this->assertSame([
            'status' => 'present',
            'value' => ['props' => ['token' => '[REDACTED]', 'name' => 'John']],
        ], $this->build($array, new Response())->http['responseBody']);

        $null = $this->request(payload: ['responseBody' => null]);
        $this->assertSame(['status' => 'empty'], $this->build($null, new Response())->http['responseBody']);

        $scalar = $this->request(payload: ['responseBody' => 42]);
        $this->assertSame(['status' => 'present', 'value' => 42], $this->build($scalar, new Response())->http['responseBody']);
    }

    /**
     * Non-Inertia write request bodies are recorded as metadata only.
     *
     * @return void
     */
    public function testNonInertiaWriteRequestBodiesAreRecordedAsMetadataOnly(): void
    {
        $request = new ServerRequest([
            'url' => 'http://localhost/save',
            'environment' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['name' => 'John'],
        ]);

        $this->assertSame(['status' => 'omitted', 'reason' => 'non-inertia-request'], $this->build($request, new Response())->http['requestBody']);
    }

    /**
     * Inertia JSON request body is redacted.
     *
     * @return void
     */
    public function testInertiaJsonRequestBodyIsRedacted(): void
    {
        Configure::write('InertiaCakephp.devtools.redact.keys', ['password']);

        $request = new ServerRequest([
            'url' => 'http://localhost/save',
            'environment' => [
                'REQUEST_METHOD' => 'POST',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_INERTIA' => 'true',
            ],
            'input' => (string)json_encode(['password' => 'secret', 'name' => 'John']),
        ]);

        $this->assertSame([
            'status' => 'present',
            'value' => ['password' => '[REDACTED]', 'name' => 'John'],
        ], $this->build($request, new Response())->http['requestBody']);
    }

    /**
     * Binary request body is omitted.
     *
     * @return void
     */
    public function testBinaryRequestBodyIsOmitted(): void
    {
        $request = new ServerRequest([
            'url' => 'http://localhost/upload',
            'environment' => [
                'REQUEST_METHOD' => 'POST',
                'CONTENT_TYPE' => 'application/octet-stream',
                'HTTP_X_INERTIA' => 'true',
            ],
            'input' => "\xff\xfe\x00\x01binary",
        ]);

        $this->assertSame(['status' => 'omitted', 'reason' => 'binary'], $this->build($request, new Response())->http['requestBody']);
    }

    /**
     * Uploaded files are summarized.
     *
     * @return void
     */
    public function testUploadedFilesAreSummarized(): void
    {
        $request = new ServerRequest([
            'url' => 'http://localhost/upload',
            'environment' => ['REQUEST_METHOD' => 'POST', 'HTTP_X_INERTIA' => 'true'],
            'post' => ['name' => 'John'],
            'files' => ['avatar' => FakeUploadedFile::fake('resume.pdf', 12)],
        ]);

        $body = $this->build($request, new Response())->http['requestBody'];

        $this->assertSame('present', $body['status']);
        $this->assertSame('John', $body['value']['name']);
        $this->assertSame('resume.pdf', $body['value']['avatar']['name']);
        $this->assertSame(12 * 1024, $body['value']['avatar']['size']);
        $this->assertArrayHasKey('mimeType', $body['value']['avatar']);
    }

    /**
     * Headers are flattened to strings and sensitive values redacted.
     *
     * @return void
     */
    public function testHeadersAreFlattenedAndRedacted(): void
    {
        Configure::write('InertiaCakephp.devtools.redact.headers', ['authorization']);

        $request = $this->request(headers: [
            'Authorization' => 'Bearer secret',
            'Accept' => 'application/json',
        ]);
        $request = $request->withAddedHeader('X-Multi', 'a')->withAddedHeader('X-Multi', 'b');

        $response = (new Response())->withAddedHeader('X-Response-Multi', 'x')->withAddedHeader('X-Response-Multi', 'y');

        $entry = $this->build($request, $response);

        $this->assertSame('[REDACTED]', $entry->http['requestHeaders']['authorization']);
        $this->assertSame('application/json', $entry->http['requestHeaders']['accept']);
        $this->assertSame('a, b', $entry->http['requestHeaders']['x-multi']);
        $this->assertSame('x, y', $entry->http['responseHeaders']['x-response-multi']);
    }

    /**
     * Prop values are sanitized and huge values are preserved.
     *
     * @return void
     */
    public function testPropValuesAreSanitizedAndHugeValuesPreserved(): void
    {
        $huge = array_map(fn(int $i): array => ['id' => $i, 'name' => 'User ' . $i], range(1, 5000));

        $request = $this->request(payload: [
            'component' => 'Users/Index',
            'propValues' => [
                'users' => $huge,
                'blob' => "\xB1\x31",
                'nested' => ['ok' => 'value', 'bad' => "\xB1\x31"],
            ],
        ]);

        $entry = $this->build($request, new Response());

        $this->assertCount(5000, $entry->propValues['users']);
        $this->assertSame('[UNSERIALIZABLE]', $entry->propValues['blob']);
        $this->assertSame('value', $entry->propValues['nested']['ok']);
        $this->assertSame('[UNSERIALIZABLE]', $entry->propValues['nested']['bad']);
    }

    /**
     * Route and render source fall back when absent from payload.
     *
     * @return void
     */
    public function testRouteAndRenderSourceFallBackWhenAbsent(): void
    {
        $entry = $this->build($this->request(uri: 'http://localhost/'), new Response());

        $this->assertSame(['name' => null, 'uri' => '', 'action' => null], $entry->route);
        $this->assertNull($entry->renderSource);
    }

    /**
     * Recorder never lets a builder failure 500 the response.
     *
     * @return void
     */
    public function testRecorderNeverLetsBuilderFailure500TheResponse(): void
    {
        DevTool::setRecorder(new RequestRecorder(
            new SourceLocator(),
            new PropClassifier(),
            new ThrowingIncomingEntryBuilder(new SourceLocator()),
            new EntryStore(),
        ));

        $request = $this->request();
        $response = (new Response())->withStringBody('real response body');

        $result = DevTool::recorder($request)->respondedWith($request, $response);

        $this->assertSame('real response body', (string)$result->getBody());
        $this->assertSame(200, $result->getStatusCode());
        $this->assertNotNull($result->getHeaderLine(DevToolHeader::DEVTOOLS_ID));
    }

    /**
     * Build does not throw on a pathological response.
     *
     * @return void
     */
    public function testBuildDoesNotThrowOnPathologicalResponse(): void
    {
        $request = new ServerRequest([
            'url' => 'http://localhost/save',
            'environment' => [
                'REQUEST_METHOD' => 'POST',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_INERTIA' => 'true',
            ],
            'input' => "\xff\xfe not json",
        ]);

        $response = (new Response())->withStringBody("body\xB1\x31")->withStatus(500)->withType('text/plain');

        $entry = $this->build($request, $response);

        $this->assertSame(['status' => 'omitted', 'reason' => 'binary'], $entry->http['responseBody']);
        $this->assertNotEmpty($entry->id);
    }
}
