<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Error;

use Cake\Core\Configure;
use Cake\Core\Exception\CakeException;
use Cake\Error\Debugger;
use Cake\Error\Renderer\ConsoleExceptionRenderer;
use Cake\Error\Renderer\WebExceptionRenderer;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Validation\RequestValidationException;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Inertia exception renderer.
 *
 * Renders Inertia (XHR) visits as the shared `Error` page with the real
 * status code. Console invocations without an HTTP request fall through to
 * the stock text renderer. Every other visit falls through to stock HTML.
 */
class InertiaExceptionRenderer extends WebExceptionRenderer
{
    /**
     * Excerpt radius in lines around the target line.
     *
     * @var int
     */
    protected const EXCERPT_RADIUS = 7;

    /**
     * Maximum serialization depth for structured arguments.
     *
     * @var int
     */
    protected const MAX_DEPTH = 4;

    /**
     * Maximum children per array or object node.
     *
     * @var int
     */
    protected const MAX_CHILDREN = 50;

    /**
     * Renders the response for the exception.
     *
     * @return \Psr\Http\Message\ResponseInterface The response to be sent.
     */
    public function render(): ResponseInterface
    {
        $request = $this->controller->getRequest();

        if ($this->error instanceof RequestValidationException) {
            return $this->renderValidationFailure($request, $this->error);
        }

        if ($request->getHeaderLine(Header::INERTIA) !== '') {
            $code = $this->getHttpCode($this->error);
            $handled = Inertia::getInstance()->handleException($this->error, $request, $code);
            if ($handled instanceof ResponseInterface) {
                return $handled;
            }

            $props = $this->buildProps($request, $code);
            $component = Configure::read('debug') ? 'Error' : ($code < 500 ? 'Error404' : 'Error500');
            $page = Inertia::getInstance()->render($component, $props);

            return Inertia::getInstance()->toCakeResponse($page, $request)->withStatus($code);
        }

        if (PHP_SAPI === 'cli' && !Router::getRequest() instanceof ServerRequest) {
            $rendered = (new ConsoleExceptionRenderer($this->error, $this->request, []))->render();
            if (is_string($rendered)) {
                return (new Response())->withStringBody($rendered)->withType('text/plain');
            }
        }

        return parent::render();
    }

    /**
     * Render a shared request validation failure as JSON.
     *
     * The exception is API-shaped by construction, so it always renders the
     * {message, errors}` wire format for Inertia visits and plain visits alike,
     * with no page involved.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Crustum\InertiaCakephp\Validation\RequestValidationException $error Validation failure
     * @return \Psr\Http\Message\ResponseInterface JSON failure response
     */
    protected function renderValidationFailure(ServerRequest $request, RequestValidationException $error): ResponseInterface
    {
        $body = (string)json_encode([
            'message' => $error->getMessage(),
            'errors' => $error->getErrors(),
        ]);

        $response = (new Response())
            ->withStatus(422)
            ->withType('application/json')
            ->withStringBody($body);

        if (strtolower($request->getHeaderLine(Header::PRECOGNITION)) === 'true') {
            $response = $response->withHeader(Header::PRECOGNITION, 'true');
        }

        return $response;
    }

    /**
     * Build the error page props.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param int $code HTTP status code
     * @return array<string, mixed>
     */
    protected function buildProps(ServerRequest $request, int $code): array
    {
        $method = $this->_method($this->error);
        $message = $this->_message($this->error, $code);
        $props = [
            'status' => $code,
            'message' => $message,
            'url' => $request->getRequestTarget(),
        ];

        if (!Configure::read('debug')) {
            return $props;
        }

        $template = $this->_template($this->error, $method, $code);
        $props['template'] = $template;
        $props['file'] = $this->error->getFile() !== '' ? $this->error->getFile() : null;
        $props['line'] = $this->error->getLine() !== 0 ? $this->error->getLine() : null;
        $props['shortFile'] = $this->error->getFile() !== '' ? Debugger::trimPath($this->error->getFile()) : null;
        $props['editorUrl'] = $this->editorUrl($this->error->getFile(), $this->error->getLine());
        $excerpt = $this->readExcerpt(
            $this->error->getFile(),
            $this->error->getLine(),
        );
        if ($excerpt !== null) {
            $props['excerpt'] = $excerpt;
            $props['excerptStart'] = max(1, $this->error->getLine() - self::EXCERPT_RADIUS);
        }

        if ($this->error instanceof CakeException) {
            $props['attributes'] = $this->serializeAttributes($this->error->getAttributes());
        }

        $props['exception'] = $this->error::class;

        $props['trace'] = $this->buildTrace();

        return $props;
    }

    /**
     * Build the structured trace.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildTrace(): array
    {
        $frames = (array)Debugger::formatTrace($this->error->getTrace(), [
            'format' => 'array',
            'args' => true,
        ]);

        $trace = [];
        foreach ($frames as $frame) {
            if (!is_array($frame)) {
                continue;
            }

            if (($frame['file'] ?? null) === '[main]') {
                continue;
            }

            $frameExcerpt = $this->frameExcerpt($frame);
            $frameStart = null;
            if ($frameExcerpt !== null && isset($frame['line']) && is_int($frame['line'])) {
                $frameStart = max(1, $frame['line'] - self::EXCERPT_RADIUS);
            }

            $trace[] = [
                'file' => $frame['file'] ?? null,
                'line' => $frame['line'] ?? null,
                'shortFile' => isset($frame['file']) && is_string($frame['file']) ? Debugger::trimPath($frame['file']) : null,
                'editorUrl' => $this->frameEditorUrl($frame),
                'function' => $frame['function'] ?? null,
                'class' => $frame['class'] ?? null,
                'type' => $frame['type'] ?? null,
                'args' => $this->serializeArgs($frame['args'] ?? []),
                'excerpt' => $frameExcerpt,
                'excerptStart' => $frameStart,
            ];
        }

        return $trace;
    }

    /**
     * Build the editor URL for a trace frame.
     *
     * @param array<string, mixed> $frame Trace frame
     * @return string|null
     */
    protected function frameEditorUrl(array $frame): ?string
    {
        if (!isset($frame['file']) || !is_string($frame['file']) || $frame['file'] === '') {
            return null;
        }

        if (!isset($frame['line']) || !is_int($frame['line']) || $frame['line'] <= 0) {
            return null;
        }

        return $this->editorUrl($frame['file'], $frame['line']);
    }

    /**
     * Build the editor URL for a file and line.
     *
     * @param string $file File path
     * @param int $line Line number
     * @return string|null
     */
    protected function editorUrl(string $file, int $line): ?string
    {
        if ($file === '' || $line <= 0) {
            return null;
        }

        try {
            return Debugger::editorUrl($file, $line);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Serialize frame arguments.
     *
     * @param mixed $args Raw arguments
     * @return array<int, array<string, mixed>>
     */
    protected function serializeArgs(mixed $args): array
    {
        if (!is_array($args)) {
            return [$this->serializeNode($args, 0)];
        }

        $serialized = [];
        foreach (array_values($args) as $arg) {
            $serialized[] = $this->serializeNode($arg, 0);
        }

        return $serialized;
    }

    /**
     * Serialize a value into a structured node.
     *
     * @param mixed $value Value
     * @param int $depth Current depth
     * @return array<string, mixed>
     */
    protected function serializeNode(mixed $value, int $depth): array
    {
        if ($value === null) {
            return ['type' => 'null', 'value' => null];
        }

        if (is_bool($value)) {
            return ['type' => 'bool', 'value' => $value];
        }

        if (is_int($value)) {
            return ['type' => 'int', 'value' => $value];
        }

        if (is_float($value)) {
            return ['type' => 'float', 'value' => $value];
        }

        if (is_string($value)) {
            return ['type' => 'string', 'value' => $value];
        }

        if (is_resource($value)) {
            return ['type' => 'resource', 'value' => print_r($value, true)];
        }

        if ($depth >= self::MAX_DEPTH) {
            return ['type' => 'depth', 'value' => '[maximum depth reached]'];
        }

        if (is_array($value)) {
            $children = [];
            foreach ($value as $key => $item) {
                if (count($children) >= self::MAX_CHILDREN) {
                    break;
                }

                $children[] = [
                    'key' => $key,
                    'visibility' => null,
                    'node' => $this->serializeNode($item, $depth + 1),
                ];
            }

            return ['type' => 'array', 'count' => count($value), 'children' => $children];
        }

        if (is_object($value)) {
            $children = [];
            foreach ((array)$value as $key => $item) {
                if (count($children) >= self::MAX_CHILDREN) {
                    break;
                }

                [$visibility, $name] = $this->splitPropertyKey((string)$key);
                $children[] = [
                    'key' => $name,
                    'visibility' => $visibility,
                    'node' => $this->serializeNode($item, $depth + 1),
                ];
            }

            return [
                'type' => 'object',
                'class' => $value::class,
                'id' => spl_object_id($value),
                'children' => $children,
            ];
        }

        return ['type' => 'string', 'value' => $this->exportValue($value)];
    }

    /**
     * Split a cast object property key into visibility and name.
     *
     * @param string $key Raw key from an array cast of an object
     * @return array{0: string|null, 1: string|int}
     */
    protected function splitPropertyKey(string $key): array
    {
        if (str_starts_with($key, "\0")) {
            $parts = explode("\0", $key);
            if (count($parts) >= 3) {
                $visibility = $parts[1] === '*' ? 'protected' : 'private';
                $name = end($parts);

                return [$visibility, $name];
            }
        }

        return [null, $key];
    }

    /**
     * Serialize exception attributes.
     *
     * @param array<string, mixed> $attributes Raw attributes
     * @return array<string, mixed>
     */
    protected function serializeAttributes(array $attributes): array
    {
        $serialized = [];
        foreach ($attributes as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $serialized[$key] = $value;
            } elseif (is_array($value)) {
                $serialized[$key] = $this->serializeAttributes($value);
            } else {
                $serialized[$key] = $this->serializeNode($value, 0);
            }
        }

        return $serialized;
    }

    /**
     * Export a value.
     *
     * @param mixed $value Value
     * @return string
     */
    protected function exportValue(mixed $value): string
    {
        return Debugger::exportVarAsPlainText($value);
    }

    /**
     * Read the excerpt for a trace frame.
     *
     * @param array<string, mixed> $frame Trace frame
     * @return string|null
     */
    protected function frameExcerpt(array $frame): ?string
    {
        if (!isset($frame['file']) || !isset($frame['line'])) {
            return null;
        }

        if (!is_string($frame['file']) || !is_int($frame['line'])) {
            return null;
        }

        return $this->readExcerpt($frame['file'], $frame['line']);
    }

    /**
     * Read a bounded code excerpt.
     *
     * @param string $file File path
     * @param int $line Target line
     * @return string|null
     */
    protected function readExcerpt(string $file, int $line): ?string
    {
        if ($file === '' || $line <= 0 || !is_file($file) || !is_readable($file)) {
            return null;
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES);
        if ($lines === false || $lines === []) {
            return null;
        }

        $offset = max(0, $line - 1 - self::EXCERPT_RADIUS);
        $excerpt = array_slice($lines, $offset, self::EXCERPT_RADIUS * 2 + 1);

        return implode("\n", $excerpt);
    }
}
