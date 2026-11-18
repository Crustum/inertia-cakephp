<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Prop;

use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Crustum\InertiaCakephp\Prop\DeferProp;

/**
 * DeferProp test.
 */
class DeferPropTest extends TestCase
{
    /**
     * Closure value is invoked and grouped.
     *
     * @return void
     */
    public function testCanInvoke(): void
    {
        $deferProp = new DeferProp(fn(): string => 'A deferred value', 'default');

        $this->assertSame('A deferred value', $deferProp());
        $this->assertSame('default', $deferProp->group());
    }

    /**
     * String function names are not invoked.
     *
     * @return void
     */
    public function testStringFunctionNamesAreNotInvoked(): void
    {
        $deferProp = new DeferProp('date');

        $this->assertSame('date', $deferProp());
    }

    /**
     * Deferred props can merge.
     *
     * @return void
     */
    public function testCanInvokeAndMerge(): void
    {
        $deferProp = (new DeferProp(fn(): string => 'A deferred value'))->merge();

        $this->assertSame('A deferred value', $deferProp());
    }

    /**
     * Request dependency resolves when invoked.
     *
     * @return void
     */
    public function testCanResolveBindingsWhenInvoked(): void
    {
        $deferProp = new DeferProp(fn(ServerRequest $request): ServerRequest => $request);

        $this->assertInstanceOf(ServerRequest::class, $deferProp());
    }

    /**
     * Once options are stored.
     *
     * @return void
     */
    public function testIsOnceable(): void
    {
        $deferProp = (new DeferProp(fn(): string => 'value'))
            ->once(as: 'custom-key', until: 60);

        $this->assertTrue($deferProp->shouldResolveOnce());
        $this->assertSame('custom-key', $deferProp->getKey());
        $this->assertNotNull($deferProp->expiresAt());
    }

    /**
     * Rescue flag is stored.
     *
     * @return void
     */
    public function testCanBeMarkedAsRescuable(): void
    {
        $deferProp = new DeferProp(fn(): string => 'value', rescue: true);

        $this->assertTrue($deferProp->shouldRescue());
    }
}
