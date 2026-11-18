<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Prop;

use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Crustum\Broadcasting\Channel\Channel;
use Crustum\Broadcasting\Channel\EncryptedPrivateChannel;
use Crustum\Broadcasting\Channel\PresenceChannel;
use Crustum\Broadcasting\Channel\PrivateChannel;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Prop\AlwaysProp;
use Crustum\InertiaCakephp\Prop\DeferProp;
use Crustum\InertiaCakephp\Prop\LiveProp;
use Crustum\InertiaCakephp\Prop\MergeProp;
use Crustum\InertiaCakephp\Prop\OnceProp;
use Crustum\InertiaCakephp\Prop\OptionalProp;
use Crustum\InertiaCakephp\Prop\ScrollProp;
use Crustum\InertiaCakephp\Prop\SupportsLiveUpdates;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use LogicException;
use RuntimeException;
use TestApp\Support\Live\OrderArchived;
use TestApp\Support\Live\OrderBroadcastOnMixed;
use TestApp\Support\Live\OrderBroadcastOnModel;
use TestApp\Support\Live\OrderBroadcastOnString;
use TestApp\Support\Live\OrderBroadcastPerConnection;
use TestApp\Support\Live\OrderCreated;
use TestApp\Support\Live\OrderNoted;
use TestApp\Support\Live\OrderPaid;
use TestApp\Support\Live\OrderRefunded;
use TestApp\Support\Live\OrderRenamed;
use TestApp\Support\Live\OrderRestored;
use TestApp\Support\Live\OrderSecured;
use TestApp\Support\Live\OrderShipped;
use TestApp\Support\Live\OrderUpdated;
use TestApp\Support\Live\OrderWithEmptyChannels;
use TestApp\Support\Live\OrderWithoutChannels;
use TestApp\Support\Live\UserUpdated;

/**
 * LiveProp test.
 */
class LivePropTest extends InertiaTestCase
{
    /**
     * Closure value is invoked.
     *
     * @return void
     */
    public function testCanInvokeWithAValue(): void
    {
        $liveProp = new LiveProp('A live prop value', new OrderUpdated());

        $this->assertSame('A live prop value', $liveProp());
    }

    /**
     * Callback value is invoked.
     *
     * @return void
     */
    public function testCanInvokeWithACallback(): void
    {
        $liveProp = new LiveProp(fn(): string => 'A live prop value', new OrderUpdated());

        $this->assertSame('A live prop value', $liveProp());
    }

    /**
     * Request dependency resolves when invoked.
     *
     * @return void
     */
    public function testCanResolveBindingsWhenInvoked(): void
    {
        $liveProp = new LiveProp(fn(ServerRequest $request): ServerRequest => $request, new OrderUpdated());

        $this->assertInstanceOf(ServerRequest::class, $liveProp());
    }

    /**
     * String function names are not invoked.
     *
     * @return void
     */
    public function testStringFunctionNamesAreNotInvoked(): void
    {
        $liveProp = new LiveProp('date', new OrderUpdated());

        $this->assertSame('date', $liveProp());
    }

    /**
     * Factory creates a live prop.
     *
     * @return void
     */
    public function testTheFactoryCreatesALiveProp(): void
    {
        $liveProp = Inertia::live('bar', on: new OrderUpdated());

        $this->assertInstanceOf(LiveProp::class, $liveProp);
        $this->assertTrue($liveProp->isLive());
    }

    /**
     * Props are not live by default.
     *
     * @return void
     */
    public function testPropsAreNotLiveByDefault(): void
    {
        $this->assertFalse((new AlwaysProp('bar'))->isLive());
        $this->assertFalse((new OptionalProp(fn(): string => 'bar'))->isLive());
        $this->assertFalse((new OnceProp(fn(): string => 'bar'))->isLive());
        $this->assertFalse((new DeferProp(fn(): string => 'bar'))->isLive());
        $this->assertFalse(is_a(MergeProp::class, SupportsLiveUpdates::class, true));
        $this->assertFalse(is_a(ScrollProp::class, SupportsLiveUpdates::class, true));
    }

    /**
     * Supported prop types can be marked as live.
     *
     * @return void
     */
    public function testSupportedPropTypesCanBeMarkedAsLive(): void
    {
        $props = [
            new AlwaysProp('bar'),
            new OptionalProp(fn(): string => 'bar'),
            new OnceProp(fn(): string => 'bar'),
            new DeferProp(fn(): string => 'bar'),
        ];

        foreach ($props as $prop) {
            $result = $prop->live(on: new OrderUpdated());

            $this->assertSame($prop, $result);
            $this->assertTrue($prop->isLive());
            $this->assertSame([
                [
                    'channel' => ['name' => 'orders.1', 'type' => 'private'],
                    'events' => [OrderUpdated::class],
                ],
            ], $prop->liveListeners());
        }
    }

    /**
     * Merge props cannot be made live.
     *
     * @return void
     */
    public function testAMergePropCannotBeMadeLive(): void
    {
        $prop = (new DeferProp(fn(): string => 'bar'))->merge();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Live updates are not supported on merge properties.');

        $prop->live(on: new OrderUpdated());
    }

    /**
     * Live props cannot be made mergeable.
     *
     * @return void
     */
    public function testALivePropCannotBeMadeMergeable(): void
    {
        $prop = (new DeferProp(fn(): string => 'bar'))->live(on: new OrderUpdated());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Live updates are not supported on merge properties.');

        $prop->merge();
    }

    /**
     * Deep merge props cannot be made live.
     *
     * @return void
     */
    public function testADeepMergePropCannotBeMadeLive(): void
    {
        $prop = (new DeferProp(fn(): string => 'bar'))->deepMerge();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Live updates are not supported on merge properties.');

        $prop->live(on: new OrderUpdated());
    }

    /**
     * Appending paths does not mark the prop for merging.
     *
     * @return void
     */
    public function testALivePropMayStillConfigureHowItWouldMerge(): void
    {
        $prop = (new DeferProp(fn(): string => 'bar'))->live(on: new OrderUpdated())->append('items');

        $this->assertTrue($prop->isLive());
        $this->assertFalse($prop->shouldMerge());
    }

    /**
     * Event class name is used as the event name.
     *
     * @return void
     */
    public function testTheEventClassNameIsUsedAsTheEventName(): void
    {
        $liveProp = new LiveProp('bar', new OrderUpdated());

        $this->assertSame([OrderUpdated::class], $liveProp->liveListeners()[0]['events']);
    }

    /**
     * Broadcast name is used as the event name.
     *
     * @return void
     */
    public function testTheBroadcastAsNameIsUsedAsTheEventName(): void
    {
        $liveProp = new LiveProp('bar', new OrderCreated());

        $this->assertSame(['order.created'], $liveProp->liveListeners()[0]['events']);
    }

    /**
     * Multiple events can be listened for.
     *
     * @return void
     */
    public function testCanListenForMultipleEvents(): void
    {
        $liveProp = new LiveProp('bar', [new OrderUpdated(), new OrderShipped()]);

        $this->assertSame([
            [
                'channel' => ['name' => 'orders.1', 'type' => 'private'],
                'events' => [OrderUpdated::class],
            ],
            [
                'channel' => ['name' => 'stats', 'type' => 'public'],
                'events' => [OrderShipped::class],
            ],
            [
                'channel' => ['name' => 'room.1', 'type' => 'presence'],
                'events' => [OrderShipped::class],
            ],
        ], $liveProp->liveListeners());
    }

    /**
     * Events on different channels keep their own listener pairs.
     *
     * @return void
     */
    public function testEventsOnDifferentChannelsKeepTheirOwnListenerPairs(): void
    {
        $liveProp = new LiveProp('bar', [new OrderUpdated(), new UserUpdated()]);

        $this->assertSame([
            [
                'channel' => ['name' => 'orders.1', 'type' => 'private'],
                'events' => [OrderUpdated::class],
            ],
            [
                'channel' => ['name' => 'users.7', 'type' => 'private'],
                'events' => [UserUpdated::class],
            ],
        ], $liveProp->liveListeners());
    }

    /**
     * Events on the same channel collapse into one listener.
     *
     * @return void
     */
    public function testEventsOnTheSameChannelCollapseIntoOneListener(): void
    {
        $liveProp = new LiveProp('bar', [new OrderUpdated(), new OrderPaid()]);

        $this->assertSame([
            [
                'channel' => ['name' => 'orders.1', 'type' => 'private'],
                'events' => [OrderUpdated::class, OrderPaid::class],
            ],
        ], $liveProp->liveListeners());
    }

    /**
     * One event on several channels gets one listener per channel.
     *
     * @return void
     */
    public function testOneEventBroadcastingOnSeveralChannelsGetsOneListenerPerChannel(): void
    {
        $liveProp = new LiveProp('bar', new OrderShipped());

        $this->assertSame([
            [
                'channel' => ['name' => 'stats', 'type' => 'public'],
                'events' => [OrderShipped::class],
            ],
            [
                'channel' => ['name' => 'room.1', 'type' => 'presence'],
                'events' => [OrderShipped::class],
            ],
        ], $liveProp->liveListeners());
    }

    /**
     * Explicit channels pair every event with every channel.
     *
     * @return void
     */
    public function testExplicitChannelsPairEveryEventWithEveryChannel(): void
    {
        $liveProp = new LiveProp('bar', [new OrderUpdated(), new UserUpdated()], ['orders.1', new Channel('stats')]);

        $this->assertSame([
            [
                'channel' => ['name' => 'orders.1', 'type' => 'public'],
                'events' => [OrderUpdated::class, UserUpdated::class],
            ],
            [
                'channel' => ['name' => 'stats', 'type' => 'public'],
                'events' => [OrderUpdated::class, UserUpdated::class],
            ],
        ], $liveProp->liveListeners());
    }

    /**
     * Duplicate events and channels are removed.
     *
     * @return void
     */
    public function testDuplicateEventsAndChannelsAreRemoved(): void
    {
        $liveProp = new LiveProp('bar', [new OrderUpdated(1), new OrderUpdated(1)]);

        $this->assertSame([
            [
                'channel' => ['name' => 'orders.1', 'type' => 'private'],
                'events' => [OrderUpdated::class],
            ],
        ], $liveProp->liveListeners());
    }

    /**
     * Channel type resolves from the channel class.
     *
     * @return void
     */
    public function testTheChannelTypeIsResolvedFromTheChannelClass(): void
    {
        $this->assertSame(
            [['channel' => ['name' => 'stats', 'type' => 'public'], 'events' => [OrderUpdated::class]]],
            (new LiveProp('bar', new OrderUpdated(), new Channel('stats')))->liveListeners(),
        );

        $this->assertSame(
            [['channel' => ['name' => 'orders.1', 'type' => 'private'], 'events' => [OrderUpdated::class]]],
            (new LiveProp('bar', new OrderUpdated(), new PrivateChannel('orders.1')))->liveListeners(),
        );

        $this->assertSame(
            [['channel' => ['name' => 'room.1', 'type' => 'presence'], 'events' => [OrderUpdated::class]]],
            (new LiveProp('bar', new OrderUpdated(), new PresenceChannel('room.1')))->liveListeners(),
        );

        $this->assertSame(
            [['channel' => ['name' => 'orders.1', 'type' => 'encrypted-private'], 'events' => [OrderUpdated::class]]],
            (new LiveProp('bar', new OrderUpdated(), new EncryptedPrivateChannel('orders.1')))->liveListeners(),
        );
    }

    /**
     * Channel prefix is never broadcast.
     *
     * @return void
     */
    public function testTheChannelPrefixIsNeverBroadcast(): void
    {
        $liveProp = new LiveProp('bar', new OrderSecured());

        $this->assertSame(['name' => 'orders.1', 'type' => 'encrypted-private'], $liveProp->liveListeners()[0]['channel']);
    }

    /**
     * Public channel keeps a prefixed-looking name.
     *
     * @return void
     */
    public function testAPublicChannelKeepsANameThatLooksPrefixed(): void
    {
        $liveProp = new LiveProp('bar', new OrderUpdated(), new Channel('private-orders.1'));

        $this->assertSame([['channel' => ['name' => 'private-orders.1', 'type' => 'public'], 'events' => [OrderUpdated::class]]], $liveProp->liveListeners());
    }

    /**
     * Bare string channels are public.
     *
     * @return void
     */
    public function testABareStringChannelIsPublicWhereverItIsGiven(): void
    {
        $given = new LiveProp('bar', new OrderUpdated(), 'orders');
        $broadcast = new LiveProp('bar', new OrderBroadcastOnString());

        $this->assertSame(['name' => 'orders', 'type' => 'public'], $given->liveListeners()[0]['channel']);
        $this->assertSame(['name' => 'orders', 'type' => 'public'], $broadcast->liveListeners()[0]['channel']);
    }

    /**
     * Multiple channels can be subscribed to.
     *
     * @return void
     */
    public function testCanSubscribeToMultipleChannels(): void
    {
        $liveProp = new LiveProp('bar', new OrderUpdated(), ['orders.1', new Channel('stats')]);

        $this->assertSame([
            ['channel' => ['name' => 'orders.1', 'type' => 'public'], 'events' => [OrderUpdated::class]],
            ['channel' => ['name' => 'stats', 'type' => 'public'], 'events' => [OrderUpdated::class]],
        ], $liveProp->liveListeners());
    }

    /**
     * Given channel wins over the event channels.
     *
     * @return void
     */
    public function testTheGivenChannelWinsOverTheChannelsTheEventBroadcastsOn(): void
    {
        $liveProp = new LiveProp('bar', new OrderUpdated(), 'other-orders.1');

        $this->assertSame([['channel' => ['name' => 'other-orders.1', 'type' => 'public'], 'events' => [OrderUpdated::class]]], $liveProp->liveListeners());
    }

    /**
     * Event class name can be listened for.
     *
     * @return void
     */
    public function testCanListenForAnEventClassName(): void
    {
        $liveProp = new LiveProp('bar', OrderRestored::class, 'orders.1');

        $this->assertSame([
            [
                'channel' => ['name' => 'orders.1', 'type' => 'public'],
                'events' => [OrderRestored::class],
            ],
        ], $liveProp->liveListeners());
    }

    /**
     * Event class name resolves its own broadcast name.
     *
     * @return void
     */
    public function testAnEventClassNameResolvesItsOwnBroadcastName(): void
    {
        $liveProp = new LiveProp('bar', OrderArchived::class, 'orders.1');

        $this->assertSame(['order.archived'], $liveProp->liveListeners()[0]['events']);
    }

    /**
     * Payload-built broadcast name throws for class names.
     *
     * @return void
     */
    public function testAnEventClassNameWhoseBroadcastNameComesFromThePayloadThrows(): void
    {
        $liveProp = new LiveProp('bar', OrderRenamed::class, 'orders.1');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Unable to resolve the broadcast name for the [' . OrderRenamed::class . '] event because it builds it from its payload.');

        $liveProp->liveListeners();
    }

    /**
     * Enum broadcast name resolves to its value.
     *
     * @return void
     */
    public function testAnEnumBroadcastNameResolvesToItsValue(): void
    {
        $this->assertSame(['order.refunded'], (new LiveProp('bar', new OrderRefunded()))->liveListeners()[0]['events']);
        $this->assertSame(['order.refunded'], (new LiveProp('bar', OrderRefunded::class))->liveListeners()[0]['events']);
    }

    /**
     * Missing event class name throws.
     *
     * @return void
     */
    public function testAnEventClassNameThatDoesNotExistThrows(): void
    {
        $liveProp = new LiveProp('bar', 'App\Events\OrderUpdated', 'orders.1');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The [App\Events\OrderUpdated] event class does not exist.');

        $liveProp->liveListeners();
    }

    /**
     * Event name without a namespace is left untouched.
     *
     * @return void
     */
    public function testAnEventNameWithoutANamespaceIsLeftUntouched(): void
    {
        $liveProp = new LiveProp('bar', ['order.updated', 'OrderUpdated'], 'orders.1');

        $this->assertSame(['order.updated', 'OrderUpdated'], $liveProp->liveListeners()[0]['events']);
    }

    /**
     * Event class name resolves its own channels.
     *
     * @return void
     */
    public function testAnEventClassNameResolvesItsOwnChannels(): void
    {
        $liveProp = new LiveProp('bar', OrderRestored::class);

        $this->assertSame([
            [
                'channel' => ['name' => 'orders', 'type' => 'private'],
                'events' => [OrderRestored::class],
            ],
        ], $liveProp->liveListeners());
    }

    /**
     * Payload-built channels throw for class names.
     *
     * @return void
     */
    public function testAnEventClassNameThatBuildsItsChannelsFromThePayloadThrows(): void
    {
        $liveProp = new LiveProp('bar', OrderUpdated::class);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Unable to resolve the channels for the [' . OrderUpdated::class . '] event because it builds them from its payload.');

        $liveProp->liveListeners();
    }

    /**
     * Untyped payload channels throw for class names.
     *
     * @return void
     */
    public function testAnEventClassNameWithAnUntypedPayloadThrows(): void
    {
        $liveProp = new LiveProp('bar', OrderNoted::class);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Unable to resolve the channels for the [' . OrderNoted::class . '] event because it builds them from its payload.');

        $liveProp->liveListeners();
    }

    /**
     * Channels keyed by connection resolve the default connection.
     *
     * @return void
     */
    public function testChannelsKeyedByConnectionAreReadForTheDefaultConnection(): void
    {
        Configure::write('Broadcasting.default', 'blazecast');

        $this->assertSame([
            [
                'channel' => ['name' => 'orders.1', 'type' => 'private'],
                'events' => [OrderBroadcastPerConnection::class],
            ],
        ], (new LiveProp('bar', new OrderBroadcastPerConnection()))->liveListeners());
    }

    /**
     * Missing default connection key throws.
     *
     * @return void
     */
    public function testChannelsKeyedByConnectionWithoutTheDefaultConnectionThrow(): void
    {
        Configure::write('Broadcasting.default', 'ably');

        $liveProp = new LiveProp('bar', new OrderBroadcastPerConnection());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The [' . OrderBroadcastPerConnection::class . '] event keys its channels by connection, but has none for the default [ably] connection.');

        $liveProp->liveListeners();
    }

    /**
     * Event name without a channel throws.
     *
     * @return void
     */
    public function testABroadcastNameWithoutAChannelThrows(): void
    {
        $liveProp = new LiveProp('bar', 'order.updated');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Unable to resolve the channels for the [order.updated] event because it was given as a string.');

        $liveProp->liveListeners();
    }

    /**
     * Event without channels throws.
     *
     * @return void
     */
    public function testAnEventWithoutChannelsThrows(): void
    {
        $liveProp = new LiveProp('bar', new OrderWithoutChannels());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The [' . OrderWithoutChannels::class . '] event does not define a [broadcastOn] method.');

        $liveProp->liveListeners();
    }

    /**
     * Event broadcasting on no channels throws.
     *
     * @return void
     */
    public function testAnEventThatBroadcastsOnNoChannelsThrows(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The [' . OrderWithEmptyChannels::class . '] event does not broadcast on any channels.');

        (new LiveProp('bar', new OrderWithEmptyChannels()))->liveListeners();
    }

    /**
     * Live prop without events throws.
     *
     * @return void
     */
    public function testALivePropWithoutEventsThrows(): void
    {
        $liveProp = new LiveProp('bar');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A live property must listen for at least one event.');

        $liveProp->liveListeners();
    }

    /**
     * Throttle is null by default.
     *
     * @return void
     */
    public function testTheThrottleIsNullByDefault(): void
    {
        $liveProp = new LiveProp('bar', new OrderUpdated());

        $this->assertNull($liveProp->liveThrottle());
    }

    /**
     * Throttle can be set.
     *
     * @return void
     */
    public function testCanSetTheThrottle(): void
    {
        $liveProp = Inertia::live('bar', on: new OrderUpdated(), throttle: 5000);

        $this->assertSame(5000, $liveProp->liveThrottle());
    }

    /**
     * Unrelated merge and live props render together.
     *
     * @return void
     */
    public function testUnrelatedMergeAndLivePropsCanRenderTogether(): void
    {
        $page = $this->renderPage([
            'orders' => Inertia::merge(['bar']),
            'metrics' => Inertia::live(fn(): array => ['count' => 1], on: 'order.created', channel: 'metrics'),
        ]);

        $this->assertSame(['bar'], $page['props']['orders']);
        $this->assertSame(['count' => 1], $page['props']['metrics']);
        $this->assertSame(['orders'], $page['mergeProps']);
        $this->assertArrayHasKey('metrics', $page['liveProps']);
    }

    /**
     * Live can be called more than once.
     *
     * @return void
     */
    public function testLiveCanBeCalledMoreThanOnce(): void
    {
        $prop = (new LiveProp('bar', new OrderUpdated()))->live(on: new OrderShipped());

        $this->assertSame([
            [
                'channel' => ['name' => 'orders.1', 'type' => 'private'],
                'events' => [OrderUpdated::class],
            ],
            [
                'channel' => ['name' => 'stats', 'type' => 'public'],
                'events' => [OrderShipped::class],
            ],
            [
                'channel' => ['name' => 'room.1', 'type' => 'presence'],
                'events' => [OrderShipped::class],
            ],
        ], $prop->liveListeners());
    }

    /**
     * Explicit channel does not leak into later declarations.
     *
     * @return void
     */
    public function testAnExplicitChannelDoesNotLeakIntoALaterDeclaration(): void
    {
        $prop = (new LiveProp('bar', new OrderUpdated(), 'orders.1'))->live(on: new OrderShipped());

        $this->assertSame([
            [
                'channel' => ['name' => 'orders.1', 'type' => 'public'],
                'events' => [OrderUpdated::class],
            ],
            [
                'channel' => ['name' => 'stats', 'type' => 'public'],
                'events' => [OrderShipped::class],
            ],
            [
                'channel' => ['name' => 'room.1', 'type' => 'presence'],
                'events' => [OrderShipped::class],
            ],
        ], $prop->liveListeners());
    }

    /**
     * Later explicit channel does not leak into earlier declarations.
     *
     * @return void
     */
    public function testALaterExplicitChannelDoesNotLeakIntoAnEarlierDeclaration(): void
    {
        $prop = (new LiveProp('bar', new OrderUpdated()))->live(on: new OrderShipped(), channel: 'stats');

        $this->assertSame([
            [
                'channel' => ['name' => 'orders.1', 'type' => 'private'],
                'events' => [OrderUpdated::class],
            ],
            [
                'channel' => ['name' => 'stats', 'type' => 'public'],
                'events' => [OrderShipped::class],
            ],
        ], $prop->liveListeners());
    }

    /**
     * Channel declared without an event contributes nothing.
     *
     * @return void
     */
    public function testAChannelDeclaredWithoutAnEventContributesNothing(): void
    {
        $prop = (new LiveProp('bar', new OrderUpdated()))->live(channel: 'ignored');

        $this->assertSame([
            [
                'channel' => ['name' => 'orders.1', 'type' => 'private'],
                'events' => [OrderUpdated::class],
            ],
        ], $prop->liveListeners());
    }

    /**
     * Broadcast on can mix strings and channel objects.
     *
     * @return void
     */
    public function testBroadcastOnCanMixBareStringsAndChannelObjects(): void
    {
        $liveProp = new LiveProp('bar', new OrderBroadcastOnMixed());

        $this->assertSame([
            [
                'channel' => ['name' => 'orders', 'type' => 'public'],
                'events' => [OrderBroadcastOnMixed::class],
            ],
            [
                'channel' => ['name' => 'secret', 'type' => 'private'],
                'events' => [OrderBroadcastOnMixed::class],
            ],
        ], $liveProp->liveListeners());
    }

    /**
     * Broadcast on can return a broadcastable model.
     *
     * @return void
     */
    public function testBroadcastOnCanReturnABroadcastableModel(): void
    {
        $liveProp = new LiveProp('bar', new OrderBroadcastOnModel());

        $this->assertSame([
            [
                'channel' => ['name' => 'orders.9', 'type' => 'public'],
                'events' => [OrderBroadcastOnModel::class],
            ],
        ], $liveProp->liveListeners());
    }

    /**
     * Rescued live prop does not re-emit its listeners.
     *
     * @return void
     */
    public function testARescuedLivePropDoesNotReEmitItsListeners(): void
    {
        $page = $this->renderPage([
            'orders' => Inertia::defer(fn(): never => throw new RuntimeException('boom'), rescue: true)->live(on: new OrderCreated()),
        ], [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'orders',
        ]);

        $this->assertContains('orders', $page['rescuedProps']);
        $this->assertArrayNotHasKey('orders', $page['liveProps'] ?? []);
    }

    /**
     * Rescued live prop announces its listeners on the initial load.
     *
     * @return void
     */
    public function testALivePropThatIsRescuedStillAnnouncesItsListenersOnTheInitialLoad(): void
    {
        $page = $this->renderPage([
            'orders' => Inertia::defer(fn(): never => throw new RuntimeException('boom'), rescue: true)->live(on: new OrderCreated()),
        ]);

        $this->assertArrayHasKey('orders', $page['liveProps']);
    }

    /**
     * Live manifest is serialized into the page.
     *
     * @return void
     */
    public function testTheLiveManifestIsSerializedIntoThePage(): void
    {
        $page = $this->renderPage([
            'order' => Inertia::live(fn(): string => 'bar', on: new OrderUpdated()),
        ]);

        $this->assertSame('bar', $page['props']['order']);

        $this->assertSame([
            'order' => [
                'listeners' => [
                    [
                        'channel' => ['name' => 'orders.1', 'type' => 'private'],
                        'events' => [OrderUpdated::class],
                    ],
                ],
            ],
        ], $page['liveProps']);
        $this->assertArrayNotHasKey('throttle', $page['liveProps']['order']);
    }

    /**
     * Live manifest serializes a set throttle.
     *
     * @return void
     */
    public function testTheLiveManifestSerializesASetThrottle(): void
    {
        $page = $this->renderPage([
            'order' => Inertia::live(fn(): string => 'bar', on: new OrderUpdated(), throttle: 500),
        ]);

        $this->assertSame([
            'listeners' => [
                [
                    'channel' => ['name' => 'orders.1', 'type' => 'private'],
                    'events' => [OrderUpdated::class],
                ],
            ],
            'throttle' => 500,
        ], $page['liveProps']['order']);
    }

    /**
     * Live props key is omitted when no props are live.
     *
     * @return void
     */
    public function testTheLivePropsKeyIsOmittedWhenNoPropsAreLive(): void
    {
        $page = $this->renderPage(['order' => 'bar']);

        $this->assertArrayNotHasKey('liveProps', $page);
    }

    /**
     * Live prop returned from a closure is unwrapped.
     *
     * @return void
     */
    public function testALivePropReturnedFromAClosureIsUnwrapped(): void
    {
        $page = $this->renderPage([
            'order' => fn() => Inertia::live('bar', on: new OrderUpdated()),
        ]);

        $this->assertSame('bar', $page['props']['order']);
        $this->assertArrayHasKey('order', $page['liveProps']);
    }

    /**
     * Deferred props are live on the initial load.
     *
     * @return void
     */
    public function testDeferredPropsAreLiveOnTheInitialLoad(): void
    {
        $page = $this->renderPage([
            'orders' => Inertia::defer(fn(): array => ['bar'])->live(on: new OrderCreated()),
        ]);

        $this->assertArrayNotHasKey('orders', $page['props']);
        $this->assertSame(['default' => ['orders']], $page['deferredProps']);

        $this->assertSame([
            'orders' => [
                'listeners' => [
                    [
                        'channel' => ['name' => 'orders', 'type' => 'public'],
                        'events' => ['order.created'],
                    ],
                ],
            ],
        ], $page['liveProps']);
    }

    /**
     * Optional props are live on the initial load.
     *
     * @return void
     */
    public function testOptionalPropsAreLiveOnTheInitialLoad(): void
    {
        $page = $this->renderPage([
            'order' => Inertia::optional(fn(): string => 'bar')->live(on: new OrderUpdated()),
        ]);

        $this->assertArrayNotHasKey('order', $page['props']);
        $this->assertArrayHasKey('order', $page['liveProps']);
    }

    /**
     * Always props are live on the initial load.
     *
     * @return void
     */
    public function testAlwaysPropsAreLiveOnTheInitialLoad(): void
    {
        $page = $this->renderPage([
            'orders' => Inertia::always(fn(): array => ['bar'])->live(on: new OrderCreated()),
        ]);

        $this->assertSame(['bar'], $page['props']['orders']);
        $this->assertArrayHasKey('orders', $page['liveProps']);
    }

    /**
     * Deferred live props can append without merging.
     *
     * @return void
     */
    public function testDeferredLivePropsCanStillAppendWithoutMerging(): void
    {
        $page = $this->renderPage([
            'orders' => Inertia::defer(fn(): array => ['items' => ['bar']])->live(on: new OrderCreated())->append('items'),
        ]);

        $this->assertArrayNotHasKey('orders', $page['props']);
        $this->assertArrayHasKey('orders', $page['liveProps']);
    }

    /**
     * Once props the client already loaded are still live.
     *
     * @return void
     */
    public function testOncePropsTheClientAlreadyLoadedAreStillLive(): void
    {
        $page = $this->renderPage(
            ['order' => Inertia::once(fn(): string => 'bar')->live(on: new OrderUpdated())],
            ['X-Inertia' => 'true', 'X-Inertia-Except-Once-Props' => 'order'],
        );

        $this->assertArrayNotHasKey('order', $page['props']);
        $this->assertArrayHasKey('order', $page['liveProps']);
    }

    /**
     * Live manifest is serialized on partial requests.
     *
     * @return void
     */
    public function testTheLiveManifestIsSerializedOnPartialRequests(): void
    {
        $page = $this->renderPage([
            'order' => Inertia::live(fn(): string => 'bar', on: new OrderUpdated()),
            'metrics' => Inertia::live(fn(): string => 'baz', on: new OrderShipped()),
        ], [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'order',
        ]);

        $this->assertSame(['order' => 'bar'], $page['props']);
        $this->assertSame(['order'], array_keys($page['liveProps']));
    }

    /**
     * Live always props keep metadata on unrelated partial requests.
     *
     * @return void
     */
    public function testLiveAlwaysPropsKeepMetadataOnUnrelatedPartialRequests(): void
    {
        $page = $this->renderPage([
            'order' => Inertia::always(fn(): string => 'bar')->live(on: new OrderUpdated(2)),
            'metrics' => Inertia::live(fn(): string => 'baz', on: new OrderShipped()),
            'status' => Inertia::live(fn(): string => 'ready', on: new OrderCreated()),
        ], [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'metrics',
        ]);

        $this->assertSame(['order' => 'bar', 'metrics' => 'baz'], $page['props']);
        $this->assertArrayHasKey('order', $page['liveProps']);
        $this->assertSame([['channel' => ['name' => 'orders.2', 'type' => 'private'], 'events' => [OrderUpdated::class]]], $page['liveProps']['order']['listeners']);
        $this->assertArrayHasKey('metrics', $page['liveProps']);
        $this->assertArrayNotHasKey('status', $page['liveProps']);
    }

    /**
     * Live props under an always parent keep metadata on unrelated partial requests.
     *
     * @return void
     */
    public function testLivePropsUnderAnAlwaysParentKeepMetadataOnUnrelatedPartialRequests(): void
    {
        $page = $this->renderPage([
            'order' => Inertia::always(fn(): array => ['total' => Inertia::live(fn(): int => 100, on: new OrderUpdated(2))]),
            'metrics' => Inertia::live(fn(): string => 'baz', on: new OrderShipped()),
        ], [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Data' => 'metrics',
        ]);

        $this->assertSame(['order' => ['total' => 100], 'metrics' => 'baz'], $page['props']);
        $this->assertArrayHasKey('order.total', $page['liveProps']);
        $this->assertSame([['channel' => ['name' => 'orders.2', 'type' => 'private'], 'events' => [OrderUpdated::class]]], $page['liveProps']['order.total']['listeners']);
    }

    /**
     * Live props under an always parent keep metadata when excepted.
     *
     * @return void
     */
    public function testLivePropsUnderAnAlwaysParentKeepMetadataWhenExcepted(): void
    {
        $page = $this->renderPage([
            'order' => Inertia::always(fn(): array => ['total' => Inertia::live(fn(): int => 100, on: new OrderUpdated(3))]),
        ], [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'User/Edit',
            'X-Inertia-Partial-Except' => 'order',
        ]);

        $this->assertSame(['order' => ['total' => 100]], $page['props']);
        $this->assertArrayHasKey('order.total', $page['liveProps']);
    }

    /**
     * Nested live props are keyed by their dot path.
     *
     * @return void
     */
    public function testNestedLivePropsAreKeyedByTheirDotPath(): void
    {
        $page = $this->renderPage([
            'order' => ['total' => Inertia::live(fn(): int => 100, on: new OrderUpdated())],
        ]);

        $this->assertSame(['order' => ['total' => 100]], $page['props']);
        $this->assertSame(['order.total'], array_keys($page['liveProps']));
    }
}
