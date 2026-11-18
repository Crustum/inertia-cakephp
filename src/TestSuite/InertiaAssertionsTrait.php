<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\TestSuite;

use Cake\Utility\Hash;
use Closure;
use Crustum\InertiaCakephp\Support\SessionKey;
use Psr\Http\Message\ResponseInterface;

/**
 * Inertia response assertions for integration tests.
 *
 * Use alongside `Cake\TestSuite\IntegrationTestTrait`: `assertInertia()` builds
 * an `AssertableInertia` from the last response and wires HTTP reloads through
 * the test case, while `inertiaPage()` / `inertiaProps()` expose the decoded
 * page and `assertInertiaFlash()` covers flash data on page and redirect
 * responses.
 *
 * @mixin \Cake\TestSuite\IntegrationTestTrait
 */
trait InertiaAssertionsTrait
{
    /**
     * Assert the last response is an Inertia page, optionally scoped.
     *
     * @param \Closure|null $callback Page assertions receiving the assertable page
     * @return void
     */
    public function assertInertia(?Closure $callback = null): void
    {
        $assertable = AssertableInertia::fromResponse($this->inertiaResponse(), $this->inertiaReloader());

        if ($callback instanceof Closure) {
            $callback($assertable);
        }
    }

    /**
     * Get the last Inertia page as an array.
     *
     * @return array<string, mixed>
     */
    public function inertiaPage(): array
    {
        return AssertableInertia::fromResponse($this->inertiaResponse())->toArray();
    }

    /**
     * Get the last Inertia page props, or one prop by dot notation.
     *
     * @param string|null $key Prop key in dot notation
     * @return mixed
     */
    public function inertiaProps(?string $key = null): mixed
    {
        $page = $this->inertiaPage();

        if ($key === null) {
            return $page['props'];
        }

        return Hash::get((array)$page['props'], $key);
    }

    /**
     * Assert the session flash data contains the given key.
     *
     * Works on rendered pages and on redirect responses (flash survives the
     * redirect through the session).
     *
     * @param string $key Flash key in dot notation
     * @param mixed $expected Expected value
     * @param string $message Failure message appended on failure
     * @return void
     */
    public function assertInertiaFlash(string $key, mixed $expected = null, string $message = ''): void
    {
        $flash = $this->inertiaFlashData();

        if (func_num_args() === 1) {
            AssertableInertia::assertFlashHas($flash, $key);
        } elseif (func_num_args() === 2) {
            AssertableInertia::assertFlashHas($flash, $key, $expected);
        } else {
            AssertableInertia::assertFlashHas($flash, $key, $expected, $message);
        }
    }

    /**
     * Assert the session flash data does not contain the given key.
     *
     * @param string $key Flash key in dot notation
     * @param string $message Failure message appended on failure
     * @return void
     */
    public function assertInertiaFlashMissing(string $key, string $message = ''): void
    {
        AssertableInertia::assertFlashMissing($this->inertiaFlashData(), $key, $message);
    }

    /**
     * Get the last recorded response, failing when none ran yet.
     *
     * @return \Psr\Http\Message\ResponseInterface
     */
    protected function inertiaResponse(): ResponseInterface
    {
        $this->assertNotNull($this->_response, 'No response has been recorded yet.');

        assert($this->_response instanceof ResponseInterface);

        return $this->_response;
    }

    /**
     * Read the flashed data from the test session.
     *
     * The dispatcher closes the session when the request ends, so the data
     * is read from the superglobal instead of the session object.
     *
     * @return array<string, mixed>
     */
    protected function inertiaFlashData(): array
    {
        $flash = Hash::get($_SESSION, SessionKey::FLASH_DATA, []);

        return is_array($flash) ? $flash : [];
    }

    /**
     * Reissue the page request with Inertia headers.
     *
     * Headers are set per request through `configRequest()`; the trait
     * consumes configured headers on every dispatch, so reload headers never
     * accumulate across follow-up requests.
     *
     * @return \Closure
     */
    protected function inertiaReloader(): Closure
    {
        return function (string $url, array $headers): array {
            $this->configRequest(['headers' => [
                'X-Inertia' => 'true',
                'X-Requested-With' => 'XMLHttpRequest',
            ] + $headers]);
            $this->get($url);

            return $this->inertiaPage();
        };
    }
}
