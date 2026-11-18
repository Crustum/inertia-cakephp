# CakePHP InertiaCakephp Plugin

- [Introduction](#introduction)
- [Installation](#installation)
    - [Installing the Plugin](#installing-the-plugin)
    - [Configuration](#configuration)
    - [Root View and AppView Setup](#root-view-and-appview-setup)
- [Rendering Pages](#rendering-pages)
    - [The Inertia Locator](#the-inertia-locator)
    - [Controller Rendering](#controller-rendering)
    - [View Convention](#view-convention)
    - [Component Names](#component-names)
    - [Root View Data](#root-view-data)
- [How It Works](#how-it-works)
- [Middleware Pipeline](#middleware-pipeline)
    - [Customizing the Middleware](#customizing-the-middleware)
- [The Protocol](#the-protocol)
    - [Page Object](#page-object)
    - [Request Headers](#request-headers)
    - [Response Headers](#response-headers)
    - [Status Codes](#status-codes)
    - [First Visit vs Inertia Visit](#first-visit-vs-inertia-visit)
    - [Asset Version Conflicts](#asset-version-conflicts)
    - [Redirects](#redirects)
    - [Empty Responses](#empty-responses)
- [Shared Data](#shared-data)
    - [Sharing Props](#sharing-props)
    - [Default Shared Props](#default-shared-props)
    - [Reading and Flushing Shared Data](#reading-and-flushing-shared-data)
    - [Once-Shared Data](#once-shared-data)
- [Props](#props)
    - [Lazy Evaluation](#lazy-evaluation)
    - [Prop Value Types](#prop-value-types)
    - [Nested Paths](#nested-paths)
    - [Optional Props](#optional-props)
    - [Always Props](#always-props)
    - [Deferred Props](#deferred-props)
    - [Merging Props](#merging-props)
    - [Scroll Props](#scroll-props)
    - [Once Props](#once-props)
    - [Live Props](#live-props)
    - [Big Integers](#big-integers)
    - [Composing Categories](#composing-categories)
- [Partial Reloads](#partial-reloads)
- [Flash Data](#flash-data)
    - [Flashing Data](#flashing-data)
    - [CakePHP Flash Messages](#cakephp-flash-messages)
- [Redirects and History](#redirects-and-history)
    - [Back Responses](#back-responses)
    - [External Redirects](#external-redirects)
    - [Fragments](#fragments)
    - [Clearing History](#clearing-history)
    - [Encrypting History](#encrypting-history)
- [Validation](#validation)
    - [Validation Flow](#validation-flow)
    - [Session Error Shape](#session-error-shape)
    - [Error Bags](#error-bags)
    - [Request Objects](#request-objects)
    - [Rule Sources](#rule-sources)
    - [The ValidateRequest Attribute](#the-validaterequest-attribute)
    - [The Validating Controller Factory](#the-validating-controller-factory)
    - [Validation Failure Responses](#validation-failure-responses)
    - [Entity Forms](#entity-forms)
- [Precognition](#precognition)
    - [Precognitive Requests](#precognitive-requests)
    - [Success and Failure Responses](#success-and-failure-responses)
    - [Validate-Only Subsets](#validate-only-subsets)
    - [Testing Precognition](#testing-precognition)
- [CSRF and Form Protection](#csrf-and-form-protection)
    - [Sharing the CSRF Token](#sharing-the-csrf-token)
    - [Form Tokens](#form-tokens)
    - [Handling Mismatches](#handling-mismatches)
- [File Uploads](#file-uploads)
- [Client Features Without Server API](#client-features-without-server-api)
- [Server-Side Rendering](#server-side-rendering)
    - [SSR Configuration](#ssr-configuration)
    - [The HTTP Gateway](#the-http-gateway)
    - [Hot Module Reloading](#hot-module-reloading)
    - [Disabling and Excluding SSR](#disabling-and-excluding-ssr)
    - [Configuring the SSR Request](#configuring-the-ssr-request)
    - [SSR Failure Handling](#ssr-failure-handling)
    - [SSR Console Commands](#ssr-console-commands)
- [Error Handling](#error-handling)
    - [The Exception Renderer](#the-exception-renderer)
    - [Custom Exception Pages](#custom-exception-pages)
    - [Component Not Found](#component-not-found)
    - [Deferred Callbacks](#deferred-callbacks)
- [Asset Versioning](#asset-versioning)
- [Authentication Props](#authentication-props)
- [Broadcasting Payloads](#broadcasting-payloads)
- [Testing](#testing)
    - [Asserting Pages](#asserting-pages)
    - [Testing Partial Reloads](#testing-partial-reloads)
    - [Testing Deferred Props](#testing-deferred-props)
    - [Testing Flash Data](#testing-flash-data)
    - [Disabling SSR During Tests](#disabling-ssr-during-tests)
    - [Available Assertions](#available-assertions)
- [DevTools and Debug Panel](#devtools-and-debug-panel)
    - [DevTool Configuration](#devtool-configuration)
    - [DevTool Protocol](#devtool-protocol)
    - [DevTool Routes and Storage](#devtool-routes-and-storage)
    - [DebugKit Panel](#debugkit-panel)
- [Console Commands](#console-commands)
- [Configuration Reference](#configuration-reference)
- [Appendix: Headers and Session Keys](#appendix-headers-and-session-keys)

<a name="introduction"></a>
## Introduction

The **InertiaCakephp** plugin (`crustum/inertia-cakephp`, `Crustum\InertiaCakephp`) brings the Inertia.js server-side adapter to CakePHP 5.4. Controllers, routing, middleware, authentication, and data fetching stay server-side; the view layer is replaced with JavaScript page components.

The plugin implements the PHP side of the Inertia protocol only. It builds **page objects** (`component`, `props`, `url`, `version`, metadata) and returns them as JSON for Inertia visits or as HTML on the first visit, with **shared props** (`errors`, `auth`, `csrfToken`), once-shared props, and flash data (including CakePHP `FlashComponent` messages). Partial reloads are supported alongside deferred props, merge/scroll/once/live prop metadata, and big-integer preservation.

It also resolves the **asset version** (emitting `409` conflicts on mismatch), handles **redirects** (`302` to `303` conversion, `409` fragment and location responses, previous-URL storage), validates through request objects with **Precognition** short-circuit responses, renders server-side through an HTTP gateway with health checks and console commands, renders exceptions as Inertia error pages with the real status code, and records requests for DevTools plus a DebugKit panel.

> [!NOTE]
> This documentation covers the PHP adapter only. Client setup (`createInertiaApp`, page components, `<Link>`, `router`, form helpers) lives in the Inertia docs and is intentionally not duplicated here beyond the wire contract the server implements.

<a name="installation"></a>
## Installation

<a name="installing-the-plugin"></a>
### Installing the Plugin

Install via Composer (PHP `>= 8.2`, `cakephp/cakephp` `^5.4`; `crustum/broadcasting` `^1.3` is a hard dependency used by live props):

```bash
composer require crustum/inertia-cakephp
bin/cake plugin load Crustum/InertiaCakephp
```

> [!NOTE]
> Register the plugin in `config/plugins.php` (or `Application::bootstrap()`).

> [!TIP]
> **After the plugin is loaded**, install configuration with PluginManifest (optional dependency `crustum/plugin-manifest`):

```bash
bin/cake manifest install --plugin Crustum/InertiaCakephp
```

That copies `config/inertia_cakephp.php` to the application `CONFIG` directory and appends loading of that file to `config/bootstrap.php`. The manifest provider (`src/Manifest/InertiaCakephpManifest.php`) is standalone, so the plugin loads and runs without `crustum/plugin-manifest` installed.

Alternatively, load the plugin in `Application.php`:

```php
// In src/Application.php
public function bootstrap(): void
{
    parent::bootstrap();

    $this->addPlugin('Crustum/InertiaCakephp');
}
```

If you prefer not to use PluginManifest, copy `vendor/crustum/inertia-cakephp/config/inertia_cakephp.php` to `config/inertia_cakephp.php` and load it from bootstrap:

```php
if (file_exists(CONFIG . 'inertia_cakephp.php')) {
    Configure::load('inertia_cakephp', 'default');
}
```

The plugin constructor wires itself up automatically. `middleware()` inserts `InertiaMiddleware` right after `AuthenticationMiddleware` (falling back to queue end when no authentication middleware is present, never registering twice), so shared `auth` props resolve from the request identity. `routes()` registers `GET /_inertia/devtools/entries` and `GET /_inertia/devtools/entries/{id}` when DevTools are enabled, `console()` adds `inertia check-ssr`, `inertia start-ssr`, and `inertia stop-ssr`, and `services()` registers shared `Gateway`, `PageFactory`, `SsrState`, `EntryStore`, `EntriesRepository`, and `RequestRecorder` instances in the container.

<a name="configuration"></a>
### Configuration

All settings live under the `InertiaCakephp` Configure key, read as `Configure::read('InertiaCakephp.*')`

See [Configuration Reference](#configuration-reference) for every key.

<a name="root-view-and-appview-setup"></a>
### Root View and AppView Setup

Add `InertiaViewTrait` to the application view class to keep host integrations (helpers from `AppView::initialize()`, layout, events) while gaining Inertia page building by convention:

```php
use Crustum\InertiaCakephp\View\InertiaViewTrait;

class AppView extends View
{
    use InertiaViewTrait;
}
```

A single `AppView` stays the default for mixed apps. The controller marker (`inertia()` view option) or an explicit page (`component` / `inertiaPage` view var) opts a request into Inertia; everything else renders as before. Alternatively, `InertiaView` (stock trait implementation for apps without a custom `AppView`) and `InertiaJsonView` are available as explicit view classes.

The shared root template lives at `templates/Inertia/<rootView>` (default `app`), rendered inside the application layout like any other view. No per-controller copies are needed; the layout is resolved by Cake conventions (app default, overridable per controller).

<a name="rendering-pages"></a>
## Rendering Pages

<a name="the-inertia-locator"></a>
### The Inertia Locator

`Crustum\InertiaCakephp\Inertia` is a static locator over the shared `PageFactory`. Every factory method is available statically through `__callStatic` (`share`, `render`, `version`, `optional`, `defer`, `merge`, `always`, `once`, `live`, `scroll`, `location`, `flash`, `back`, and the rest); unknown methods throw a `LogicException`. Prefer constructor injection of `PageFactory` where practical; the locator exists for prop closures and legacy call sites.

```php
use Crustum\InertiaCakephp\Inertia;

Inertia::share('appName', 'My App');
$page = Inertia::render('Users/Show', ['user' => $user]);
```

Use `Inertia::getInstance()` when you need the factory itself (for example, `ControllerTrait::inertia()` with no component returns it), and `Inertia::setInstance()` to swap it in tests. The factory resolves from the container (`ContainerRegistry`) when available, otherwise it constructs a default instance.

<a name="controller-rendering"></a>
### Controller Rendering

The default path is glue-free: actions set view vars and the application view (with `InertiaViewTrait`) builds the page by convention. For explicit or custom cases, use `ControllerTrait`:

```php
use Crustum\InertiaCakephp\Controller\ControllerTrait;

class UsersController extends AppController
{
    use ControllerTrait;

    public function show(): void
    {
        $user = $this->Users->get($this->request->getParam('id'));

        // Custom case: component + props stored as view vars, page built
        // in render() so Controller.beforeRender listeners (shared props)
        // always run first.
        $this->inertia('Users/Show', ['user' => $user]);
    }
}
```

`inertia(?string $component, array $props)` behavior: with `null` it returns the shared `PageFactory` for direct calls (`$this->inertia()->share(...)`, `->version(...)`); with a component name it marks the view builder with the `inertia` option, sets template path `Inertia` and template `getRootView()` for **initial** (non-Inertia) visits, stores `component` plus each prop as a view var, and returns `null` so the controller renders normally. Controllers defining their own `render()` keep it: the class method wins over the trait method.

For Inertia (XHR) visits, `ControllerTrait::render()` dispatches `Controller.beforeRender` first (an event result `Response` wins; a stopped event returns the controller response), then builds the page — either from an explicit `inertiaPage` view var (`Page` instance) or from the convention (see below) — and returns `toCakeResponse()`. A non-200 status set during the action (for example `422` validation failures) is preserved. Initial visits keep the stock HTML shell render.

There are no global helper functions (no `inertia()` helper); the trait and the `Inertia` locator are the entry points.

> [!WARNING]
> Only return the minimum data each page needs. Component names, URLs passed as props, and every prop value are visible client-side.

<a name="view-convention"></a>
### View Convention

When neither `component` nor `inertiaPage` is set, the component name defaults to `{Controller}/{Action}` with the action ucwords-ed (`Users/show` becomes `Users/Show`). All public view vars become props except names starting with `_` and the reserved vars `component`, `inertiaPage`, `page`. Entity/form state collected by `EntityForm::collect()` is merged in (see [Entity Forms](#entity-forms)). Error rendering (`error*` templates, `Error` controller or template path) and non-Inertia views bypass page building and render stock.

To bypass the convention with a prebuilt page:

```php
$page = Inertia::getInstance()->render('Users/Show', ['user' => $user]);
$this->set('inertiaPage', $page);
```

Explicit `View` classes cover non-`AppView` apps: `InertiaView` is the stock `InertiaViewTrait` implementation (prefer the trait when the app has its own view class, so host helpers and initialization survive), and `InertiaJsonView` serializes the page for client-side visits — honoring `X-Inertia-Partial-Data` by rendering only the listed view vars, otherwise all of them, under the convention component name.

`Page` also supports `with()` / `withViewData()` for incremental building (see [Root View Data](#root-view-data)), `rootView()` for a per-page root template, and `getComponent()` / `getRootView()` accessors. `with()` accepts a key, a map, or a `ProvidesInertiaProperties` provider (appended for per-page resolution); `withViewData()` accepts a key or a map.

<a name="component-names"></a>
### Component Names

`PageFactory::render()` accepts `string`, `BackedEnum` (uses `value`), or `UnitEnum` (uses `name`):

```php
Inertia::render(UserPages::Show, ['user' => $user]);
```

`transformComponentUsing(?Closure)` renames components before existence checks and page building:

```php
Inertia::transformComponentUsing(fn(string $name): string => str_replace('.', '/', $name));
```

With `InertiaCakephp.pages.ensure_pages_exist` enabled, rendering a component with no file under `pages.paths` throws `ComponentNotFoundException`. Configure `pages.paths` (directories searched) and `pages.extensions` (default `js`, `vue`; the published config ships `js`, `jsx`, `svelte`, `ts`, `tsx`, `vue`). Existence checks use a flat glob over paths × extensions (dedicated source-dir glob, not the Cake PHP-template cascade — JS pages live by the frontend build config).

<a name="root-view-data"></a>
### Root View Data

`Page::withViewData()` sets template-only data (`$meta`, `$page`) that is available to the root template but **never** sent to the client:

```php
$page = Inertia::render('Users/Show', ['user' => $user]);
$page->withViewData(['meta' => $meta]);
```

`getViewData()` returns that data for the template layer. `InertiaHelper::root($page, 'app')` renders the root element with the JSON page (`JSON_HEX_TAG` escaping) or the SSR body when SSR dispatches; `head($page, $slot)` renders SSR head content or the `$slot` fallback.

<a name="how-it-works"></a>
## How It Works

Routing, controllers, middleware, authentication, and data fetching are all server-side. Inertia replaces the view layer with page components: all data is fetched before render, so there is no loading state on the server side and no separate API layer is needed.

The **first visit** returns normal HTML: the root template with a `<div id="app">` mount point and a `<script type="application/json" data-page="app">` payload. Script content escapes `</script` sequences (forward slashes become `\/`); it is not HTML-entity encoded, since the browser does not decode entities inside script elements and JSON parsing would fail. Subsequent visits are XHR requests carrying `X-Inertia: true`, which the server detects and answers with the page object as JSON (`application/json` with `X-Inertia: true` and `Vary: X-Inertia`); the client then swaps the page component and updates history from the JSON payload.

<a name="middleware-pipeline"></a>
## Middleware Pipeline

Every response passes through `InertiaMiddleware::process()`, which handles most cross-cutting protocol behavior. It starts DevTools recording and registers the `inertia`, `inertia-partial-component`, and `inertia-partial-data` request detectors, then sets the factory asset version, shares `share()` props, applies `shareOnce()` props, sets the root view, and applies the URL resolver before handing the request to the application; the response then gets `Vary: X-Inertia` (existing values preserved), and session flash data is reflashed when the response is a redirect. For Inertia visits only, the middleware stores the current URL for `back()` (when enabled and eligible), returns `409` on asset-version mismatch for `GET`, converts empty `200` responses to `back()`, rewrites `302` to `303` after `PUT`/`PATCH`/`DELETE`/`QUERY`, and converts fragment redirects to `409` with `X-Inertia-Redirect`.

`EnsureGetOnRedirect` applies the same `302` to `303` normalization standalone; `EncryptHistoryMiddleware` enables history encryption for a route group. All three are standalone PSR-15 middlewares the host may append to its own queue:

```php
use Crustum\InertiaCakephp\Middleware\EnsureDeferredCallbacksRun;
use Crustum\InertiaCakephp\Middleware\EnsureGetOnRedirect;

$middlewareQueue->add(new EnsureDeferredCallbacksRun());
$middlewareQueue->add(new EnsureGetOnRedirect());
```

<a name="customizing-the-middleware"></a>
### Customizing the Middleware

Subclass `InertiaMiddleware` and override the extension points (mirroring the upstream `HandleInertiaRequests` pattern):

| Method | Purpose |
|--------|---------|
| `version(ServerRequest)` | Asset version (default: `App.assetUrl` hash, `build/manifest.json`, `mix-manifest.json`) |
| `share(ServerRequest)` | Default shared props (`errors`, `auth`, `csrfToken`) |
| `shareOnce(ServerRequest)` | Per-request once-shared props |
| `rootView(ServerRequest)` | Root template name (default `app`) |
| `urlResolver()` | Closure returning the page URL |
| `shouldStoreCurrentUrl($request, $response)` | Previous-URL storage policy |
| `resolveValidationErrors(ServerRequest)` | Session errors to `errors` prop mapping |
| `onEmptyResponse()`, `onRedirectWithFragment()`, `onVersionChange()` | Control-response builders |

Customize the page URL and component names without a subclass:

```php
// Relative URL (path + query, trailing slash preserved) is the default;
// override per app when proxies or subpaths need it.
Inertia::resolveUrlUsing(fn(ServerRequest $request): string => $request->getRequestTarget());

// Rename components before existence checks and page building.
Inertia::transformComponentUsing(fn(string $name): string => str_replace('.', '/', $name));
```

> [!NOTE]
> The middleware sets the factory version on every request, so `Inertia::version()` in a controller is overwritten. Customize versioning by overriding `version()`, not by calling the factory.

<a name="the-protocol"></a>
## The Protocol

<a name="page-object"></a>
### Page Object

Required keys on every page: `component` (string), `props` (object, always including `errors`), `url` (string), `version` (string). Optional keys, emitted only when non-empty:

| Key | Meaning |
|-----|---------|
| `encryptHistory` | `true` — client encrypts history state |
| `clearHistory` | `true` — client clears history after render |
| `preserveBigIntegers` | `true` — client decodes unsafe integers as `BigInt` via `{"$bigint": "<digits>"}` markers |
| `preserveFragment` | `true` — client reapplies the `#fragment` after a fragment redirect |
| `mergeProps` / `prependProps` / `deepMergeProps` | Append/prepend/deep-merge labels for partial reloads |
| `matchPropsOn` | `["propPath.keyField"]` match keys, split at the last dot |
| `scrollProps` | `{path: {pageName, previousPage, nextPage, currentPage, reset}}` infinite-scroll state |
| `deferredProps` | `{group: [keys]}` announced on full visits only |
| `rescuedProps` | Keys whose deferred resolver threw with `rescue: true` (partial only) |
| `sharedProps` | Top-level keys registered via `share()` |
| `onceProps` | `{key: {prop, expiresAt}}` remembered props (`expiresAt` in milliseconds, `null` for no expiry; key differs from prop name with custom `as()`) |
| `liveProps` | `{path: {listeners: [{channel: {name, type}, events}], throttle?}}` broadcast listeners (channel names unprefixed, type separate) |
| `flash` | One-time payload (not props, not history) |

Empty optional values are omitted; the client treats a missing field like an empty one.

A minimal page object:

```json
{
    "component": "User/Edit",
    "props": {"errors": {}, "user": {"name": "Jonathan"}},
    "url": "/user/123",
    "version": "6b16b94d7c51cbe5b1fa42aac98241d5"
}
```

<a name="request-headers"></a>
### Request Headers

| Header | Purpose |
|--------|---------|
| `X-Inertia` | `true` marks an Inertia visit; its absence means a first (HTML) visit |
| `X-Requested-With` | `XMLHttpRequest` on Ajax visits (used with `store_previous_url`) |
| `Accept` | `text/html, application/xhtml+xml` |
| `Content-Type` | `application/json` on JSON visits |
| `X-Inertia-Version` | Asset version the client rendered with (omitted when empty) |
| `X-XSRF-TOKEN` | CSRF token read from the `XSRF-TOKEN` cookie |
| `Purpose` | `prefetch` on prefetch visits |
| `X-Inertia-Partial-Component` | Component name for a partial reload |
| `X-Inertia-Partial-Data` | Comma list of props to include (`only`) |
| `X-Inertia-Partial-Except` | Comma list of props to exclude (`except`) |
| `X-Inertia-Reset` | Comma list of props to reset (resolved without the merge label) |
| `Cache-Control` | `no-cache` on reload requests |
| `X-Inertia-Error-Bag` | Named error bag for validation errors |
| `X-Inertia-Infinite-Scroll-Merge-Intent` | `prepend` flips a scroll prop to prepend mode |
| `X-Socket-Id` | Broadcaster connection id, sent on same-origin requests for `toOthers()` exclusion |
| `X-Inertia-Except-Once-Props` | Comma list of remembered once keys the client holds |
| `Precognition` | `true` marks a precognitive validation attempt |
| `Precognition-Validate-Only` | Comma list of field patterns to validate |

The middleware registers `inertia`, `inertia-partial-component`, and `inertia-partial-data` request detectors for application code:

```php
if ($this->request->is('inertia')) {
    // Inertia visit: return JSON-friendly payloads
}
``` Header name constants live in `Crustum\InertiaCakephp\Support\Header`; Precognition header constants live on `Crustum\InertiaCakephp\Precognition\Precognition`.

<a name="response-headers"></a>
### Response Headers

| Header | Purpose |
|--------|---------|
| `X-Inertia` | `true` on Inertia JSON responses (`toCakeResponse()`) |
| `Vary` | Always includes `X-Inertia` (plus `Precognition` on factory-handled validating responses) |
| `X-Inertia-Version` | Server asset version, on `409` version-conflict responses |
| `X-Inertia-Location` | `409` target for a full `window.location` visit (external URL, asset mismatch) |
| `X-Inertia-Redirect` | `409` target (full URL with fragment) for a new Inertia `GET` visit |
| `Precognition` | `true` on precognitive responses |
| `Precognition-Success` | `true` with `204` when precognitive validation passes |

`409` control responses carry no `X-Inertia` header: they instruct navigation instead of rendering a page.

<a name="status-codes"></a>
### Status Codes

| Status | Meaning |
|--------|---------|
| `200` | HTML shell or Inertia JSON page |
| `302 Found` | Standard redirect; the browser re-sends `X-Inertia` to the target, and only the final response is inspected |
| `303 See Other` | Middleware rewrites `302` to `303` after `PUT`, `PATCH`, `DELETE`, and `QUERY` so the browser follows with `GET` |
| `409 Conflict` | Control response: `X-Inertia-Location` (full visit), `X-Inertia-Redirect` (fragment `GET`), or version mismatch |
| `204` | Precognition success (empty, `Precognition: true` + `Precognition-Success: true`) |
| `422` | Validation failure (`{message, errors}` JSON; `Precognition: true` when precognitive) |

An Inertia JSON response with status `400` or greater fires the client's cancelable HTTP-exception event before rendering; canceling it stops the render.

<a name="first-visit-vs-inertia-visit"></a>
### First Visit vs Inertia Visit

`toCakeResponse()` throws a `LogicException` for non-Inertia requests: initial visits render through the view layer (`InertiaViewTrait` / `ControllerTrait::render()` HTML path, which also dispatches SSR into the root template). Inertia visits receive `application/json` with the `X-Inertia: true` header. The same `Page::toArray()` code path builds the payload for both, so HTML and JSON can never diverge.

<a name="asset-version-conflicts"></a>
### Asset Version Conflicts

On `GET` Inertia visits the middleware compares `X-Inertia-Version` against `PageFactory::getVersion()` (a missing header counts as empty string). On mismatch it returns the `location()` response for the current URI plus the `X-Inertia-Version` header, forcing a full reload that busts the asset cache. Session flash is kept through the redirect. Non-`GET` requests never receive a direct `409`; the `GET` redirect that follows them may. Background requests (polling, reloads) skip the forced visit client-side. See [Asset Versioning](#asset-versioning) for version sources.

<a name="redirects"></a>
### Redirects

Redirects issued during an Inertia visit keep working because the browser re-sends `X-Inertia` to the target. Two cases return `409` control responses instead of following the redirect: fragment redirects (`X-Inertia-Redirect`, prefetch excluded) and external/forced locations (`X-Inertia-Location`). See [Redirects and History](#redirects-and-history).

<a name="empty-responses"></a>
### Empty Responses

A `200` Inertia response with an empty body and no `Content-Disposition` is converted to `back()` (`onEmptyResponse`), sending the user to the previous location instead of rendering nothing.
<a name="shared-data"></a>
## Shared Data

<a name="sharing-props"></a>
### Sharing Props

Share data across all Inertia responses with `Inertia::share()`:

```php
Inertia::share('appName', 'My App');
Inertia::share(['locale' => $locale, 'timezone' => $tz]);
```

Keys merge into every page built afterwards. Accepted key shapes: string key plus value, key/value map, `ArrayableInterface` (merged via `toArray()`), or `ProvidesInertiaProperties` (appended as a provider, resolved per page via `toInertiaProperties(RenderContext{component, request})`, merged into the prop map). Closures are lazy — they run only when the prop is actually resolved for the response, so prefer them for expensive data. Page props override shared props on key collision; namespace shared data to avoid collisions. Use shared data sparingly: it ships with every response.

Providers encapsulate prop groups for reuse across pages. A `ProvidesInertiaProperties` instance under a numeric key merges its map into the props:

```php
use Crustum\InertiaCakephp\Prop\ProvidesInertiaProperties;
use Crustum\InertiaCakephp\Prop\RenderContext;

final class UserPermissions implements ProvidesInertiaProperties
{
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'canEdit' => true,
            'component' => $context->component, // which page is rendering
        ];
    }
}

Inertia::share([$permissionsProvider]);
Inertia::render('UserProfile', [$permissionsProvider, 'user' => $user]);
```

<a name="default-shared-props"></a>
### Default Shared Props

`InertiaMiddleware::share()` registers three shared keys on every request:

```php
[
    'errors' => /* AlwaysProp resolving session validation errors lazily */,
    'auth' => fn(): array => $this->resolveAuthUser($request),
    'csrfToken' => $request->getAttribute('csrfToken'),
]
```

The `errors` entry is an `AlwaysProp` resolving lazily at page-build time (controllers write session `errors` during the action, after the middleware ran, so the read must be late); see [Validation](#validation). The `auth` entry resolves from the request `identity` attribute (see [Authentication Props](#authentication-props)), and `csrfToken` forwards the `csrfToken` request attribute (see [CSRF and Form Protection](#csrf-and-form-protection)).

<a name="reading-and-flushing-shared-data"></a>
### Reading and Flushing Shared Data

```php
$all = Inertia::getShared();
$appName = Inertia::getShared('appName', 'fallback');
Inertia::flushShared();
```

`getShared(?string $key, mixed $default)` reads the factory registry (providers resolve through `PropertyContext{key, props, request}`); `flushShared()` clears it (useful in tests and long-running processes).

<a name="once-shared-data"></a>
### Once-Shared Data

`shareOnce()` registers a prop that is remembered by the client across navigations (see [Once Props](#once-props)):

```php
Inertia::shareOnce('countries', fn() => $countriesTable->find()->all());
```

It creates an `OnceProp`, shares it under the key, and returns the prop so `as()`, `fresh()`, and `until()` can be chained. `InertiaMiddleware::shareOnce()` is the per-request hook for the same — override it in an application middleware subclass to share once-props per request. Values that are already `OnceProp` instances are shared as-is.

<a name="props"></a>
## Props

<a name="lazy-evaluation"></a>
### Lazy Evaluation

Plain closures in props are lazy: they run only when the prop is selected for the response (full visit or matching partial reload). Filters apply **before** any closure runs, so excluded props never execute their queries. This is the main tool for keeping full visits cheap alongside [Partial Reloads](#partial-reloads):

```php
Inertia::render('Users/Show', [
    'user' => $user,
    'activity' => fn() => $this->Activity->forUser($user->id),
]);
```

<a name="prop-value-types"></a>
### Prop Value Types

Each resolved value passes through one pipeline (`PropsResolver::resolveValue`): scroll merge-intent, rescue guard, callable invocation, `ProvidesInertiaProperty::toInertiaProperty(PropertyContext)`, `ArrayableInterface::toArray()`, Cake `CollectionInterface::toArray()`, Guzzle promise `wait()`, `ResponsableInterface::toResponse()` (uses `getData(true)` when available), `JsonSerializable::jsonSerialize()`.

| Type | Resolution |
|------|------------|
| Scalars, arrays, `null` | Sent as-is |
| `Closure` | Invoked when the prop is resolved |
| `ArrayableInterface` | `toArray()` |
| `Cake\Collection\CollectionInterface` | `toArray()` |
| `ProvidesInertiaProperties` | `toInertiaProperties(RenderContext{component, request})`; usable directly in `render()`/`with()` or mixed inside a prop array under a numeric key |
| `ProvidesInertiaProperty` | `toInertiaProperty(PropertyContext{key, props, request})` per prop; gives access to the prop key (for example to merge with `Inertia::getShared($context->key, [])`) |
| `ResponsableInterface` | `toResponse(ServerRequest)` |
| `JsonSerializable` | `jsonSerialize()` |
| Guzzle promises | `wait()` (kept for promise-returning data sources) |
| Entities / query results | Convert to arrays before returning; only needed fields |

Double resolution applies: when a closure (or provider) returns another prop-type instance (for example `defer()` returning `merge()`), the inner prop is resolved too, and may itself be filtered on a full visit.

<a name="nested-paths"></a>
### Nested Paths

Prop-type wrappers (`optional()`, `defer()`, `merge()`, and friends) work inside closures and nested arrays at any depth, and partial `only`/`except` headers address them with dot paths (`auth.user`, `posts.data`). Top-level dot-notation prop keys are unpacked into nested arrays (`Hash::insert`), resolving intermediate closures and `Arrayable`/collection segments along the way so the path stays traversable:

```php
Inertia::render('Dashboard', [
    'auth.user' => fn() => $this->Auth->user(), // props.auth.user
]);
```

<a name="optional-props"></a>
### Optional Props

`Inertia::optional()` props never resolve on a full visit — only when a partial reload explicitly selects them via `only`/`except`:

```php
Inertia::render('Users/Index', [
    'users' => Inertia::optional(fn() => $usersTable->find()->all()),
]);
```

`OptionalProp` also implements `IgnoreFirstLoad` marker semantics, and chains `once()` (remembered optionals) and `live()` listeners. The old `Inertia::lazy()` API does not exist in this adapter — use `optional()`.

<a name="always-props"></a>
### Always Props

`Inertia::always()` props are always evaluated and ignore partial `only`/`except` filters:

```php
Inertia::share('errors', Inertia::always(fn() => $this->resolveErrors()));
```

The middleware shares `errors` this way so validation errors overwrite stale client errors even on partial reloads. `AlwaysProp` accepts any value (closures resolve lazily) and carries no page-object metadata. It also supports `live()` listeners.

<a name="deferred-props"></a>
### Deferred Props

`Inertia::defer()` splits expensive props out of the initial payload. Full visits skip them and announce `deferredProps: {group: [keys]}`; the client then fetches each group with a follow-up partial in parallel:

```php
Inertia::render('Users/Index', [
    'user' => $user,
    'permissions' => Inertia::defer(fn() => $permissionsTable->find()->all(), group: 'sidebar', rescue: true),
]);
```

Signature: `defer(callable $callback, string $group = 'default', bool $rescue = false)`. With `rescue: true`, a throwing resolver is reported through `Log::error()`, omitted from `props` (never sent as `null`), the response stays `200`, and the key is listed in `rescuedProps` on the partial response. Chains `once()`, mergeable behavior (`merge()`/`deepMerge()`/`matchOn()`), and `live()`.

<a name="merging-props"></a>
### Merging Props

`Inertia::merge()` / `Inertia::deepMerge()` label props for merging (instead of replacing) on partial reloads. Full visits always replace, even with the label:

```php
Inertia::render('Users/Index', [
    'users' => Inertia::merge($users),
    'chat' => Inertia::deepMerge($chatData)->matchOn('messages.id'),
]);
```

Only partial reloads merge. Placement control (from `MergesPropsTrait`); root level appends by default:

```php
Inertia::merge($items); // append at root (default)
Inertia::merge($items)->prepend(); // prepend at root
Inertia::merge($paginated)->append('data'); // merge nested path, replace the rest
Inertia::merge($chatData)->prepend('messages');
Inertia::merge($dashboard)->append(['notifications', 'activities']);
Inertia::merge($postData)->append('data', matchOn: 'id'); // append + match strategy
Inertia::merge($complex)->append(['users.data' => 'id', 'messages' => 'uuid']);
```

`matchOn(string|array)` records match strategies; the resolver emits them as `matchPropsOn: ["<propPath>.<keyField>"]`, splitting at the last dot (`conversations.data.id` matches items of `conversations.data` by `id`). `X-Inertia-Reset` (sent with `Reset` + `Partial-Data`) re-resolves the listed props without the merge label, replacing them. Combining `merge()` with `live()` throws a `LogicException` — live props may not be merge props. `deepMerge()` predates nested-path `merge()`; in most cases `merge()` with `append()`/`prepend()` is sufficient. Combinable with `defer()` and `once()`.

<a name="scroll-props"></a>
### Scroll Props

`Inertia::scroll()` is a merge prop for paginated (infinite-scroll) data, wrapping items under a key (default `data`) with pagination metadata:

```php
use Crustum\InertiaCakephp\Prop\ScrollMetadata;

Inertia::render('Posts/Index', [
    'posts' => Inertia::scroll(
        $paginated->toArray(),
        metadata: ScrollMetadata::fromPaginated($paginated),
    ),
]);
```

Signature: `scroll(mixed $value, string $wrapper = 'data', ProvidesScrollMetadata|callable|null $metadata = null)`. `ScrollMetadata::fromPaginated()` accepts a Cake `PaginatedInterface` and derives `pageName: 'page'`, previous/next/current page numbers (`hasPrevPage()`/`hasNextPage()`/`currentPage()`). For other paginators, pass a custom `ProvidesScrollMetadata` (`getPageName()`, `getPreviousPage()`, `getNextPage()`, `getCurrentPage()`) or a callback receiving the data that returns one. The `X-Inertia-Infinite-Scroll-Merge-Intent: prepend` header flips the prop to prepend mode for that response (`configureMergeIntent()`), and `X-Inertia-Reset` re-resolves scroll props with `scrollProps[path].reset = true`. The merge label targets the inner array (for example `mergeProps: ["posts.data"]`). Deferred scroll props emit no `scrollProps` metadata on the full visit. `ScrollProp` also chains `defer()`, mergeable behavior, `once()`, and `live()`.

For paginators other than Cake's (which always report `pageName: 'page'`), provide a custom metadata provider:

```php
use Crustum\InertiaCakephp\Prop\ProvidesScrollMetadata;

final class CursorScrollMetadata implements ProvidesScrollMetadata
{
    public function __construct(protected array $page) {}

    public function getPageName(): string { return 'cursor'; }
    public function getPreviousPage(): int|string|null { return $this->page['prev'] ?? null; }
    public function getNextPage(): int|string|null { return $this->page['next'] ?? null; }
    public function getCurrentPage(): int|string|null { return $this->page['current'] ?? null; }
}

Inertia::scroll($items, metadata: new CursorScrollMetadata($page));
// or lazily: metadata: fn($data) => new CursorScrollMetadata($data)
```

<a name="once-props"></a>
### Once Props

`Inertia::once()` props are sent once and then excluded (`X-Inertia-Except-Once-Props`) until they expire or the page stops providing them:

```php
Inertia::render('Billing', [
    'plans' => Inertia::once(fn() => $plansTable->find()->all()),
]);
```

Fluent control (from `ResolvesOnceTrait`); `once()` itself is the modifier and accepts all three at once:

```php
Inertia::once(fn() => $rates, as: 'rates', until: new DateTime('+1 day'));
'plans' => Inertia::once($cb)->as('plans')->until(3600)->fresh($condition),
```

`fresh(bool = true)` forces re-resolution, ignoring the remembered copy, while `until(DateTimeInterface|DateInterval|int)` sets expiry in seconds, emitted as `expiresAt` in milliseconds (computed as `time() + ttl`, or `null` for no expiry). `as(BackedEnum|UnitEnum|string)` shares one resolver under a custom key across different prop names, so the `onceProps` key may differ from the prop name; the remembered key is `getKey() ?? path` — the custom key when set, otherwise the prop path. A partial `only` always resolves the prop even when the client remembers it, since the except-once list is ignored on partials, and a `fresh()` prop also resolves on full visits, replacing the client's copy with the new value and `expiresAt`.

The conditional-auth pattern avoids stale data: return a once prop when authenticated and `null` otherwise, so each signed-out response overwrites the remembered user. Prefetch includes remembered once props, while an expired once prop invalidates the prefetch cache. The `once()` modifier chains onto `defer()`, `merge()`, and `optional()` props.

<a name="live-props"></a>
### Live Props

`Inertia::live()` refreshes a prop with a partial reload whenever a broadcast event arrives:

```php
Inertia::render('Orders/Show', [
    'order' => Inertia::live($order, on: $orderUpdatedEvent, channel: 'orders.1', throttle: 1000),
]);
```

Signature: `live(mixed $value, mixed $on = null, string|Channel|array|null $channel = null, ?int $throttle = null)`. `$on` accepts event instances, class strings, or lists; `$channel` accepts plain names (public), `Channel` instances, or lists (explicit channel overrides the event's channels). Emitted as `liveProps: {path: {listeners: [{channel: {name, type}, events}], throttle?}}` with unprefixed channel names (`private-`, `presence-`, `private-encrypted-` prefixes stripped) and the type carried separately.

Instance events implementing `BroadcastableInterface` use `broadcastEvent()` for the name and `broadcastChannel()` for channels, while other objects use `broadcastAs()` / `broadcastOn()`. Class-string events resolve without calling the constructor; when the name or channels depend on payload data, pass an instance instead (a `LogicException` explains which to pass), and strings that look like class names but do not exist throw as well. Channels keyed by connection use the `Broadcasting.default` connection, and a live prop with no events throws a `LogicException`.

Refreshes are partial reloads (merge/scroll/once semantics apply); an event may instead carry direct values under `__inertia.props` (resolved like page props, keyed by prop path with dot notation for nested props — but prop-type wrappers such as `optional()` do not apply there), and the client sends `X-Socket-Id` so the sender can be excluded. Each prop throttles separately (default one second client-side). See [Broadcasting Payloads](#broadcasting-payloads). `LiveProp` also chains onto deferred, optional, once, and always props — but never onto merge props.

Channel types and event sources:

| Channel value | Type | Events default |
|---------------|------|----------------|
| `'orders.1'` (plain string) | `public` | from the event |
| `new Channel('stats')` | `public` | from the event |
| `new PrivateChannel('orders.1')` | `private` | from the event |
| `new PresenceChannel('room.1')` | `presence` | from the event |
| `new EncryptedPrivateChannel('orders.1')` | `encrypted-private` | from the event |

Broadcast payload values from the event itself:

```php
use Crustum\Broadcasting\Channel\PrivateChannel;
use Crustum\InertiaCakephp\Inertia;

public function broadcastChannel(): Channel|array
{
    return new PrivateChannel("orders.{$this->order->id}");
}

public function broadcastData(): ?array
{
    return [
        'order_id' => $this->order->id,
        ...Inertia::broadcastProps(['order' => $this->order]),
    ];
}
```

Keys of `broadcastProps()` are prop names (dot notation for nested paths). Every subscriber of the channel receives the same payload, and channel authorization only runs at subscribe time — only broadcast values every subscriber may see.

<a name="big-integers"></a>
### Big Integers

JavaScript-unsafe integers (outside `±9007199254740991`) can be preserved exactly. Enable globally:

```php
'preserve_big_integers' => (bool)env('INERTIA_PRESERVE_BIG_INTEGERS', false),
```

or per page with `Page::preserveBigIntegers(bool = true)` (pass `false` to opt a response out). Emits `preserveBigIntegers: true`; the client decodes markers back to native `BigInt`:

```php
Inertia::render('Users/Show', ['id' => 900719925474099988]);
// response carries {"$bigint": "900719925474099988"}
```

Integers in the safe range stay numbers, so one prop may arrive as a number or a `BigInt` depending on its value. Flash data receives the same treatment. Arrays, plain objects, `JsonSerializable`, and user classes (via public properties) are inspected recursively with cycle protection; `BackedEnum` values are inspected, plain enums pass through, and built-in PHP classes such as `DateTime` pass through untouched through their own handlers. Markers revive only on pages with big-integer support enabled, so applications that already send their own `{"$bigint": "..."}` objects keep receiving plain objects elsewhere.

<a name="composing-categories"></a>
### Composing Categories

A prop may belong to several categories — deferred and mergeable, once and deferred, scroll and deferred — modeled as independent flags/traits rather than one class per combination. The page object carries every label that applies, subject to the mode, the partial filters, and the reset rules:

```php
Inertia::render('Dashboard', [
    // deferred + mergeable: announced in deferredProps, merged once loaded
    'results' => Inertia::defer(fn() => $query->all())->deepMerge(),
    // merge + once: merged on partials, remembered across pages
    'activity' => Inertia::merge(fn() => $user->recentActivity())->once(),
    // deferred + once: loaded once, then remembered
    'permissions' => Inertia::defer(fn() => $permissionsTable->find()->all())->once(),
    // optional + once: never on full visits, remembered once requested
    'categories' => Inertia::optional(fn() => $categoriesTable->find()->all())->once(),
]);
```

`deferredProps` appears only on full visits; `rescuedProps` only on partials; merge/scroll/once/live metadata repeats on each response containing those props.

<a name="partial-reloads"></a>
## Partial Reloads

Partial reloads re-request the current page with `X-Inertia-Partial-Component` plus `X-Inertia-Partial-Data` (`only`) and/or `X-Inertia-Partial-Except` (`except`). Only the same component is treated as a partial; a different component name (for example when session expiry renders Login) falls back to a full visit. The `only` filter narrows first, then `except` excludes, with dot paths (`auth.user`) selecting nested branches — a parent path also matches when a filter names its descendant, so resolving `auth` proceeds when `only` lists `auth.user`. Filters apply before closures run, so excluded props never execute their queries.

`AlwaysProp` ignores both filters and is always evaluated, while `OptionalProp` resolves only when listed in `only`/`except`. Deferred props are announced on full visits (`deferredProps`) and resolve on the follow-up partial, whose rescued failures appear as `rescuedProps`. Merge/scroll/once/live metadata repeats per response containing those props. The `errors` prop is shared as `Always`, so it overwrites client errors on every response; the client may use `preserveErrors` to keep existing errors when the server returns none.

<a name="flash-data"></a>
## Flash Data

Flash data is one-time, request-scoped payload exposed as `page.flash` — not props, not history. The client exposes it through the `inertia:flash` event (also as a DOM `inertia:flash` event); the `flash` event fires on every response carrying flash data and is not cancelable.

<a name="flashing-data"></a>
### Flashing Data

```php
Inertia::flash('message', 'User created successfully!');
Inertia::flash(['message' => 'Saved', 'newUserId' => $user->id]);

// Chaining with back() and render()...
return Inertia::flash('newUserId', $user->id)->back();
return Inertia::render('Projects/Index', ['projects' => $projects])->flash('highlight', $id);
return Inertia::flash('highlight', $id)->render('Projects/Index', ['projects' => $projects]);
```

Outside HTTP scope, values stage in `pendingFlash` (`Page::setPendingFlash()` / `Page::flash()`) and attach to the next rendered page; with a request they write to the `inertia.flash_data` session key merged over existing flashed data. The middleware reflashes flashed data across redirects (and version-mismatch `409`s) so it survives to the final page, and the page consumes it on send (`pullFlashed()` clears the key, so it never reappears in history). `getFlashed()` reads without consuming while `pullFlashed()` reads and removes; `Page::flash()` accepts `BackedEnum` keys (using `value`), `UnitEnum` keys (using `name`), or maps. Client-side `router.flash()` merges or replaces flash without a server request.

Read flashed data outside page rendering when needed:

```php
$flashed = Inertia::getFlashed($this->request);
$flashed = Inertia::pullFlashed($this->request); // consume
```

<a name="cakephp-flash-messages"></a>
### CakePHP Flash Messages

Framework flashes reach Inertia pages without host wiring: `Page` consumes the `Flash` session key (like `FlashHelper` does on read) and maps every bag's messages into the ordered `toasts` list (`{type, message, bag}`); the default `flash` bag additionally provides the single `toast` entry (`{type, message}`) clients consume, last message wins. Element names (`flash/success`, plugin `Plugin.flash/error`) map to `success`/`error`/`warning`/`info`, falling back to the bag name when it matches, else `info`. Explicit `Inertia::flash()` keys always win over derived ones.

<a name="redirects-and-history"></a>
## Redirects and History

<a name="back-responses"></a>
### Back Responses

`Inertia::back()` redirects to the previous location, first hit wins: the same-origin referer (`ServerRequest::referer(true)`, which strips the host and drops external URLs), failing that a relative `Referer` header (`/path...`, since absolute external referers are ignored to avoid open redirects), then the `inertia.previous_url` session value (written by the middleware on `GET` Inertia visits when `store_previous_url` is enabled; the route `_name` param is stored alongside as `inertia.previous_route` when present), and finally the `$fallback` (`false` keeps the historic `'/'` default).

```php
return Inertia::back($this->request, fallback: '/users');
return Inertia::back($this->request, status: 303, fallback: '/users');
```

Prefetch and precognitive requests are never stored as the previous URL; partial reloads of the rendered component are not stored either. Enable storage with `'store_previous_url' => true` (off by default). Override `InertiaMiddleware::shouldStoreCurrentUrl()` for custom policy (for example to skip `admin.*` routes).

<a name="external-redirects"></a>
### External Redirects

`Inertia::location()` forces a full `window.location` visit. For Inertia requests it returns `409` with `X-Inertia-Location` (an XHR visit cannot follow an external redirect carrying only Inertia headers); for plain requests it returns a normal `302`:

```php
return Inertia::location('https://example.com/export.csv', $this->request);
```

`ControllerTrait::inertiaLocation()` is the controller sugar for the same call. Accepts a URL string or a redirect `Response` (uses its `Location` header, defaulting to `/`).

<a name="fragments"></a>
### Fragments

`Inertia::preserveFragment()` flags the next redirect so the client reapplies the `#fragment`:

```php
Inertia::preserveFragment();
return $this->redirect('/users?page=2#list');
```

The middleware converts fragment redirects on Inertia visits (non-prefetch) into `409` with `X-Inertia-Redirect`, and the page object carries `preserveFragment: true`. This is separate from `preserveFragment` on error responses: text fragments (`#:~:text=`) only work when the targeted text is in the initial HTML, which needs [Server-Side Rendering](#server-side-rendering).

<a name="clearing-history"></a>
### Clearing History

`Inertia::clearHistory()` clears the browser history on the next visit (emits `clearHistory: true`). The client may also clear history itself with `router.clearHistory()`.

<a name="encrypting-history"></a>
### Encrypting History

Opt-in history encryption (client uses `Crypto.subtle`, HTTPS only; key in sessionStorage; failed decryption falls back to a fresh server request):

```php
// Global default
'history' => ['encrypt' => (bool)env('INERTIA_ENCRYPT_HISTORY', false)],

// Per request
Inertia::encryptHistory();
Inertia::encryptHistory(false); // opt out for one response
```

`EncryptHistoryMiddleware` enables it for a route group (calls `encryptHistory()` then handles the request). Emits `encryptHistory: true` only when enabled.
<a name="validation"></a>
## Validation

<a name="validation-flow"></a>
### Validation Flow

Never return `422` directly to an Inertia visit. The CakePHP flow mirrors the adapter contract: redirect back, flash errors into the session, and let `InertiaMiddleware` share them as the `errors` prop. The client checks `page.props.errors` — non-empty means failure (`onError`/`error` event), empty means success. Form state is preserved client-side for unsafe methods.

For API-shaped endpoints (plain JSON, Precognition), the shared `RequestValidationException` renders `{message, errors}` with `422` directly (see [Validation Failure Responses](#validation-failure-responses)).

A manual redirect-with-errors flow writes the session shape the middleware reads:

```php
public function store(): ?Response
{
    $entity = $this->Users->newEntity($this->request->getData());

    if ($entity->hasErrors()) {
        $errors = [];
        foreach ($entity->getErrors() as $field => $messages) {
            $errors[$field] = array_values((array)$messages);
        }
        $this->request->getSession()->write('errors', $errors);

        return $this->redirect($this->request->referer());
    }

    $this->Users->saveOrFail($entity);

    Inertia::flash('toast', ['type' => 'success', 'message' => 'User created.']);

    return $this->redirect(['action' => 'index']);
}
```

Entity-bearing view vars take the shorter path: pass the entity to the view and `EntityForm` maps its errors and `required` columns onto props automatically (see [Entity Forms](#entity-forms)).

<a name="session-error-shape"></a>
### Session Error Shape

Controllers write `errors` to the session during the action; the middleware resolves them lazily at page-build time — a flat map `[field => [messages]]` for the default bag, or `[bag => [field => [messages]]]` for named bags.

`resolveValidationErrors()` maps every field to its full message list (mirroring the form helper, which renders all messages instead of truncating to the first one). Empty sessions resolve to `(object)[]` so the client always sees an object, and each bag resolves to an object too — empty maps encode as `{}` as the protocol requires, never as `[]`.

<a name="error-bags"></a>
### Error Bags

Clients select a bag with `X-Inertia-Error-Bag`. When the header is present and a `default` bag exists, the response exposes that bag's errors under the requested name; without the header, the default bag unwraps to the top level; named-only maps pass through keyed by bag. Pages with two forms sharing field names keep their errors apart via bags (client selects with the `errorBag` visit option or the form `error-bag` attribute).

<a name="request-objects"></a>
### Request Objects

Shared request objects implement `ValidatableRequest` — the Cake equivalent of a form request and the single rule source shared by the normal flow and the precognitive flow:

```php
use Cake\Form\Form;
use Cake\Validation\Validator;
use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\ValidatableRequest;

final class UpdateUserRequest extends RequestData implements ValidatableRequest
{
    public static function createFromArray(array $data): static { /* ... */ }
    public function toArray(): array { /* ... */ }
    public function validator(): Validator|Form { /* ... */ }
}
```

`RequestData` is the shared base: construction never validates and never throws on payload shape, so precognitive checks and the validating factory always reach the validator instead of a `500`. `toArray()` returns the data handed to the validator. `validator()` resolves rules from the attached or declared source (table validators are cloned before request-only additions, so hook rules never leak into the shared table instance; form instances are built fresh per call, a non-default set resolving to its validator). Override `rules(Validator|Form)` to add request-only fields — changing inherited table rules belongs to the model layer, where every consumer sees the same rows.

```php
protected function rules(Validator|Form $rules): Validator|Form
{
    return $rules->requirePresence('terms', 'create');
}
```

`RequestValidator::validate($request, $only)` is the single execution point used by both the attribute and the factory: uploaded files are stripped recursively (files are never uploaded or validated on precognitive requests), the validator runs, nested error maps flatten to dotted keys, and the result filters to the Validate-Only subset when one is given. `RequestParser::extract()` pulls data per `RequestToDtoSource` (`Body` → request data, `Query` → query params, `Request` → both, `Auto` → query for `GET`/`HEAD`, body data when non-empty falling back to query).

<a name="rule-sources"></a>
### Rule Sources

`ValidatedBy` (class attribute) names exactly one rule source: a table class (or registry alias/plugin alias `Vendor/Plugin.Alias`, or short alias) with an optional named validator `set`, or a form class. Tables keep rules in the model layer; forms own their rules for table-independent actions such as contact or password-reset requests:

```php
use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\ValidatedBy;

#[ValidatedBy(table: UsersTable::class, set: 'update')]
final class UpdateUserRequest extends RequestData
{
    // ...
}
```

Table names resolve through the application short name so instances stay shared with the rest of the application; plain aliases pass through for generic tables. Declaring neither or both sources throws a `LogicException` with the owner in the message; unknown table/form classes throw the same way, so misconfiguration stays loud.

<a name="the-validaterequest-attribute"></a>
### The ValidateRequest Attribute

`ValidateRequest` is an action-parameter attribute and explicit sibling of the core `RequestToDto`: it resolves the parameter from request data, requires the `ValidatableRequest` contract, validates through the shared routine, and throws `RequestValidationException` on failure:

```php
use Crustum\InertiaCakephp\Validation\ValidateRequest;

public function update(
    #[ValidateRequest(table: UsersTable::class, set: 'update')]
    UpdateUserRequest $data,
): ?Response {
    // ...
}
```

Constructor: `($class = null, $source = RequestToDtoSource::Auto, $table = null, $set = 'default', $form = null)`. The class may come from the parameter type-hint (plain type-hints need no attribute — the factory applies the same routine with the automatic source). `table` with optional named `set`, or `form` for table-independent actions, requires the shared `RequestData` object and takes precedence over class-level sources; anything else throws `InvalidParameterException` (a programming error, not a validation failure). The same precedence applies when attaching a source to an existing object by hand:

```php
$requestData = $requestData->withSource(
    RequestData::sourceFromConfig(UsersTable::class, 'update', null, 'action parameter $data'),
);
```

Safe methods (`GET`, `HEAD`) and ordinary Inertia page visits resolve **without validating** — the action owns the page flow there (it marshals, flashes, and renders the `422` page itself, so factory validation would only replace that page with a protocol-breaking plain JSON body). Precognitive visits and plain API posts keep the validating short-circuit.

<a name="the-validating-controller-factory"></a>
### The Validating Controller Factory

`ValidatingControllerFactory` is a drop-in replacement for the core factory: pass it to the application constructor (`BaseApplication::__construct()` accepts `?ControllerFactoryInterface $controllerFactory`):

```php
use Crustum\InertiaCakephp\Controller\ValidatingControllerFactory;

// In src/Application.php
public function __construct(
    string $configDir,
    ?\Cake\Event\EventManagerInterface $eventManager = null,
) {
    parent::__construct(
        $configDir,
        $eventManager,
        new ValidatingControllerFactory($this->getContainer()),
    );
}
```

Argument resolution mirrors the core order — attributes first, then the `ValidatableRequest` contract branch (plain `ValidatableRequest` type-hints bind with zero declaration through the same attribute routine), then container DI, passed params, defaults with coercion — with one inserted branch and nothing else copied by drift.

On `Precognition: true` the routed action is never invoked: the request gains the `precognitive` attribute (rules can branch on it), `startupProcess()` runs, arguments resolve (validating and throwing `422` on failure), and the request ends as an empty `204` success instead of `invokeAction()`/`shutdownProcess()`. Other requests delegate to the parent untouched. Tamper checking (`FormProtectionComponent::validate = false`) is skipped for precognitive requests since the action never runs — there is no state change to protect and stale tokens must not fail background validation. CSRF stays enforced at the middleware layer. `Vary: Precognition` is appended on both paths.

There is no `authorize()` hook on request classes: access stays in the app's RBAC middleware, which runs before the factory on both flows; per-record checks live in the action and are out of scope for the short-circuit (same limitation as the dispatcher swap it mirrors).

<a name="validation-failure-responses"></a>
### Validation Failure Responses

`RequestValidationException` (extends `UnprocessableContentException`, with `{message, errors}` wire shape with dotted field keys) carries `getErrors()`. `InertiaExceptionRenderer` maps it to `{message, errors}` JSON with `422` for Inertia and plain visits alike — the exception is API-shaped by construction, so no page is involved — plus `Precognition: true` when precognitive. The default message is `The given data was invalid.`

<a name="entity-forms"></a>
### Entity Forms

Controllers pass entities; validation state travels inside them. The view layer reads that state through entity-context semantics (like `FormHelper` does for HTML forms) and maps it onto page props — never hand-written by controllers, never flattened from validators. A single error-bearing entity maps to the flat default bag, while several map to named bags keyed by view-var name (the client selects with the form `error-bag` attribute). Every entity also contributes `required`: schema columns flagged by the table default validator (mirroring `FormHelper::isRequired()`, honoring new/existing state), degrading to an empty list when no table resolves. Only `errors` (when non-empty) and `required` keys are added to props.

Action-specific validator sets may demand more than the default set — those extras stay page-author knowledge, exactly like `FormHelper` output does.

<a name="precognition"></a>
## Precognition

Precognition ("pre-guessing") executes a trial request that validates without running the controller action, powering live per-field validation from the same server-side rules — no duplicated client rules.

<a name="precognitive-requests"></a>
### Precognitive Requests

The client sends `Precognition: true` (with optional `Precognition-Validate-Only` field patterns). The factory short-circuits without invoking the action (see [The Validating Controller Factory](#the-validating-controller-factory)). Header constants live on `Crustum\InertiaCakephp\Precognition\Precognition` (`HEADER`, `SUCCESS_HEADER`, `VALIDATE_ONLY_HEADER`). Precognitive visits are excluded from previous-URL storage and recorded as `precognition` entries in DevTools.

<a name="success-and-failure-responses"></a>
### Success and Failure Responses

```php
use Crustum\InertiaCakephp\Precognition\Precognition;

return Precognition::success(); // 204 + Precognition: true + Precognition-Success: true
return Precognition::failed($errors, $message); // 422 {message, errors} + Precognition: true
```

Precognitive flow never renders a page. The failure body is always the API-shaped `{message, errors}` JSON (dotted keys), consumed unadapted by precognition clients and form slots.

<a name="validate-only-subsets"></a>
### Validate-Only Subsets

`Precognition::onlyFromRequest()` reads the `Precognition-Validate-Only` header into field patterns; `filterErrors()` keeps only matching dotted keys, where each `*` matches a single path segment (same single-segment rule as the framework: `*` becomes `[^.]+`). `flattenErrors()` converts nested validator maps into dotted field-keyed message lists (message lists pass through as string lists).

<a name="testing-precognition"></a>
### Testing Precognition

`PrecognitionTestTrait` (use alongside Cake's `IntegrationTestTrait`) flags requests and asserts the short-circuit:

```php
use Crustum\InertiaCakephp\TestSuite\PrecognitionTestTrait;

$this->withPrecognition(['email', 'address.*']);
$this->post('/users');
$this->assertSuccessfulPrecognition(); // 204 + Precognition: true
```

`withPrecognition(array $only = [])` sets the `Precognition: true` header (plus `Precognition-Validate-Only` when patterns are given); `assertSuccessfulPrecognition()` asserts `204` with the `Precognition: true` header.

<a name="csrf-and-form-protection"></a>
## CSRF and Form Protection

Unsafe methods (`POST`, `PUT`, `PATCH`, `DELETE`, `QUERY`) require CSRF as usual. Cake does not method-spoof multipart uploads: submit files via `POST` (the client sends them as `multipart/form-data`, which Cake parses normally).

<a name="sharing-the-csrf-token"></a>
### Sharing the CSRF Token

The middleware shares `csrfToken` from the `csrfToken` request attribute on every page. Clients send it back as `_token` form data or via the `X-XSRF-TOKEN` header (names customizable client-side). The adapter's own testing and XHR clients handle the header automatically.

<a name="form-tokens"></a>
### Form Tokens

Cake's `FormProtectionComponent` tamper protection stays fully enabled. `InertiaFormProtectionComponent` owns both sides of the contract (the bypass allowlist handed to the tamper component on the way in, the token handed to the page on the way out), because static pages have no `FormHelper` to build the locked-field list at render time:

```php
// In the controller
$this->loadComponent('Crustum/InertiaCakephp.InertiaFormProtection', [
    'fields' => ['update' => ['name', 'email']], // per-action locked fields
    'viewVar' => 'formToken', // view var receiving the token data
]);
```

Actions with a request-object parameter derive bypasses from that class — validator field names plus the owning table columns and `BelongsToMany` `_ids` keys — so adding a field to the request or the schema needs no controller change. Actions listed in `fields` use explicit locked tokens exactly as configured, and anything else stays tokenless. `beforeRender` sets the view var to `{fields, unlocked, debug?}` token data (`debug` only when debug is on); the page submits it as `_Token` hidden inputs, which the component validates untouched. `ControllerTrait::formTokenData($url, $fields)` builds the same token data for a target URL and locked fields directly (the session is started to read the session id, so generation and validation observe the same id).

> [!NOTE]
> Precognitive requests skip the tamper check (the action never runs, so there is nothing to protect). CSRF middleware still applies.

<a name="handling-mismatches"></a>
### Handling Mismatches

A CSRF token mismatch throws before the action runs, producing a non-Inertia error that the client shows in a modal. A better experience is redirecting back with a flash message (a valid Inertia response carrying the message as a `toast` prop):

```php
// In the exception handling for the application
return Inertia::back($request, fallback: '/')->with(/* ... */);
Inertia::flash('toast', ['type' => 'error', 'message' => 'The page expired, please try again.']);
```

<a name="file-uploads"></a>
## File Uploads

When request data includes files (even nested), the client converts it to a `multipart/form-data` request automatically; `forceFormData` forces the conversion when no file is present. Uploads arrive as standard multipart bodies, which Cake parses normally — no adapter handling is needed. Multipart limits apply per method: submit file uploads via `POST`.

<a name="client-features-without-server-api"></a>
## Client Features Without Server API

Several client features need no server code, but interact with the behaviors above. **Polling** is a plain partial reload on an interval (`router.reload({only})`): keep payloads small with `only`, as no special headers exist; for server-pushed updates instead, see [Live Props](#live-props). **Prefetching** sends a normal Inertia `GET` marked `Purpose: prefetch`, which the server handles like any Inertia visit (no special response, remembered once props included); prefetches never count as previous URLs.

**Instant visits** swap to the target component before the server responds using `sharedProps` metadata (top-level keys registered via `share()`); disable the metadata key with `'expose_shared_prop_keys' => false`, and shared values are still sent but the client cannot know which props to carry over. **`QUERY` visits** send filter bodies with a safe, idempotent method; the server treats them like `GET` with a body (`302` after `QUERY` becomes `303`, component state preserves by default, the body is remembered and resent on reloads/partials/polls/deferred/scroll requests), but filters are not bookmarkable — prefer `GET` for shareable URLs. Scroll preservation/resetting, progress indicators, view transitions, optimistic updates, and remembered form state are client-side; the server only needs small partial payloads (use `only`/`except`) for them to work well.

<a name="server-side-rendering"></a>
## Server-Side Rendering

SSR pre-renders pages on the server through a Node SSR process, so visitors receive fully rendered HTML (also easier to index). The adapter sends the page object to the SSR server in a `POST` request; the SSR server returns the rendered markup for the HTML document. Node.js 22+ is required on the server for SSR to function.

<a name="ssr-configuration"></a>
### SSR Configuration

```php
'ssr' => [
    'enabled' => (bool)env('INERTIA_SSR_ENABLED', true),
    'url' => env('INERTIA_SSR_URL', 'http://127.0.0.1:13714'),
    'bundle' => env('INERTIA_SSR_BUNDLE', ROOT . DS . 'bootstrap' . DS . 'ssr' . DS . 'ssr.js'),
    'throw_on_error' => (bool)env('INERTIA_SSR_THROW_ON_ERROR', false),
    'ensure_bundle_exists' => (bool)env('INERTIA_SSR_ENSURE_BUNDLE_EXISTS', true),
],
```

Optional extras: `InertiaCakephp.ssr.timeout` (Cake HTTP client timeout so a slow SSR server does not delay responses), `InertiaCakephp.ssr.hot_url` (override for the hot-server base URL), `InertiaCakephp.ssr.runtime` (default `node`; an absolute path works too), and `InertiaCakephp.ssr.ensure_runtime_exists` (verify the runtime binary exists before starting).

<a name="the-http-gateway"></a>
### The HTTP Gateway

`HttpGateway` (`Gateway` contract: `dispatch(array $page): ?Response`) renders pages through the SSR server over HTTP with the Cake HTTP client. In production it posts the page JSON to `{url}/render` (`Content-Type` + `Accept: application/json`, `X-Inertia: true` headers); success returns `Ssr\Response($head, $body)`, where `head` joins the `head` array with newlines, `InertiaHelper::root()` prints the SSR body verbatim (SSR markup already contains the script and the `data-server-rendered="true"` root div, so the client hydrates instead of mounting), and `head()` prints SSR head content. Non-OK responses and connection errors route to failure handling and return `null` (plain HTML fallback), so a broken SSR build does not take the site down. `NullGateway` always returns `null` (SSR disabled without config churn), and `SsrState` is request-scoped via the container: `setPage($page)->dispatch()` renders once and caches, so `root()` + `head()` dispatch a single request per page.

The wire contract with the SSR server (unchanged from the protocol):

```http
REQUEST
POST: http://127.0.0.1:13714/render
Content-Type: application/json

{"component":"Event","props":{"errors":{},"event":{"id":80}},"url":"/events/80","version":"c32b8e..."}

RESPONSE
HTTP/1.1 200 OK
Content-Type: application/json

{"head":["<title>Birthday party</title>"],"body":"<script data-page=\"app\" type=\"application/json\">...</script><div data-server-rendered=\"true\" id=\"app\">...</div>"}
```

The `head` array holds the document `<head>` elements; `body` replaces the page script and root `<div>` (SSR markup already contains both, printed unchanged). `GET /health` returns `{"status": "OK", ...}`; a request to `/shutdown` stops the process. A failed render returns `500` JSON (`error` always, plus `type`, `component`, `url`, `hint`, `browserApi`, `stack`, `sourceLocation` when known).

`BundleDetector::detect()` locates the bundle: the configured `ssr.bundle` first, then `ROOT/bootstrap/ssr/{ssr,app}.{js,mjs}`, then `WWW_ROOT/js/{ssr,app}.js`. When `ensure_bundle_exists` is on and no bundle is found (and no hot server runs), dispatch returns `null` without an HTTP call. `isHealthy()` performs `GET /health` (expects `{"status": "OK", ...}`).

<a name="hot-module-reloading"></a>
### Hot Module Reloading

When a `hot` file exists under the webroot (`App.webroot` or `WWW_ROOT`), the gateway posts to `{hot-url}/__inertia_ssr` instead of the production URL — the Vite dev SSR endpoint with HMR. The base URL comes from `InertiaCakephp.ssr.hot_url` or the `hot` file contents.

<a name="disabling-and-excluding-ssr"></a>
### Disabling and Excluding SSR

```php
Inertia::disableSsr(); // unconditional
Inertia::disableSsr(fn(): bool => $this->request->is('mobile')); // lazily
Inertia::withoutSsr(['/checkout', 'admin/*']); // fnmatch against path and full URL
```

`disable()` accepts a bool or closure; `except()` accepts a string or list of fnmatch patterns. `InertiaMiddleware::$withoutSsr` applies the same exclusions from the middleware layer. Disable SSR in tests with `INERTIA_SSR_ENABLED=false` (for example in `phpunit.xml`).

<a name="configuring-the-ssr-request"></a>
### Configuring the SSR Request

```php
Inertia::configureSsrRequestUsing(function (array $options): array {
    $options['timeout'] = 5;

    return $options;
});
```

The callback receives the Cake HTTP client options (headers, timeout) and returns the adjusted array. Both the timeout and the callback apply to the render request and the `inertia check-ssr` health check.

<a name="ssr-failure-handling"></a>
### SSR Failure Handling

Failed renders dispatch `SsrRenderFailed` (page, error, type, hint, browserApi, stack, sourceLocation) through the Cake event manager as `Inertia.ssrRenderFailed` (`SsrRenderFailedEvent`; read the failure via `getFailure()` or the dispatch return). Listen to log failures or forward them to error tracking:

```php
use Cake\Event\EventManager;
use Crustum\InertiaCakephp\Event\SsrRenderFailedEvent;

EventManager::instance()->on(SsrRenderFailedEvent::NAME, function (SsrRenderFailedEvent $event): void {
    Log::warning('SSR failed', $event->getFailure()->toArray());
});
```

Error types (`SsrErrorType::fromString()`, defaulting to `unknown`): `connection` (cannot reach the SSR server; also reported when the gateway itself fails), `browser-api` (names the global in `browserApi`), `component-resolution`, `render`. With `throw_on_error` enabled, `SsrException::fromEvent()` is thrown (`SSR render failed for component [X]: ...`, plus the source location when known), carrying `component()`, `type()`, `hint()`, and `sourceLocation()`; enable it in `phpunit.xml` to catch SSR issues in tests.

> [!WARNING]
> `throw_on_error` is not recommended for production: SSR failures would return error responses instead of falling back to client-side rendering.

<a name="ssr-console-commands"></a>
### SSR Console Commands

```bash
bin/cake inertia check-ssr   # GET {url}/health: "Inertia SSR server is running." or "not running."
bin/cake inertia start-ssr    # start the SSR server process
bin/cake inertia start-ssr --runtime=bun            # override runtime once
bin/cake inertia start-ssr --no-stop-before-start   # skip the shutdown request
bin/cake inertia stop-ssr     # GET {url}/shutdown ("Inertia SSR server stopped."; fails when not running)
bin/cake inertia stop-ssr --graceful                # succeed with a comment when not running
```

`start-ssr` refuses to run when SSR is disabled, errors when the bundle is missing (warning + default-bundle fallback when a configured path misses), optionally verifies the runtime binary (`ensure_runtime_exists`), sends a shutdown request to the configured URL before starting (skipped with `--no-stop-before-start`; behind a load balancer this may stop a different server), and runs `[runtime, bundle]` via `proc_open` (injectable runner for tests via `setRunner()`).

<a name="error-handling"></a>
## Error Handling

<a name="the-exception-renderer"></a>
### The Exception Renderer

`InertiaExceptionRenderer` (extends Cake's `WebExceptionRenderer`) renders Inertia (XHR) visits as the shared error component with the real status code. Console invocations without an HTTP request fall through to the stock text renderer; every other visit falls through to stock HTML. Non-Inertia responses surface in the client's error modal during development.

`RequestValidationException` always renders `{message, errors}` JSON with `422` for Inertia and plain visits alike (with `Precognition: true` when precognitive) — no page is involved. Other exceptions on Inertia visits first try `handleExceptionsUsing()`; when no handler returns a response, the renderer builds the error page itself — `Error` in debug, `Error404` below 500 and `Error500` at or above 500 in production — via `Inertia::render($component, $props)->toCakeResponse($request)->withStatus($code)`. Production props are just `status`, `message`, and `url`, while debug builds add `template`, `file`, `line`, `shortFile`, `editorUrl`, a 7-line code `excerpt` with `excerptStart`, exception `attributes` (CakeException), the exception class name, and a structured `trace` (file/line/editorUrl/function/class/args with depth-capped serialization), so the debug panel can link into the editor.

<a name="custom-exception-pages"></a>
### Custom Exception Pages

```php
use Crustum\InertiaCakephp\Http\ExceptionResponse;

Inertia::handleExceptionsUsing(
    fn(ExceptionResponse $response) => $response
        ->render('ErrorPage', ['status' => $response->statusCode()])
        ->withSharedData()
        ->rootView('app'),
);
```

The handler receives an `ExceptionResponse` (`exception`, `request`, `response` as public readonly properties) and may return an `ExceptionResponse` or a plain `Response`; returning `null`/anything else falls back to default rendering. Fluent API: `render($component, $props)`, `withSharedData()` (re-runs shares through the middleware — use it for 404s and other errors raised outside the middleware, where the request never reached the routes and the error page would otherwise lose shared data and the root view), `usingMiddleware($middlewareClass)` (specify which Inertia middleware provides shares/version/root view), `rootView($name)`, `statusCode()`.

<a name="component-not-found"></a>
### Component Not Found

With `InertiaCakephp.pages.ensure_pages_exist` enabled (default `true` under `testing`), rendering a component with no file under `pages.paths` throws `ComponentNotFoundException` (`Inertia page component [X] not found`). Combine with `transformComponentUsing()` when file names differ systematically from component names.

<a name="deferred-callbacks"></a>
### Deferred Callbacks

CakePHP has no request-lifecycle hook that survives a client-side redirect, so callbacks registered during an Inertia action are stored in the `DeferredCallbacks` collector and run when the response tells the client to perform the redirect itself:

```php
use Crustum\InertiaCakephp\Support\DeferredCallbacks;

DeferredCallbacks::defer(function (): void {
    // runs after the response is sent
});
DeferredCallbacks::run(); // run pending (run(true) for marked-only)
DeferredCallbacks::flush(); // drop pending without running
```

`EnsureDeferredCallbacksRun` marks every pending callback to run even on a client redirect (`409` with `X-Inertia-Redirect`, or `409` with `X-Inertia-Location` but no version header — both successful navigations where the client completes the redirect, so post-response work must still run).

<a name="asset-versioning"></a>
## Asset Versioning

`InertiaMiddleware::version()` resolves the current version without any required configuration: `App.assetUrl` set means the `xxh128` hash of the URL (covering Vite query-hash / Mix versioning setups where the full-page visit busts the cache), otherwise `build/manifest.json` under the webroot means the `xxh128` file hash, otherwise `mix-manifest.json` under the webroot means the `xxh128` file hash, and otherwise `null` (versioning disabled).

Override programmatically (a closure resolves lazily per request):

```php
Inertia::version('abc123');
Inertia::version(fn(): ?string => hash_file('xxh128', WWW_ROOT . 'build' . DS . 'manifest.json'));
```

On `GET` version mismatch the middleware returns the current-URI `location()` plus `X-Inertia-Version`; background (poll/reload) mismatches do not force navigation client-side (hook the client `location` event to show a "new version available" notice). Return `null` to disable automatic conflicts and expose a shared version prop for manual notice flows instead.

<a name="authentication-props"></a>
## Authentication Props

`resolveAuthUser()` is duck-typed on the `identity` request attribute — anything setting it works (authentication plugin, CakeDC Users, custom identities, tests), with no new dependency. With no identity (or missing `getIdentifier()`/`getOriginalData()`), the shared value is `{user: null}`; entity `getOriginalData()` shares `{user: {id, ...whitelisted fields}}`, and non-array data shares `{user: {id}}`.

Field policy via configuration (hidden always wins):

```php
'authFields' => ['id', 'name', 'email', 'avatar'],
'authHidden' => ['password', 'passwd', 'token', 'api_token', 'remember_token', 'secret', 'two_factor_secret', 'two_factor_recovery_codes', 'email_token'],
```

Authorization itself stays server-side: pass check results (`can.edit`, per-row `can` flags) as ordinary props, and enforce policies in controllers/middleware where the framework helpers exist.

<a name="broadcasting-payloads"></a>
## Broadcasting Payloads

`PageFactory::broadcastProps()` resolves props for broadcast payloads — live-prop refresh values carried on events under `__inertia.props`:

```php
$payload = Inertia::broadcastProps(['order' => $order], $this->request);
// ['__inertia' => ['props' => [...resolved...]]]
```

Without a request it falls back to the router request or a fresh `ServerRequest`. Values resolve like page props (resources, `Arrayable` objects, and closures all work), keyed by prop path with dot notation for nested props. Props that do not listen for the event ignore its values; events only ever reach subscribers of their channel, and channel authorization runs at subscribe time — only broadcast values every subscriber may see, and leave anything user-dependent to a reload. Requires `crustum/broadcasting`.
<a name="testing"></a>
## Testing

You may use the `Crustum\InertiaCakephp\TestSuite\InertiaAssertionsTrait` to prevent guessing at Inertia JSON and instead assert against it. After adding the trait to your test case (alongside Cake's `IntegrationTestTrait`), you may assert that pages render the expected component and props, follow up with partial reloads, and inspect flash data — on rendered pages and on redirect responses alike.

```php
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crustum\InertiaCakephp\TestSuite\AssertableInertia;
use Crustum\InertiaCakephp\TestSuite\InertiaAssertionsTrait;

final class PagesTest extends TestCase
{
    use IntegrationTestTrait;
    use InertiaAssertionsTrait;

    public function testPageRenders(): void
    {
        $this->configRequest(['headers' => ['X-Inertia' => 'true']]);
        $this->get('/users');

        $this->assertInertia(function (AssertableInertia $page): void {
            $page->component('Users/Index')
                ->has('users', 2, function (AssertableInertia $user): void {
                    $user->where('name', 'Ada');
                })
                ->missing('auditLog')
                ->loadDeferredProps('default', function (AssertableInertia $reloaded): void {
                    $reloaded->has('stats');
                })
                ->hasFlash('toast', 'Welcome back');
        });

        $this->assertSame('Ada', $this->inertiaProps('users.0.name'));
        $this->assertInertiaFlashMissing('error');
    }
}
```

When you use the trait, `assertInertia()` builds an `AssertableInertia` from the last response body and wires HTTP reloads through the test case (`configRequest()` headers plus `get()`), so `reloadOnly()`, `reloadExcept()`, and `loadDeferredProps()` re-dispatch real follow-up requests. Big-integer markers decode back to integers, so assertions use the values passed to the response. Use `Inertia::setInstance()` / `flushShared()` to isolate factory state between tests.

<a name="asserting-pages"></a>
### Asserting Pages

You can assert the component, URL, and asset version, and scope into props with `has()` / `where()` / `missing()` using dot notation:

```php
$this->assertInertia(function (AssertableInertia $page): void {
    $page->component('Users/Index');
    $page->url('/users');
    $page->version('abc123');
    $page->where('users.0.name', 'Ada');
    $page->missing('auditLog');
    $page->has('users', 2, function (AssertableInertia $user): void {
        $user->where('name', 'Ada');
    });
});
```

The `component()` assertion also checks that the component file exists when `InertiaCakephp.testing.ensure_pages_exist` is true (the default in tests, even when the app disables it). Pass `false` as the second argument to skip the file check for one assertion, or `true` to force it.

Assertion methods automatically fail when you have not interacted with at least one prop in a scope. While this is generally useful, you may use the `etc()` method to opt out for unreliable data:

```php
$this->assertInertia(function (AssertableInertia $page): void {
    $page->has('message', function (AssertableInertia $message): void {
        $message->has('subject');
        $message->has('comments');
        $message->etc();
    });
});
```

<a name="testing-partial-reloads"></a>
### Testing Partial Reloads

You may use the `reloadOnly` and `reloadExcept` methods to test how your application responds to [partial reloads](#partial-reloads). These methods perform a follow-up request and allow you to make assertions against the response:

```php
$this->assertInertia(function (AssertableInertia $page): void {
    $page->where('foo', 'bar');
    $page->missing('optional1');

    $page->reloadOnly('optional1', function (AssertableInertia $reloaded): void {
        $reloaded->missing('foo');
        $reloaded->where('optional1', 'baz');
    });
});
```

Instead of passing a single prop as a string, you may also pass an array of props to `reloadOnly` or `reloadExcept`. `reload()` re-requests the page without partial headers.

<a name="testing-deferred-props"></a>
### Testing Deferred Props

You may use the `loadDeferredProps` method to test how your application responds to [deferred props](#deferred-props). This method performs a follow-up request to load the deferred props and allows you to make assertions against the response:

```php
$this->assertInertia(function (AssertableInertia $page): void {
    $page->missing('permissions');

    $page->loadDeferredProps('sidebar', function (AssertableInertia $reloaded): void {
        $reloaded->where('permissions.0', 'edit users');
    });
});
```

You may load a single group by name, an array of groups, or omit the argument to load every group.

<a name="testing-flash-data"></a>
### Testing Flash Data

You may use the `hasFlash` and `missingFlash` methods to test [flash data](#flash-data) in your Inertia responses. Nested values are supported using dot notation:

```php
$this->assertInertia(function (AssertableInertia $page): void {
    $page->hasFlash('message', 'User created!');
    $page->hasFlash('notification.type', 'success');
    $page->missingFlash('error');
});
```

For redirect responses, you may use `assertInertiaFlash` and `assertInertiaFlashMissing` directly on the test response to assert against the session's flash data:

```php
$this->post('/users', ['name' => 'Ada']);

$this->assertRedirect('/users');
$this->assertInertiaFlash('message');
$this->assertInertiaFlash('message', 'User created!');
$this->assertInertiaFlash('notification.type', 'success');
$this->assertInertiaFlashMissing('error');
```

Flash assertions read the `inertia.flash_data` session key. Note that CakePHP resets `$_SESSION` for every test request, so flash observed on a redirect is asserted from the redirect response itself; page consumption is covered by rendering with seeded session flash.

Plain validation errors assert through the session as usual. Write session errors as flat `[field => [messages]]` lists; nested validator maps (`[field => [rule => message]]`) belong to named bags. `Precognition::flattenErrors()` converts one to the other:

```php
$this->post('/users', ['name' => '']);
$this->assertRedirect('/users/create');
$this->assertSession(['name' => ['This field is required']], 'errors');
```

<a name="disabling-ssr-during-tests"></a>
### Disabling SSR During Tests

Your application may have SSR enabled for development and production, but you might not need it during testing. You may set `INERTIA_SSR_ENABLED` to `false` in your `phpunit.xml`:

```xml
<env name="INERTIA_SSR_ENABLED" value="false" />
```

Alternatively, you may use the `Inertia::disableSsr()` method in your test bootstrap or base test case:

```php
// In tests/bootstrap.php or a base TestCase::setUp()
use Crustum\InertiaCakephp\Inertia;

Inertia::disableSsr();
```

A boolean or closure may be passed to disable SSR conditionally.

<a name="available-assertions"></a>
### Available Assertions

The `AssertableInertia` value object provides the following assertion methods:

| Method | Description |
|--------|-------------|
| `component(?string $value, ?bool $shouldExist)` | Assert the page component, with an opt-out/opt-in file existence check |
| `url(string $value)` | Assert the page URL matches the expected value |
| `version(string $value)` | Assert the asset version matches the expected value |
| `has(string\|int $key, int\|Closure\|null $length, ?Closure $callback)` | Assert a prop exists, optionally with a count or scope |
| `hasAll(array\|string $keys)` | Assert all of the given props exist |
| `missing(string $key)` | Assert a prop does not exist |
| `missingAll(array\|string $keys)` | Assert none of the given props exist |
| `where(string $key, mixed $expected)` | Assert a prop matches the expected value (or closure) |
| `count(string\|int $key, ?int $length)` | Assert a prop (or the root level) has the expected size |
| `first(Closure $callback)` | Scope into the first child element |
| `each(Closure $callback)` | Scope into each child element |
| `etc()` | Opt out of the interaction check for the current scope |
| `reload(?Closure $callback, $only, $except)` | Reload the page and assert the response |
| `reloadOnly(array\|string $only, ?Closure $callback)` | Reload as a partial request with only the specified props |
| `reloadExcept(array\|string $except, ?Closure $callback)` | Reload as a partial request excluding the specified props |
| `loadDeferredProps(Closure\|array\|string $groups, ?Closure $callback)` | Load deferred props and assert the response |
| `hasFlash(string $key, mixed $expected)` | Assert flash data exists, optionally with a value |
| `missingFlash(string $key)` | Assert flash data does not exist |

Helper methods for retrieving captured responses:

| Method | Description |
|--------|-------------|
| `assertInertia(?Closure $callback)` | Assert the last response is an Inertia page, optionally scoped |
| `inertiaPage()` | Get the last Inertia page as an array |
| `inertiaProps(?string $key)` | Get the page props, or one prop by dot notation |
| `assertInertiaFlash(string $key, mixed $expected)` | Assert session flash data exists, optionally with a value |
| `assertInertiaFlashMissing(string $key)` | Assert session flash data does not exist |

The flash assertion methods accept an optional failure message. For Precognition requests, use `PrecognitionTestTrait::withPrecognition()` plus `assertSuccessfulPrecognition()` (see [Testing Precognition](#testing-precognition)).

<a name="devtools-and-debug-panel"></a>
## DevTools and Debug Panel

DevTools is a local-development tool: the adapter records the server side of every visit as the response is prepared, while the browser extension captures the client side; the two are paired into one timeline entry. Entries are stored locally over the same origin — nothing is sent to a remote service.

<a name="devtool-configuration"></a>
### DevTool Configuration

```php
'devtools' => [
    'enabled' => env('INERTIA_DEVTOOLS_ENABLED'),
    'except' => ['speculum*', 'monitor*', '_inertia/devtools*', 'debug-bar*', 'debug-kit*'],
    'storage' => [
        'path' => null, // defaults to sys temp dir + /inertia-devtools
        'ttl' => (int)env('INERTIA_DEVTOOLS_TTL_HOURS', 24),
        'prune_interval' => (int)env('INERTIA_DEVTOOLS_PRUNE_INTERVAL_SECONDS', 300),
        'limit' => (int)env('INERTIA_DEVTOOLS_LIMIT', 100),
    ],
    'gate' => env('INERTIA_DEVTOOLS_GATE'),
    'redact' => [
        'keys' => ['password', 'password_confirmation', /* ... */ 'api_key'],
        'headers' => ['cookie', 'set-cookie', 'authorization', 'proxy-authorization', 'x-xsrf-token', 'x-csrf-token'],
    ],
],
```

`DevTool::enabled()` returns the configured value, defaulting to the `debug` flag when unset. `enabledForRequest()` additionally skips `except` fnmatch paths (DevTools endpoints and common tooling routes). The endpoints authorize each request through `AuthorizeMiddleware`: `debug` always passes; otherwise a `gate` callable receives `(identity, request)` and must return truthy, refusing with `403` JSON when no gate is configured outside debug.

<a name="devtool-protocol"></a>
### DevTool Protocol

The adapter implements the DevTools protocol (any server adapter may implement it; this one follows the reference behavior). For discovery, every response carries `X-Inertia-Devtools-Id` (a ULID) plus `X-Inertia-Devtools-Parent-Out` (the batch root, or the entry's own id when the request starts a batch) and `X-Inertia-Devtools-Base-Path` when the app is served from a subpath; the initial HTML response also embeds a `<script data-inertia-devtools-id type="application/json">"<id>"</script>` element. For correlation, the extension sends `X-Inertia-Devtools-Tab` (per-tab UUID, so entries are stored separately per tab and one tab never evicts another), `X-Inertia-Devtools-Visit`, `X-Inertia-Devtools-Parent` (batch id, kept flat on the root), `X-Inertia-Devtools-Deferred` (`1` on deferred follow-ups), and `X-Inertia-Devtools-Poll` (`1` on poll ticks).

The read API serves `GET /_inertia/devtools/entries/{id}` (one entry as JSON, `404` for unknown ids, which must be valid ULIDs) and `GET /_inertia/devtools/entries` (entry summaries newest first, filterable by `component`, `type` (comma list of request types), `exclude`, `offset`, and `limit`). Entries carry `__meta` (id, tab, batch, ISO + epoch timestamps, method, URL, component, request type, status, redirect, timing, visit), `http` (request/response headers and bodies with sensitive values redacted, uploads summarized never serialized), `props` (per-path metadata: shared, inertia type, defer group, reset, once, live, merge direction, deep merge, rescued, render/share sources), `propValues` (resolved values, sensitive replaced with `[REDACTED]`), `route` (URI, name, action, sources), `renderSource`, and `componentPath`. Request types (`RequestType` enum: `navigate`, `partial`, `deferred`, `poll`, `prefetch`, `initial`, `http`, `precognition`) derive in header order — precognition first, then initial vs plain-http, then deferred/poll/partial/prefetch, else navigate.

A fully populated entry for a standard navigation:

```json
{
    "__meta": {
        "id": "01ARZ3NDEKTSV4RRFFQ69G5FAV",
        "tabUuid": "123e4567-e89b-42d3-a456-426614174000",
        "batchId": null,
        "timestamp": "2026-07-09T10:00:00.123Z",
        "utime": 1783591200.123,
        "method": "GET",
        "url": "http://localhost/users",
        "component": "Users/Index",
        "requestType": "navigate",
        "status": 200,
        "redirectLocation": null,
        "serverTimingMs": 12.5,
        "visitId": "visit-1"
    },
    "props": {
        "name": {"shared": false},
        "errors": {"inertiaType": "always", "shared": true}
    },
    "propValues": {"name": "Alice", "errors": {}},
    "route": {
        "name": "users.index",
        "uri": "/users",
        "action": "App\\Controller\\UsersController::index"
    }
}
```

<a name="devtool-routes-and-storage"></a>
### DevTool Routes and Storage

When enabled, the plugin serves `GET /_inertia/devtools/entries` (index) and `GET /_inertia/devtools/entries/{id}` (single ULID entry) via `DevToolEntriesController`. Each request runs through `PreventPreviousUrlTrackingMiddleware` (marks the request XHR so it is never stored as previous URL), `PreserveFlashDataMiddleware` (reflashes flash around the entry request), and `AuthorizeMiddleware` (gate). Entries persist in `EntriesRepository` (file storage with TTL auto-prune, prune interval, per-tab limit) and record component, route, shared keys, resolved props with per-prop classification (`PropType`: always, defer, optional, merge, scroll, once), timing, and source locations via `RequestRecorder`.

<a name="debugkit-panel"></a>
### DebugKit Panel

The plugin ships a read-only DebugKit panel for the current Inertia visit: the component, URL and asset version (with request/response version match), route and render source, per-prop metadata (shared, deferred, merge, once, live) with redacted values, timing, and redirect info. Enable with:

```php
Configure::write('DebugBar.panels', [
    'Crustum/InertiaCakephp.Inertia' => true,
] + Configure::read('DebugBar.panels', []));
```

The toolbar shows the component and prop count; the panel itself lists the page facts and prop rows for the current request.

<a name="console-commands"></a>
## Console Commands

| Command | Purpose |
|---------|---------|
| `bin/cake inertia check-ssr` | Check SSR server health (`GET {url}/health`) |
| `bin/cake inertia start-ssr [--runtime=R] [--no-stop-before-start]` | Start the SSR server (default runtime `node`; sends a shutdown request first unless skipped) |
| `bin/cake inertia stop-ssr [--graceful]` | Stop the SSR server (`GET {url}/shutdown`; `--graceful` succeeds when not running) |

<a name="configuration-reference"></a>
## Configuration Reference

| Key | Default | Purpose |
|-----|---------|---------|
| `InertiaCakephp.ssr.enabled` | `env(INERTIA_SSR_ENABLED, true)` | Master SSR switch |
| `InertiaCakephp.ssr.url` | `env(INERTIA_SSR_URL, http://127.0.0.1:13714)` | SSR server base URL |
| `InertiaCakephp.ssr.bundle` | `env(INERTIA_SSR_BUNDLE, ROOT/bootstrap/ssr/ssr.js)` | SSR bundle path for existence checks (plus built-in fallback candidates) |
| `InertiaCakephp.ssr.throw_on_error` | `env(INERTIA_SSR_THROW_ON_ERROR, false)` | Throw `SsrException` instead of falling back |
| `InertiaCakephp.ssr.ensure_bundle_exists` | `env(INERTIA_SSR_ENSURE_BUNDLE_EXISTS, true)` | Skip SSR HTTP when no bundle and no hot server |
| `InertiaCakephp.ssr.timeout` | `null` | Cake HTTP client timeout for SSR requests |
| `InertiaCakephp.ssr.hot_url` | `''` | Override hot-server base URL |
| `InertiaCakephp.ssr.runtime` | `node` (`env` overridable via `INERTIA_SSR_RUNTIME`-style config) | Runtime binary for `start-ssr` |
| `InertiaCakephp.ssr.ensure_runtime_exists` | `false` | Verify the runtime binary before starting |
| `InertiaCakephp.pages.ensure_pages_exist` | `false` | Throw `ComponentNotFoundException` for missing pages |
| `InertiaCakephp.pages.paths` | `[]` | Directories searched for page components |
| `InertiaCakephp.pages.extensions` | `js, jsx, svelte, ts, tsx, vue` | Component file extensions |
| `InertiaCakephp.testing.ensure_pages_exist` | `true` | Enforce page existence in tests |
| `InertiaCakephp.expose_shared_prop_keys` | `true` | Include `sharedProps` metadata in pages (needed for instant visits) |
| `InertiaCakephp.store_previous_url` | `false` | Store Inertia `GET` URLs as previous location |
| `InertiaCakephp.history.encrypt` | `env(INERTIA_ENCRYPT_HISTORY, false)` | Encrypt browser history by default |
| `InertiaCakephp.preserve_big_integers` | `env(INERTIA_PRESERVE_BIG_INTEGERS, false)` | Exact big-integer decoding by default |
| `InertiaCakephp.authFields` | `id, name, email, avatar` | Whitelisted `auth.user` fields |
| `InertiaCakephp.authHidden` | password/token/secret list | Always-excluded `auth.user` fields |
| `InertiaCakephp.devtools.enabled` | `env` or `debug` | DevTools recording switch |
| `InertiaCakephp.devtools.except` | speculum/monitor/devtools/debug-bar-kit patterns | Paths excluded from recording |
| `InertiaCakephp.devtools.storage.path` | sys temp dir + `/inertia-devtools` | Entry storage path |
| `InertiaCakephp.devtools.storage.ttl` | `env(INERTIA_DEVTOOLS_TTL_HOURS, 24)` | Entry retention, hours |
| `InertiaCakephp.devtools.storage.prune_interval` | `env(INERTIA_DEVTOOLS_PRUNE_INTERVAL_SECONDS, 300)` | Prune interval, seconds |
| `InertiaCakephp.devtools.storage.limit` | `env(INERTIA_DEVTOOLS_LIMIT, 100)` | Entries kept per tab |
| `InertiaCakephp.devtools.gate` | `env(INERTIA_DEVTOOLS_GATE)` | Callable `(identity, request)` authorizing non-debug access |
| `InertiaCakephp.devtools.redact.keys` | password/token/secret list | Sensitive prop keys redacted to `[REDACTED]` |
| `InertiaCakephp.devtools.redact.headers` | cookie/authorization/xsrf list | Sensitive headers redacted |
| `InertiaCakephp.debugbar.max_depth` | `10` (falls back to `DebugBar.collection.*`) | Panel prop-tree depth |
| `InertiaCakephp.debugbar.max_items_per_array` | `100` | Panel items per nested array |
| `InertiaCakephp.debugbar.max_items` | `500` | Panel prop rows per request |

<a name="appendix-headers-and-session-keys"></a>
## Appendix: Headers and Session Keys

Protocol headers (`Crustum\InertiaCakephp\Support\Header`): `X-Inertia`, `X-Inertia-Error-Bag`, `X-Inertia-Location`, `X-Inertia-Redirect`, `X-Inertia-Version`, `X-Inertia-Partial-Component`, `X-Inertia-Partial-Data`, `X-Inertia-Partial-Except`, `X-Inertia-Reset`, `X-Inertia-Infinite-Scroll-Merge-Intent`, `X-Inertia-Except-Once-Props`. Precognition headers (`Precognition::HEADER` and friends): `Precognition`, `Precognition-Success`, `Precognition-Validate-Only`. DevTools headers (`DevToolHeader`): `X-Inertia-Devtools-Id`, `X-Inertia-Devtools-Base-Path`, `X-Inertia-Devtools-Parent-Out`, `X-Inertia-Devtools-Parent`, `X-Inertia-Devtools-Tab`, `X-Inertia-Devtools-Visit`, `X-Inertia-Devtools-Deferred`, `X-Inertia-Devtools-Poll`.

Session keys in active use: `inertia.flash_data`, `inertia.previous_url`, `inertia.previous_route`, `errors`, `Flash` (CakePHP flash stacks, consumed on Inertia page builds). `Support\SessionKey` additionally defines reserved `inertia.clear_history` and `inertia.preserve_fragment` constants.
