# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0]

Initial release of `crustum/inertia-cakephp` (`Crustum\InertiaCakephp`).

CakePHP 5 implementation of the Inertia.js server-side adapter: page building, shared props, validation with Precognition, SSR, and DevTools.

### Added

- Page building: `Inertia` locator + `PageFactory` (`render`, `share`, `getShared`, `flushShared`, `version`, `resolveUrlUsing`, `transformComponentUsing`, `back`, `location`, `flash`, `clearHistory`, `preserveFragment`, `encryptHistory`) and `Page` value object (`with`, `withViewData`, `rootView`, `preserveBigIntegers`)
- Protocol middleware: `X-Inertia` detection with request detectors, shared `errors`/`auth`/`csrfToken` props, asset version resolution, version-mismatch `409`, empty-response `back()`, `302` to `303` conversion, fragment `409`, previous-URL storage, `Vary: X-Inertia`
- Glue-free rendering: `InertiaViewTrait`/`InertiaView` (convention `{Controller}/{Action}`, props from view vars), `InertiaJsonView`, `InertiaHelper::root()/head()`, `ControllerTrait::inertia()` sugar
- Props: lazy closures, `optional`, `always`, `defer` (groups + `rescue`), `merge`/`deepMerge` (`append`, `prepend`, `matchOn`), `scroll` (`ScrollMetadata::fromPaginated()`), `once` (`as`, `fresh`, `until`), `live` on `crustum/broadcasting` channels, big-integer preservation, nested dot paths, `ProvidesInertiaProperties`/`ProvidesInertiaProperty` contracts
- Flash: request-scoped `page.flash` with redirect reflash, plus CakePHP `FlashComponent` message mapping (`toasts`/`toast`)
- History: `back()` resolution order, `location()` external redirects, `preserveFragment`, `clearHistory`, opt-in history encryption + `EncryptHistoryMiddleware`
- Validation: `ValidatableRequest`/`RequestData`/`ValidatedBy` rule sources, `#[ValidateRequest]` attribute, `ValidatingControllerFactory` with precognitive short-circuit, `RequestValidationException` `{message, errors}` 422 shape, entity-form error mapping (`errors`/`required` props)
- Precognition: `Precognition::success()/failed()` responses, Validate-Only filtering, `PrecognitionTestTrait`
- Form protection: `InertiaFormProtectionComponent` (request-object bypasses, per-action locked fields, `formToken` view var) + `ControllerTrait::formTokenData()`
- SSR: `HttpGateway`/`NullGateway`, request-scoped `SsrState`, bundle detection, hot-mode endpoint, `disableSsr`/`withoutSsr`, SSR request configuration, `SsrRenderFailed` event, `throw_on_error`, `inertia check-ssr|start-ssr|stop-ssr` commands
- Errors: `InertiaExceptionRenderer` (Inertia error pages with real status codes and debug payload), `handleExceptionsUsing()` + `ExceptionResponse` fluent builder, `ComponentNotFoundException`, `DeferredCallbacks` + `EnsureDeferredCallbacksRun`/`EnsureGetOnRedirect`
- DevTools: request recording, DevTools protocol headers, `/_inertia/devtools/entries` read API, file storage with pruning, redaction, `InertiaPanel` DebugKit inspector
- Config `config/inertia_cakephp.php` with standalone manifest provider, container wiring in the plugin class
