<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\DevTool\Data\PropType;
use Crustum\InertiaCakephp\DevTool\DevToolHeader;
use Crustum\InertiaCakephp\DevTool\PropClassifier;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;

/**
 * Prop classifier test.
 */
class PropClassifierTest extends InertiaTestCase
{
    /**
     * Classify a prop.
     *
     * @param string $path Path
     * @param mixed $prop Prop
     * @param array<string, string> $headers Headers
     * @return array{inertiaType: ?\Crustum\InertiaCakephp\DevTool\Data\PropType, deferGroup: ?string, reset: bool, once: bool, live: bool, mergeDirection: ?string, deepMerge: bool}
     */
    private function classify(string $path, mixed $prop, array $headers = []): array
    {
        $request = new ServerRequest(['url' => '/x']);

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return (new PropClassifier())->classifyResolved($path, $prop, $request);
    }

    /**
     * Always prop classifies as always.
     *
     * @return void
     */
    public function testAlwaysPropClassifiesAsAlways(): void
    {
        $result = $this->classify('user', Inertia::always('value'));

        $this->assertSame(PropType::Always, $result['inertiaType']);
        $this->assertNull($result['deferGroup']);
        $this->assertNull($result['mergeDirection']);
        $this->assertFalse($result['deepMerge']);
        $this->assertFalse($result['once']);
        $this->assertFalse($result['reset']);
    }

    /**
     * Optional prop classifies as optional.
     *
     * @return void
     */
    public function testOptionalPropClassifiesAsOptional(): void
    {
        $result = $this->classify('bio', Inertia::optional(fn(): string => 'value'));

        $this->assertSame(PropType::Optional, $result['inertiaType']);
        $this->assertNull($result['deferGroup']);
        $this->assertNull($result['mergeDirection']);
        $this->assertFalse($result['deepMerge']);
    }

    /**
     * Merge prop classifies as merge.
     *
     * @return void
     */
    public function testMergePropClassifiesAsMerge(): void
    {
        $result = $this->classify('items', Inertia::merge(['a']));

        $this->assertSame(PropType::Merge, $result['inertiaType']);
    }

    /**
     * Scroll prop classifies as scroll.
     *
     * @return void
     */
    public function testScrollPropClassifiesAsScroll(): void
    {
        $result = $this->classify('feed', Inertia::scroll(['a']));

        $this->assertSame(PropType::Scroll, $result['inertiaType']);
    }

    /**
     * Once prop classifies as once and flags once.
     *
     * @return void
     */
    public function testOncePropClassifiesAsOnceAndFlagsOnce(): void
    {
        $result = $this->classify('config', Inertia::once(fn(): string => 'value'));

        $this->assertSame(PropType::Once, $result['inertiaType']);
        $this->assertTrue($result['once']);
    }

    /**
     * Plain value has no inertia type.
     *
     * @return void
     */
    public function testPlainValueHasNoInertiaType(): void
    {
        $result = $this->classify('name', 'Alice');

        $this->assertNull($result['inertiaType']);
        $this->assertNull($result['deferGroup']);
        $this->assertNull($result['mergeDirection']);
        $this->assertFalse($result['deepMerge']);
        $this->assertFalse($result['once']);
        $this->assertFalse($result['live']);
    }

    /**
     * Live prop keeps its inertia type and flags live.
     *
     * @return void
     */
    public function testLivePropKeepsTypeAndFlagsLive(): void
    {
        $result = $this->classify('name', Inertia::live('Alice', on: 'order.updated'));

        $this->assertNull($result['inertiaType']);
        $this->assertTrue($result['live']);
    }

    /**
     * Composed live prop keeps its inertia type and flags live.
     *
     * @return void
     */
    public function testComposedLivePropKeepsTypeAndFlagsLive(): void
    {
        $result = $this->classify('stats', Inertia::defer(fn(): string => 'value')->live(on: 'order.updated'), [
            DevToolHeader::DEVTOOLS_DEFERRED => '1',
        ]);

        $this->assertSame(PropType::Defer, $result['inertiaType']);
        $this->assertTrue($result['live']);
    }

    /**
     * Non-live prop reports live false.
     *
     * @return void
     */
    public function testNonLivePropReportsLiveFalse(): void
    {
        $result = $this->classify('stats', Inertia::defer(fn(): string => 'value'), [
            DevToolHeader::DEVTOOLS_DEFERRED => '1',
        ]);

        $this->assertSame(PropType::Defer, $result['inertiaType']);
        $this->assertFalse($result['live']);
    }

    /**
     * Defer prop outside a deferred request reads as regular.
     *
     * @return void
     */
    public function testDeferPropOutsideDeferredRequestReadsAsRegular(): void
    {
        $result = $this->classify('stats', Inertia::defer(fn(): string => 'value', 'groupA'));

        $this->assertNull($result['inertiaType']);
        $this->assertNull($result['deferGroup']);
    }

    /**
     * Defer prop in a deferred request classifies as defer with group.
     *
     * @return void
     */
    public function testDeferPropInDeferredRequestClassifiesAsDeferWithGroup(): void
    {
        $result = $this->classify('stats', Inertia::defer(fn(): string => 'value', 'groupA'), [
            DevToolHeader::DEVTOOLS_DEFERRED => '1',
        ]);

        $this->assertSame(PropType::Defer, $result['inertiaType']);
        $this->assertSame('groupA', $result['deferGroup']);
    }

    /**
     * Defer prop in a deferred request falls back to the default group.
     *
     * @return void
     */
    public function testDeferPropFallsBackToDefaultGroup(): void
    {
        $result = $this->classify('stats', Inertia::defer(fn(): string => 'value'), [
            DevToolHeader::DEVTOOLS_DEFERRED => '1',
        ]);

        $this->assertSame(PropType::Defer, $result['inertiaType']);
        $this->assertSame('default', $result['deferGroup']);
    }

    /**
     * Scroll prop does not carry a defer group unless deferred.
     *
     * @return void
     */
    public function testScrollPropDoesNotCarryDeferGroupUnlessDeferred(): void
    {
        $result = $this->classify('feed', Inertia::scroll(['a']));

        $this->assertNull($result['deferGroup']);
    }

    /**
     * Deferrable non-defer prop carries its group when deferred.
     *
     * @return void
     */
    public function testDeferrableNonDeferPropCarriesGroupWhenDeferred(): void
    {
        $result = $this->classify('feed', Inertia::scroll(['a'])->defer('scrollGroup'), [
            DevToolHeader::DEVTOOLS_DEFERRED => '1',
        ]);

        $this->assertSame('scrollGroup', $result['deferGroup']);
        $this->assertSame(PropType::Scroll, $result['inertiaType']);
    }

    /**
     * Once flag tracks onceable state independent of type.
     *
     * @return void
     */
    public function testOnceFlagTracksOnceableState(): void
    {
        $mergeOnce = $this->classify('items', Inertia::merge(['a'])->once());
        $this->assertSame(PropType::Merge, $mergeOnce['inertiaType']);
        $this->assertTrue($mergeOnce['once']);

        $mergePlain = $this->classify('items', Inertia::merge(['a']));
        $this->assertFalse($mergePlain['once']);
    }

    /**
     * Deferred once prop flags once.
     *
     * @return void
     */
    public function testDeferredOncePropFlagsOnce(): void
    {
        $result = $this->classify('stats', Inertia::defer(fn(): string => 'value')->once(), [
            DevToolHeader::DEVTOOLS_DEFERRED => '1',
        ]);

        $this->assertSame(PropType::Defer, $result['inertiaType']);
        $this->assertTrue($result['once']);
    }

    /**
     * Root append merge direction.
     *
     * @return void
     */
    public function testRootAppendMergeDirection(): void
    {
        $result = $this->classify('items', Inertia::merge(['a']));

        $this->assertSame('append', $result['mergeDirection']);
    }

    /**
     * Root prepend merge direction.
     *
     * @return void
     */
    public function testRootPrependMergeDirection(): void
    {
        $result = $this->classify('items', Inertia::merge(['a'])->prepend());

        $this->assertSame('prepend', $result['mergeDirection']);
    }

    /**
     * Nested append merge direction.
     *
     * @return void
     */
    public function testNestedAppendMergeDirection(): void
    {
        $result = $this->classify('items', Inertia::merge(['a'])->append('rows'));

        $this->assertSame('append', $result['mergeDirection']);
    }

    /**
     * Nested prepend merge direction.
     *
     * @return void
     */
    public function testNestedPrependMergeDirection(): void
    {
        $result = $this->classify('items', Inertia::merge(['a'])->prepend('rows'));

        $this->assertSame('prepend', $result['mergeDirection']);
    }

    /**
     * Mixed nested direction reads as append.
     *
     * @return void
     */
    public function testMixedNestedDirectionReadsAsAppend(): void
    {
        $result = $this->classify('items', Inertia::merge(['a'])->append('rows')->prepend('cols'));

        $this->assertSame('append', $result['mergeDirection']);
    }

    /**
     * Non-mergeable prop has no merge direction.
     *
     * @return void
     */
    public function testNonMergeablePropHasNoMergeDirection(): void
    {
        $result = $this->classify('bio', Inertia::optional(fn(): string => 'value'));

        $this->assertNull($result['mergeDirection']);
    }

    /**
     * Scroll prop default direction is append.
     *
     * @return void
     */
    public function testScrollPropDefaultDirectionIsAppend(): void
    {
        $result = $this->classify('feed', Inertia::scroll(['a']));

        $this->assertSame('append', $result['mergeDirection']);
    }

    /**
     * Scroll prop prepend intent direction.
     *
     * @return void
     */
    public function testScrollPropPrependIntentDirection(): void
    {
        $result = $this->classify('feed', Inertia::scroll(['a'])->prepend('data'));

        $this->assertSame('prepend', $result['mergeDirection']);
    }

    /**
     * Deep merge flag for deep merge.
     *
     * @return void
     */
    public function testDeepMergeFlagForDeepMerge(): void
    {
        $result = $this->classify('items', Inertia::merge(['a'])->deepMerge());

        $this->assertTrue($result['deepMerge']);
        $this->assertSame('append', $result['mergeDirection']);
    }

    /**
     * Deep merge flag survives prepend.
     *
     * @return void
     */
    public function testDeepMergeFlagSurvivesPrepend(): void
    {
        $result = $this->classify('items', Inertia::merge(['a'])->deepMerge()->prepend());

        $this->assertTrue($result['deepMerge']);
        $this->assertSame('prepend', $result['mergeDirection']);
    }

    /**
     * Match on implies deep merge.
     *
     * @return void
     */
    public function testMatchOnImpliesDeepMerge(): void
    {
        $result = $this->classify('items', Inertia::merge([['id' => 1]])->matchOn('id'));

        $this->assertTrue($result['deepMerge']);
        $this->assertSame('append', $result['mergeDirection']);
    }

    /**
     * Match on without merging is not a deep merge.
     *
     * @return void
     */
    public function testMatchOnWithoutMergingIsNotDeepMerge(): void
    {
        $result = $this->classify('items', Inertia::defer(fn(): array => [['id' => 1]])->live(on: 'order.updated', channel: 'orders.1')->matchOn('id'));

        $this->assertTrue($result['live']);
        $this->assertFalse($result['deepMerge']);
        $this->assertNull($result['mergeDirection']);
    }

    /**
     * Plain merge is not a deep merge.
     *
     * @return void
     */
    public function testPlainMergeIsNotDeepMerge(): void
    {
        $result = $this->classify('items', Inertia::merge(['a']));

        $this->assertFalse($result['deepMerge']);
    }

    /**
     * Non-mergeable prop is not a deep merge.
     *
     * @return void
     */
    public function testNonMergeablePropIsNotDeepMerge(): void
    {
        $result = $this->classify('name', 'Alice');

        $this->assertFalse($result['deepMerge']);
    }

    /**
     * Reset flag is set when the path is in the reset header.
     *
     * @return void
     */
    public function testResetFlagIsSetWhenPathIsInResetHeader(): void
    {
        $result = $this->classify('items', 'value', [Header::RESET => 'items']);

        $this->assertTrue($result['reset']);
    }

    /**
     * Reset flag is false when the path is absent from the reset header.
     *
     * @return void
     */
    public function testResetFlagIsFalseWhenPathIsAbsent(): void
    {
        $result = $this->classify('items', 'value', [Header::RESET => 'other']);

        $this->assertFalse($result['reset']);
    }

    /**
     * Reset header is parsed as a comma list.
     *
     * @return void
     */
    public function testResetHeaderIsParsedAsCommaList(): void
    {
        $present = $this->classify('items', 'value', [Header::RESET => 'first,items,last']);
        $this->assertTrue($present['reset']);

        $absent = $this->classify('middle', 'value', [Header::RESET => 'first,items,last']);
        $this->assertFalse($absent['reset']);
    }

    /**
     * Empty reset header never marks a prop reset.
     *
     * @return void
     */
    public function testEmptyResetHeaderNeverMarksReset(): void
    {
        $result = $this->classify('items', 'value', [Header::RESET => '']);

        $this->assertFalse($result['reset']);
    }

    /**
     * Classifier reads the expected header names.
     *
     * @return void
     */
    public function testClassifierReadsExpectedHeaderNames(): void
    {
        $this->assertSame('X-Inertia-Devtools-Deferred', DevToolHeader::DEVTOOLS_DEFERRED);
        $this->assertSame('X-Inertia-Reset', Header::RESET);
    }

    /**
     * Prop type wire values match the extension contract.
     *
     * @return void
     */
    public function testPropTypeWireValuesMatchContract(): void
    {
        $this->assertSame('always', PropType::Always->value);
        $this->assertSame('defer', PropType::Defer->value);
        $this->assertSame('optional', PropType::Optional->value);
        $this->assertSame('merge', PropType::Merge->value);
        $this->assertSame('scroll', PropType::Scroll->value);
        $this->assertSame('once', PropType::Once->value);
    }
}
