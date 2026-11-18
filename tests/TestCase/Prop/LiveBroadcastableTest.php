<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Prop;

use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use TestApp\Support\Live\OrderBroadcastable;

/**
 * Live prop with Cake-native broadcastable events.
 *
 * Adaptation coverage: events implementing BroadcastableInterface resolve
 * name and channels from the interface instead of duck-typed methods.
 */
class LiveBroadcastableTest extends InertiaTestCase
{
    /**
     * BroadcastableInterface supplies the event name and channel.
     *
     * @return void
     */
    public function testBroadcastableInterfaceSuppliesNameAndChannel(): void
    {
        $page = $this->renderPage([
            'order' => $this->inertia->live(fn(): string => 'bar', on: new OrderBroadcastable()),
        ]);

        $this->assertSame('bar', $page['props']['order']);
        $this->assertSame([
            'order' => [
                'listeners' => [
                    [
                        'channel' => ['name' => 'orders.5', 'type' => 'private'],
                        'events' => ['order.broadcastable'],
                    ],
                ],
            ],
        ], $page['liveProps']);
    }
}
