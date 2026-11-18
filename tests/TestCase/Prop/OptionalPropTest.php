<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Prop;

use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Crustum\InertiaCakephp\Prop\OptionalProp;

/**
 * OptionalProp test.
 */
class OptionalPropTest extends TestCase
{
    /**
     * Closure value is invoked.
     *
     * @return void
     */
    public function testCanInvoke(): void
    {
        $optionalProp = new OptionalProp(fn(): string => 'An optional value');

        $this->assertSame('An optional value', $optionalProp());
    }

    /**
     * String function names are not invoked.
     *
     * @return void
     */
    public function testStringFunctionNamesAreNotInvoked(): void
    {
        $optionalProp = new OptionalProp('date');

        $this->assertSame('date', $optionalProp());
    }

    /**
     * Request dependency resolves when invoked.
     *
     * @return void
     */
    public function testCanResolveBindingsWhenInvoked(): void
    {
        $optionalProp = new OptionalProp(fn(ServerRequest $request): ServerRequest => $request);

        $this->assertInstanceOf(ServerRequest::class, $optionalProp());
    }

    /**
     * Once options are stored.
     *
     * @return void
     */
    public function testIsOnceable(): void
    {
        $optionalProp = (new OptionalProp(fn(): string => 'value'))
            ->once()
            ->as('custom-key')
            ->until(60);

        $this->assertTrue($optionalProp->shouldResolveOnce());
        $this->assertSame('custom-key', $optionalProp->getKey());
        $this->assertNotNull($optionalProp->expiresAt());
    }
}
