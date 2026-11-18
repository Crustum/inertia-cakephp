<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\DevTool\DevToolHeader;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;
use Crustum\InertiaCakephp\Support\Header;
use DateTimeImmutable;
use JsonSerializable;
use Psr\Http\Message\MessageInterface;
use TestApp\Support\ExampleMiddleware;
use TestApp\Support\FakeUploadedFile;

/**
 * Middleware devtools test.
 */
class MiddlewareDevToolsTest extends DevToolTestCase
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
        Configure::write('InertiaCakephp.devtools.except', ['health', '_inertia/devtools*']);
    }

    /**
     * Decode a JSON response body.
     *
     * @param \Cake\Http\Response $response Response
     * @return mixed
     */
    protected function json(Response $response): mixed
    {
        return json_decode((string)$response->getBody(), true);
    }

    /**
     * Devtools id header is set on every response.
     *
     * @return void
     */
    public function testDevtoolsIdHeaderIsSetOnEveryResponse(): void
    {
        $response = $this->runMiddleware(new InertiaMiddleware(), $this->makeRequest('/devtools-target'), fn(): Response => new Response());

        $this->assertSame(200, $response->getStatusCode());
        $id = $response->getHeaderLine(DevToolHeader::DEVTOOLS_ID);

        $this->assertNotSame('', $id);
    }

    /**
     * Devtools parent out header is set on redirects.
     *
     * @return void
     */
    public function testDevtoolsParentOutHeaderIsSetOnRedirects(): void
    {
        $response = $this->runMiddleware(new InertiaMiddleware(), $this->makeRequest('/devtools-redirect'), fn(): Response => (new Response())->withStatus(302)->withLocation('/elsewhere'));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertNotSame('', $response->getHeaderLine(DevToolHeader::DEVTOOLS_OUTGOING_PARENT));
    }

    /**
     * Initial Inertia HTML response includes the devtools id script tag.
     *
     * @return void
     */
    public function testInitialHtmlResponseIncludesDevtoolsIdScriptTag(): void
    {
        $request = $this->makeRequest('/devtools-html');
        $response = $this->runMiddleware(new ExampleMiddleware(), $request, function (ServerRequest $request): Response {
            $page = $this->inertia->render('Users/Index', ['name' => 'Alice'])->toArray($request);

            return (new Response())
                ->withType('text/html')
                ->withStringBody('<html><body>' . json_encode($page) . '</body></html>');
        });

        $this->assertSame(200, $response->getStatusCode());
        $content = (string)$response->getBody();

        $this->assertStringContainsString('data-inertia-devtools-id', $content);
        $this->assertStringContainsString('</body>', $content);
        $this->assertMatchesRegularExpression('/<script data-inertia-devtools-id type="application\/json">"[A-Z0-9]+"<\/script><\/body>/', $content);
    }

    /**
     * Base path is reported when the app is served from a subdirectory.
     *
     * @return void
     */
    public function testBasePathIsReportedFromSubdirectory(): void
    {
        $request = $this->makeRequest('/portal/devtools-html')->withAttribute('base', '/portal');
        $response = $this->runMiddleware(new ExampleMiddleware(), $request, function (ServerRequest $request): Response {
            $page = $this->inertia->render('Users/Index', ['name' => 'Alice'])->toArray($request);

            return (new Response())
                ->withType('text/html')
                ->withStringBody('<html><body>' . json_encode($page) . '</body></html>');
        });

        $this->assertSame('/portal', $response->getHeaderLine(DevToolHeader::DEVTOOLS_BASE_PATH));
        $this->assertMatchesRegularExpression(
            '/<script data-inertia-devtools-id data-inertia-devtools-base-path="\/portal" type="application\/json">"[A-Z0-9]+"<\/script><\/body>/',
            (string)$response->getBody(),
        );
    }

    /**
     * No base path is reported for the origin root.
     *
     * @return void
     */
    public function testNoBasePathIsReportedForOriginRoot(): void
    {
        $request = $this->makeRequest('/devtools-html');
        $response = $this->runMiddleware(new ExampleMiddleware(), $request, function (ServerRequest $request): Response {
            $page = $this->inertia->render('Users/Index', ['name' => 'Alice'])->toArray($request);

            return (new Response())
                ->withType('text/html')
                ->withStringBody('<html><body>' . json_encode($page) . '</body></html>');
        });

        $this->assertSame('', $response->getHeaderLine(DevToolHeader::DEVTOOLS_BASE_PATH));
        $this->assertStringNotContainsString('data-inertia-devtools-base-path', (string)$response->getBody());
    }

    /**
     * HTML responses that render no Inertia page are left untouched.
     *
     * @return void
     */
    public function testHtmlResponsesWithoutInertiaPageAreLeftUntouched(): void
    {
        $response = $this->runMiddleware(new InertiaMiddleware(), $this->makeRequest('/devtools-plain-html'), fn(): Response => (new Response())
            ->withType('text/html')
            ->withStringBody('<html><body><h1>hi</h1></body></html>'));

        $this->assertSame('<html><body><h1>hi</h1></body></html>', (string)$response->getBody());
        $this->assertNotSame('', $response->getHeaderLine(DevToolHeader::DEVTOOLS_ID));
    }

    /**
     * Initial Inertia page load is recorded as initial.
     *
     * @return void
     */
    public function testInitialPageLoadIsRecordedAsInitial(): void
    {
        $request = $this->makeRequest('/devtools-initial');
        $this->runMiddleware(new InertiaMiddleware(), $request, function (ServerRequest $request): Response {
            $page = $this->inertia->render('Users/Index', ['name' => 'Alice'])->toArray($request);

            return (new Response())->withStringBody((string)json_encode($page));
        });

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame('initial', $entry['__meta']['requestType']);
        $this->assertSame('Users/Index', $entry['__meta']['component']);
    }

    /**
     * Non-Inertia requests without a rendered page are recorded as HTTP.
     *
     * @return void
     */
    public function testNonInertiaRequestsWithoutPageAreRecordedAsHttp(): void
    {
        $this->runMiddleware(new InertiaMiddleware(), $this->makeRequest('/devtools-raw'), fn(): Response => (new Response())->withStringBody('ok'));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame('http', $entry['__meta']['requestType']);
        $this->assertNull($entry['__meta']['component']);
    }

    /**
     * Inertia JSON response is not HTML injected.
     *
     * @return void
     */
    public function testInertiaJsonResponseIsNotHtmlInjected(): void
    {
        $request = $this->makeRequest('/devtools-json', 'GET', ['X-Inertia' => 'true']);
        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withType('application/json')->withStringBody('{"ok":true}'));

        $this->assertStringNotContainsString('data-inertia-devtools-id', (string)$response->getBody());
        $this->assertNotSame('', $response->getHeaderLine(DevToolHeader::DEVTOOLS_ID));
    }

    /**
     * Excluded paths do not set the devtools headers.
     *
     * @return void
     */
    public function testExcludedPathsDoNotSetDevtoolsHeaders(): void
    {
        $response = $this->runMiddleware(new InertiaMiddleware(), $this->makeRequest('/health'), fn(): Response => (new Response())->withStringBody('ok'));

        $this->assertSame('', $response->getHeaderLine(DevToolHeader::DEVTOOLS_ID));
        $this->assertNull($this->lastSavedEntry());
    }

    /**
     * Non-Inertia POST body is recorded as metadata only.
     *
     * @return void
     */
    public function testNonInertiaPostBodyIsRecordedAsMetadataOnly(): void
    {
        $request = new ServerRequest([
            'url' => '/devtools-form',
            'environment' => ['REQUEST_METHOD' => 'POST'],
            'post' => ['password' => 'sekret', 'name' => 'alice'],
        ]);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStringBody('ok'));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame(['status' => 'omitted', 'reason' => 'non-inertia-request'], $entry['http']['requestBody']);
        $this->assertSame(['status' => 'present', 'value' => 'ok'], $entry['http']['responseBody']);
    }

    /**
     * Non-Inertia JSON response body is captured and redacted.
     *
     * @return void
     */
    public function testNonInertiaJsonResponseBodyIsCapturedAndRedacted(): void
    {
        $request = $this->makeRequest('/devtools-api');
        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withType('application/json')->withStringBody((string)json_encode([
            'token' => 'sekret',
            'name' => 'alice',
        ])));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame([
            'status' => 'present',
            'value' => ['token' => '[REDACTED]', 'name' => 'alice'],
        ], $entry['http']['responseBody']);
    }

    /**
     * Object props are recorded as the JSON the client received.
     *
     * @return void
     */
    public function testObjectPropsAreRecordedAsJsonTheClientReceived(): void
    {
        $request = $this->makeRequest('/devtools-objects', 'GET', ['X-Inertia' => 'true']);
        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(ServerRequest $request): Response => $this->inertia->toCakeResponse(
            $this->inertia->render('Users/Show', [
                'date' => new DateTimeImmutable('2026-01-01 10:00:00'),
                'resource' => new class implements JsonSerializable {
                    /**
                     * Specify data which should be serialized to JSON.
                     *
                     * @return array<string, mixed>
                     */
                    public function jsonSerialize(): mixed
                    {
                        return ['id' => 7, 'name' => 'Jane'];
                    }
                },
            ]),
            $request,
        ));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame('present', $entry['http']['responseBody']['status']);
        $this->assertSame(
            $this->json($response)['props'],
            $entry['http']['responseBody']['value']['props'],
        );
        $this->assertSame([], $entry['http']['responseBody']['value']['props']['errors']);
        $this->assertSame(
            $this->json($response)['props']['date'],
            $entry['http']['responseBody']['value']['props']['date'],
        );
        $this->assertSame(['id' => 7, 'name' => 'Jane'], $entry['http']['responseBody']['value']['props']['resource']);
    }

    /**
     * Non-textual response body is omitted.
     *
     * @return void
     */
    public function testNonTextualResponseBodyIsOmitted(): void
    {
        $this->runMiddleware(new InertiaMiddleware(), $this->makeRequest('/devtools-binary'), fn(): Response => (new Response())->withStringBody('DATA')->withType('application/octet-stream'));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame(['status' => 'omitted', 'reason' => 'non-textual'], $entry['http']['responseBody']);
    }

    /**
     * Password and token fields are replaced with the redacted marker.
     *
     * @return void
     */
    public function testPasswordAndTokenFieldsAreReplaced(): void
    {
        Configure::write('InertiaCakephp.devtools.redact.keys', ['password', 'token']);

        $request = new ServerRequest([
            'url' => '/devtools-api',
            'environment' => [
                'REQUEST_METHOD' => 'POST',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_INERTIA' => 'true',
            ],
            'input' => (string)json_encode(['password' => 'sekret', 'token' => 't', 'name' => 'alice']),
        ]);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStringBody('ok'));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame('present', $entry['http']['requestBody']['status']);
        $this->assertSame('[REDACTED]', $entry['http']['requestBody']['value']['password']);
        $this->assertSame('[REDACTED]', $entry['http']['requestBody']['value']['token']);
        $this->assertSame('alice', $entry['http']['requestBody']['value']['name']);
    }

    /**
     * Uploaded files are summarized instead of serialized.
     *
     * @return void
     */
    public function testUploadedFilesAreSummarized(): void
    {
        $request = new ServerRequest([
            'url' => '/devtools-upload',
            'environment' => ['REQUEST_METHOD' => 'POST', 'HTTP_X_INERTIA' => 'true'],
            'post' => ['name' => 'alice'],
            'files' => ['avatar' => FakeUploadedFile::fake('avatar.pdf', 100)],
        ]);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStringBody('ok'));

        $entry = $this->lastSavedEntry();

        $this->assertSame('present', $entry['http']['requestBody']['status']);
        $this->assertSame('alice', $entry['http']['requestBody']['value']['name']);
        $this->assertSame('avatar.pdf', $entry['http']['requestBody']['value']['avatar']['name']);
        $this->assertSame(100 * 1024, $entry['http']['requestBody']['value']['avatar']['size']);
        $this->assertArrayHasKey('mimeType', $entry['http']['requestBody']['value']['avatar']);
    }

    /**
     * Binary request bodies are omitted instead of stored.
     *
     * @return void
     */
    public function testBinaryRequestBodiesAreOmitted(): void
    {
        $request = new ServerRequest([
            'url' => '/devtools-binary',
            'environment' => [
                'REQUEST_METHOD' => 'POST',
                'CONTENT_TYPE' => 'application/octet-stream',
                'HTTP_X_INERTIA' => 'true',
            ],
            'input' => "\xff\xfe\x00\x01binary",
        ]);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStringBody('ok'));

        $entry = $this->lastSavedEntry();

        $this->assertSame(['status' => 'omitted', 'reason' => 'binary'], $entry['http']['requestBody']);
    }

    /**
     * Precognition requests are classified before partial requests.
     *
     * @return void
     */
    public function testPrecognitionRequestsAreClassifiedFirst(): void
    {
        $request = $this->makeRequest('/devtools-precognition', 'POST', [
            Header::INERTIA => 'true',
            Header::PRECOGNITION => 'true',
            Header::PARTIAL_COMPONENT => 'Users/Form',
            Header::PARTIAL_ONLY => 'errors',
        ]);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStatus(422)->withType('application/json')->withStringBody('{"errors":{"name":"Required"}}'));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame('precognition', $entry['__meta']['requestType']);
        $this->assertSame(422, $entry['__meta']['status']);
    }

    /**
     * Route metadata falls back to the request for non-Inertia redirects.
     *
     * @return void
     */
    public function testRouteMetadataFallsBackToRequestRoute(): void
    {
        $request = $this->makeRequest('/devtools-redirect-route', 'POST');
        $request = $request->withAttribute('params', [
            '_name' => 'devtools.redirect',
            'uses' => fn(): string => 'redirect',
        ]);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStatus(302)->withLocation('/elsewhere'));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame('devtools.redirect', $entry['route']['name']);
        $this->assertSame('/devtools-redirect-route', $entry['route']['uri']);
        $this->assertSame('Closure', $entry['route']['action']);
        $this->assertSame(__FILE__, $entry['route']['actionSource']['file']);
        $this->assertIsInt($entry['route']['actionSource']['line']);
    }

    /**
     * Tab and parent headers are recorded in entry metadata.
     *
     * @return void
     */
    public function testTabAndParentHeadersAreRecorded(): void
    {
        $request = $this->makeRequest('/devtools-headers', 'GET', [
            DevToolHeader::DEVTOOLS_TAB => 'tab-uuid-1',
            DevToolHeader::DEVTOOLS_INCOMING_PARENT => 'parent-id-1',
            DevToolHeader::DEVTOOLS_VISIT => 'visit-id-1',
            Header::INERTIA => 'true',
            Header::PARTIAL_COMPONENT => 'TestComponent',
        ]);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStringBody('ok'));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame('tab-uuid-1', $entry['__meta']['tabUuid']);
        $this->assertSame('parent-id-1', $entry['__meta']['batchId']);
        $this->assertSame('visit-id-1', $entry['__meta']['visitId']);
    }

    /**
     * Prefetch sets parent out to its own id.
     *
     * @return void
     */
    public function testPrefetchSetsParentOutToItsOwnId(): void
    {
        $request = $this->makeRequest('/devtools-prefetch', 'GET', [
            Header::INERTIA => 'true',
            'Purpose' => 'prefetch',
            DevToolHeader::DEVTOOLS_TAB => 'tab-prefetch',
            DevToolHeader::DEVTOOLS_INCOMING_PARENT => 'originating-page',
        ]);

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStringBody('ok'));

        $id = $response->getHeaderLine(DevToolHeader::DEVTOOLS_ID);
        $parentOut = $response->getHeaderLine(DevToolHeader::DEVTOOLS_OUTGOING_PARENT);

        $this->assertNotSame('', $id);
        $this->assertSame($id, $parentOut);

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame('originating-page', $entry['__meta']['batchId']);
        $this->assertSame('prefetch', $entry['__meta']['requestType']);
    }

    /**
     * Deferred follow-up requests are classified as deferred.
     *
     * @return void
     */
    public function testDeferredFollowUpRequestsAreClassifiedAsDeferred(): void
    {
        $request = $this->makeRequest('/devtools-deferred', 'GET', [
            Header::INERTIA => 'true',
            Header::PARTIAL_COMPONENT => 'SomeComponent',
            Header::PARTIAL_ONLY => 'heavyData',
            DevToolHeader::DEVTOOLS_DEFERRED => '1',
        ]);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStringBody('ok'));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame('deferred', $entry['__meta']['requestType']);
    }

    /**
     * Partial requests without the deferred header stay partial.
     *
     * @return void
     */
    public function testPartialRequestsWithoutDeferredHeaderStayPartial(): void
    {
        $request = $this->makeRequest('/devtools-partial-plain', 'GET', [
            Header::INERTIA => 'true',
            Header::PARTIAL_COMPONENT => 'SomeComponent',
            Header::PARTIAL_ONLY => 'heavyData',
        ]);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStringBody('ok'));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame('partial', $entry['__meta']['requestType']);
    }

    /**
     * Redirect responses keep request intent and record redirect location.
     *
     * @return void
     */
    public function testRedirectResponsesKeepIntentAndRecordLocation(): void
    {
        $request = $this->makeRequest('/devtools-redirect-type', 'POST', [Header::INERTIA => 'true']);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStatus(302)->withLocation('/elsewhere'));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame('navigate', $entry['__meta']['requestType']);
        $this->assertSame(302, $entry['__meta']['status']);
        $this->assertSame('/elsewhere', $entry['__meta']['redirectLocation']);
    }

    /**
     * External location responses keep request intent and record redirect location.
     *
     * @return void
     */
    public function testExternalLocationResponsesKeepIntentAndRecordLocation(): void
    {
        $request = $this->makeRequest('/devtools-location-type', 'POST', [Header::INERTIA => 'true']);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): MessageInterface => (new Response())->withStatus(409)->withHeader(Header::LOCATION, 'https://example.com'));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame('navigate', $entry['__meta']['requestType']);
        $this->assertSame(409, $entry['__meta']['status']);
        $this->assertSame('https://example.com', $entry['__meta']['redirectLocation']);
    }

    /**
     * Partial requests echo the incoming parent header as parent out.
     *
     * @return void
     */
    public function testPartialRequestsEchoIncomingParentAsParentOut(): void
    {
        $request = $this->makeRequest('/devtools-partial', 'GET', [
            Header::INERTIA => 'true',
            Header::PARTIAL_COMPONENT => 'SomeComponent',
            DevToolHeader::DEVTOOLS_TAB => 'tab-partial',
            DevToolHeader::DEVTOOLS_INCOMING_PARENT => 'parent-batch-id',
        ]);

        $response = $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStringBody('ok'));

        $this->assertSame('parent-batch-id', $response->getHeaderLine(DevToolHeader::DEVTOOLS_OUTGOING_PARENT));
    }

    /**
     * Full navigation records no batch id from incoming parent header.
     *
     * @return void
     */
    public function testFullNavigationRecordsNoBatchId(): void
    {
        $request = $this->makeRequest('/devtools-full-nav', 'GET', [
            DevToolHeader::DEVTOOLS_TAB => 'tab-uuid-2',
            DevToolHeader::DEVTOOLS_INCOMING_PARENT => 'should-be-ignored',
        ]);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStringBody('ok'));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertNull($entry['__meta']['batchId']);
    }

    /**
     * Full Inertia reload groups under the incoming parent header.
     *
     * @return void
     */
    public function testFullInertiaReloadGroupsUnderIncomingParent(): void
    {
        $request = $this->makeRequest('/devtools-reload', 'GET', [
            Header::INERTIA => 'true',
            DevToolHeader::DEVTOOLS_TAB => 'tab-reload',
            DevToolHeader::DEVTOOLS_INCOMING_PARENT => 'origin-page-id',
        ]);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStringBody('ok'));

        $entry = $this->lastSavedEntry();

        $this->assertNotNull($entry);
        $this->assertSame('origin-page-id', $entry['__meta']['batchId']);
    }

    /**
     * Sensitive request headers have their values redacted.
     *
     * @return void
     */
    public function testSensitiveRequestHeadersAreRedacted(): void
    {
        $request = $this->makeRequest('/devtools-secret', 'GET', [
            'Authorization' => 'Bearer secret',
            'Cookie' => 'sid=abc',
            'X-XSRF-TOKEN' => 'csrf-value',
            'Accept' => 'application/json',
        ]);

        $this->runMiddleware(new InertiaMiddleware(), $request, fn(): Response => (new Response())->withStringBody('ok'));

        $headers = $this->lastSavedEntry()['http']['requestHeaders'];

        $this->assertSame('[REDACTED]', $headers['authorization']);
        $this->assertSame('[REDACTED]', $headers['cookie']);
        $this->assertSame('[REDACTED]', $headers['x-xsrf-token']);
        $this->assertSame('application/json', $headers['accept']);
    }
}
