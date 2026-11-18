<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Prop;

use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Crustum\InertiaCakephp\Prop\MergeProp;

/**
 * MergeProp test.
 */
class MergePropTest extends TestCase
{
    /**
     * Callback value is invoked.
     *
     * @return void
     */
    public function testCanInvokeWithACallback(): void
    {
        $mergeProp = new MergeProp(fn(): string => 'A merge prop value');

        $this->assertSame('A merge prop value', $mergeProp());
    }

    /**
     * Non-callback value passes through.
     *
     * @return void
     */
    public function testCanInvokeWithANonCallback(): void
    {
        $mergeProp = new MergeProp(['key' => 'value']);

        $this->assertSame(['key' => 'value'], $mergeProp());
    }

    /**
     * String function names are not invoked.
     *
     * @return void
     */
    public function testStringFunctionNamesAreNotInvoked(): void
    {
        $mergeProp = new MergeProp('date');

        $this->assertSame('date', $mergeProp());
    }

    /**
     * Request dependency resolves when invoked.
     *
     * @return void
     */
    public function testCanResolveBindingsWhenInvoked(): void
    {
        $mergeProp = new MergeProp(fn(ServerRequest $request): ServerRequest => $request);

        $this->assertInstanceOf(ServerRequest::class, $mergeProp());
    }

    /**
     * Appends by default.
     *
     * @return void
     */
    public function testAppendsByDefault(): void
    {
        $mergeProp = new MergeProp([]);

        $this->assertTrue($mergeProp->appendsAtRoot());
        $this->assertFalse($mergeProp->prependsAtRoot());
        $this->assertSame([], $mergeProp->appendsAtPaths());
        $this->assertSame([], $mergeProp->prependsAtPaths());
        $this->assertSame([], $mergeProp->matchesOn());
    }

    /**
     * Prepends when marked.
     *
     * @return void
     */
    public function testPrepends(): void
    {
        $mergeProp = (new MergeProp([]))->prepend();

        $this->assertFalse($mergeProp->appendsAtRoot());
        $this->assertTrue($mergeProp->prependsAtRoot());
        $this->assertSame([], $mergeProp->appendsAtPaths());
        $this->assertSame([], $mergeProp->prependsAtPaths());
        $this->assertSame([], $mergeProp->matchesOn());
    }

    /**
     * Appends with nested merge paths.
     *
     * @return void
     */
    public function testAppendsWithNestedMergePaths(): void
    {
        $mergeProp = (new MergeProp([]))->append('data');

        $this->assertFalse($mergeProp->appendsAtRoot());
        $this->assertFalse($mergeProp->prependsAtRoot());
        $this->assertSame(['data'], $mergeProp->appendsAtPaths());
        $this->assertSame([], $mergeProp->prependsAtPaths());
        $this->assertSame([], $mergeProp->matchesOn());
    }

    /**
     * Appends with nested merge paths and match on.
     *
     * @return void
     */
    public function testAppendsWithNestedMergePathsAndMatchOn(): void
    {
        $mergeProp = (new MergeProp([]))->append('data', 'id');

        $this->assertFalse($mergeProp->appendsAtRoot());
        $this->assertFalse($mergeProp->prependsAtRoot());
        $this->assertSame(['data'], $mergeProp->appendsAtPaths());
        $this->assertSame([], $mergeProp->prependsAtPaths());
        $this->assertSame(['data.id'], $mergeProp->matchesOn());
    }

    /**
     * Prepends with nested merge paths.
     *
     * @return void
     */
    public function testPrependsWithNestedMergePaths(): void
    {
        $mergeProp = (new MergeProp([]))->prepend('data');

        $this->assertFalse($mergeProp->appendsAtRoot());
        $this->assertFalse($mergeProp->prependsAtRoot());
        $this->assertSame([], $mergeProp->appendsAtPaths());
        $this->assertSame(['data'], $mergeProp->prependsAtPaths());
        $this->assertSame([], $mergeProp->matchesOn());
    }

    /**
     * Prepends with nested merge paths and match on.
     *
     * @return void
     */
    public function testPrependsWithNestedMergePathsAndMatchOn(): void
    {
        $mergeProp = (new MergeProp([]))->prepend('data', 'id');

        $this->assertFalse($mergeProp->appendsAtRoot());
        $this->assertFalse($mergeProp->prependsAtRoot());
        $this->assertSame([], $mergeProp->appendsAtPaths());
        $this->assertSame(['data'], $mergeProp->prependsAtPaths());
        $this->assertSame(['data.id'], $mergeProp->matchesOn());
    }

    /**
     * Appends with nested merge paths as array.
     *
     * @return void
     */
    public function testAppendWithNestedMergePathsAsArray(): void
    {
        $mergeProp = (new MergeProp([]))->append(['data', 'items']);

        $this->assertFalse($mergeProp->appendsAtRoot());
        $this->assertFalse($mergeProp->prependsAtRoot());
        $this->assertSame(['data', 'items'], $mergeProp->appendsAtPaths());
        $this->assertSame([], $mergeProp->prependsAtPaths());
        $this->assertSame([], $mergeProp->matchesOn());
    }

    /**
     * Appends with nested merge paths and match on as array.
     *
     * @return void
     */
    public function testAppendWithNestedMergePathsAndMatchOnAsArray(): void
    {
        $mergeProp = (new MergeProp([]))->append(['data' => 'id', 'items' => 'uid']);

        $this->assertFalse($mergeProp->appendsAtRoot());
        $this->assertFalse($mergeProp->prependsAtRoot());
        $this->assertSame(['data', 'items'], $mergeProp->appendsAtPaths());
        $this->assertSame([], $mergeProp->prependsAtPaths());
        $this->assertSame(['data.id', 'items.uid'], $mergeProp->matchesOn());
    }

    /**
     * Prepends with nested merge paths as array.
     *
     * @return void
     */
    public function testPrependWithNestedMergePathsAsArray(): void
    {
        $mergeProp = (new MergeProp([]))->prepend(['data', 'items']);

        $this->assertFalse($mergeProp->appendsAtRoot());
        $this->assertFalse($mergeProp->prependsAtRoot());
        $this->assertSame([], $mergeProp->appendsAtPaths());
        $this->assertSame(['data', 'items'], $mergeProp->prependsAtPaths());
        $this->assertSame([], $mergeProp->matchesOn());
    }

    /**
     * Prepends with nested merge paths and match on as array.
     *
     * @return void
     */
    public function testPrependWithNestedMergePathsAndMatchOnAsArray(): void
    {
        $mergeProp = (new MergeProp([]))->prepend(['data' => 'id', 'items' => 'uid']);

        $this->assertFalse($mergeProp->appendsAtRoot());
        $this->assertFalse($mergeProp->prependsAtRoot());
        $this->assertSame([], $mergeProp->appendsAtPaths());
        $this->assertSame(['data', 'items'], $mergeProp->prependsAtPaths());
        $this->assertSame(['data.id', 'items.uid'], $mergeProp->matchesOn());
    }

    /**
     * Mix of append and prepend with nested merge paths.
     *
     * @return void
     */
    public function testMixOfAppendAndPrependWithNestedMergePathsAndMatchOnAsArray(): void
    {
        $mergeProp = (new MergeProp([]))
            ->append('data')
            ->append('users', 'id')
            ->append(['items' => 'uid', 'posts'])
            ->prepend('categories')
            ->prepend('companies', 'id')
            ->prepend(['tags' => 'name', 'comments']);

        $this->assertFalse($mergeProp->appendsAtRoot());
        $this->assertFalse($mergeProp->prependsAtRoot());
        $this->assertSame(['data', 'users', 'items', 'posts'], $mergeProp->appendsAtPaths());
        $this->assertSame(['categories', 'companies', 'tags', 'comments'], $mergeProp->prependsAtPaths());
        $this->assertSame(['users.id', 'items.uid', 'companies.id', 'tags.name'], $mergeProp->matchesOn());
    }

    /**
     * Once options are stored.
     *
     * @return void
     */
    public function testIsOnceable(): void
    {
        $mergeProp = (new MergeProp(fn(): array => []))
            ->once()
            ->as('custom-key')
            ->until(60);

        $this->assertTrue($mergeProp->shouldResolveOnce());
        $this->assertSame('custom-key', $mergeProp->getKey());
        $this->assertNotNull($mergeProp->expiresAt());
    }
}
