<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Prop;

use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Crustum\InertiaCakephp\Prop\MergeProp;

/**
 * DeepMergeProp test.
 */
class DeepMergePropTest extends TestCase
{
    /**
     * Callback value is invoked.
     *
     * @return void
     */
    public function testCanInvokeWithACallback(): void
    {
        $mergeProp = (new MergeProp(fn(): string => 'A merge prop value'))->deepMerge();

        $this->assertSame('A merge prop value', $mergeProp());
    }

    /**
     * Non-callback value passes through.
     *
     * @return void
     */
    public function testCanInvokeWithANonCallback(): void
    {
        $mergeProp = (new MergeProp(['key' => 'value']))->deepMerge();

        $this->assertSame(['key' => 'value'], $mergeProp());
    }

    /**
     * Request dependency resolves when invoked.
     *
     * @return void
     */
    public function testCanResolveBindingsWhenInvoked(): void
    {
        $mergeProp = (new MergeProp(fn(ServerRequest $request): ServerRequest => $request))->deepMerge();

        $this->assertInstanceOf(ServerRequest::class, $mergeProp());
    }

    /**
     * Single string key matches on.
     *
     * @return void
     */
    public function testCanUseSingleStringAsKeyToMatchOn(): void
    {
        $mergeProp = (new MergeProp(['key' => 'value']))->matchOn('key');

        $this->assertEquals(['key'], $mergeProp->matchesOn());
    }

    /**
     * Array of strings matches on.
     *
     * @return void
     */
    public function testCanUseAnArrayOfStringsAsKeysToMatchOn(): void
    {
        $mergeProp = (new MergeProp(['key' => 'value']))->matchOn(['key', 'anotherKey']);

        $this->assertEquals(['key', 'anotherKey'], $mergeProp->matchesOn());
    }
}
