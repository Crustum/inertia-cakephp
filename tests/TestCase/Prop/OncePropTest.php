<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Prop;

use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Crustum\InertiaCakephp\Prop\OnceProp;
use TestApp\Support\TestBackedEnum;
use TestApp\Support\TestUnitEnum;

/**
 * OnceProp test.
 */
class OncePropTest extends TestCase
{
    /**
     * Callback value is invoked.
     *
     * @return void
     */
    public function testCanInvokeWithACallback(): void
    {
        $onceProp = new OnceProp(fn(): string => 'A once prop value');

        $this->assertSame('A once prop value', $onceProp());
    }

    /**
     * String function names are not invoked.
     *
     * @return void
     */
    public function testStringFunctionNamesAreNotInvoked(): void
    {
        $onceProp = new OnceProp('date');

        $this->assertSame('date', $onceProp());
    }

    /**
     * Request dependency resolves when invoked.
     *
     * @return void
     */
    public function testCanResolveBindingsWhenInvoked(): void
    {
        $onceProp = new OnceProp(fn(ServerRequest $request): ServerRequest => $request);

        $this->assertInstanceOf(ServerRequest::class, $onceProp());
    }

    /**
     * Custom key can be set.
     *
     * @return void
     */
    public function testCanSetCustomKey(): void
    {
        $onceProp = new OnceProp(fn(): string => 'value');

        $result = $onceProp->as('custom-key');
        $this->assertSame($onceProp, $result);
        $this->assertSame('custom-key', $onceProp->getKey());

        $onceProp->as(TestBackedEnum::Foo);
        $this->assertSame('foo-value', $onceProp->getKey());

        $onceProp->as(TestUnitEnum::Baz);
        $this->assertSame('Baz', $onceProp->getKey());
    }

    /**
     * Refresh is off by default.
     *
     * @return void
     */
    public function testShouldNotBeRefreshedByDefault(): void
    {
        $onceProp = new OnceProp(fn(): string => 'value');

        $this->assertFalse($onceProp->shouldBeRefreshed());
    }

    /**
     * Refresh can be forced.
     *
     * @return void
     */
    public function testCanForcefullyRefresh(): void
    {
        $onceProp = new OnceProp(fn(): string => 'value');
        $onceProp->fresh();

        $this->assertTrue($onceProp->shouldBeRefreshed());
    }

    /**
     * Forced refresh can be disabled.
     *
     * @return void
     */
    public function testCanDisableForcefulRefresh(): void
    {
        $onceProp = new OnceProp(fn(): string => 'value');
        $onceProp->fresh();
        $onceProp->fresh(false);

        $this->assertFalse($onceProp->shouldBeRefreshed());
    }
}
