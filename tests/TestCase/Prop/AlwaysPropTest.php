<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Prop;

use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Crustum\InertiaCakephp\Prop\AlwaysProp;

/**
 * AlwaysProp test.
 */
class AlwaysPropTest extends TestCase
{
    /**
     * Closure value is invoked.
     *
     * @return void
     */
    public function testCanInvoke(): void
    {
        $alwaysProp = new AlwaysProp(fn(): string => 'An always value');

        $this->assertSame('An always value', $alwaysProp());
    }

    /**
     * Scalar value passes through.
     *
     * @return void
     */
    public function testCanAcceptScalarValues(): void
    {
        $alwaysProp = new AlwaysProp('An always value');

        $this->assertSame('An always value', $alwaysProp());
    }

    /**
     * String function names are not invoked.
     *
     * @return void
     */
    public function testStringFunctionNamesAreNotInvoked(): void
    {
        $alwaysProp = new AlwaysProp('date');

        $this->assertSame('date', $alwaysProp());
    }

    /**
     * Invokable objects are invoked.
     *
     * @return void
     */
    public function testCanAcceptCallables(): void
    {
        $callable = new class {
            /**
             * Invoke the callable.
             *
             * @return string
             */
            public function __invoke(): string
            {
                return 'An always value';
            }
        };

        $alwaysProp = new AlwaysProp($callable);

        $this->assertSame('An always value', $alwaysProp());
    }

    /**
     * Request dependency resolves when invoked.
     *
     * @return void
     */
    public function testCanResolveBindingsWhenInvoked(): void
    {
        $alwaysProp = new AlwaysProp(fn(ServerRequest $request): ServerRequest => $request);

        $this->assertInstanceOf(ServerRequest::class, $alwaysProp());
    }
}
