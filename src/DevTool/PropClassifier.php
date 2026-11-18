<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool;

use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\DevTool\Data\PropType;
use Crustum\InertiaCakephp\Prop\AlwaysProp;
use Crustum\InertiaCakephp\Prop\DeferProp;
use Crustum\InertiaCakephp\Prop\Deferrable;
use Crustum\InertiaCakephp\Prop\Mergeable;
use Crustum\InertiaCakephp\Prop\MergeProp;
use Crustum\InertiaCakephp\Prop\Onceable;
use Crustum\InertiaCakephp\Prop\OnceProp;
use Crustum\InertiaCakephp\Prop\OptionalProp;
use Crustum\InertiaCakephp\Prop\ScrollProp;
use Crustum\InertiaCakephp\Prop\SupportsLiveUpdates;
use Crustum\InertiaCakephp\Support\Header;

/**
 * Prop classifier.
 *
 * Maps prop wrapper instances to the stable metadata the extension renders.
 */
class PropClassifier
{
    /**
     * Classify a resolved prop.
     *
     * @param string $path Prop path
     * @param mixed $prop Prop
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array{inertiaType: ?\Crustum\InertiaCakephp\DevTool\Data\PropType, deferGroup: ?string, reset: bool, once: bool, live: bool, mergeDirection: ?string, deepMerge: bool}
     */
    public function classifyResolved(string $path, mixed $prop, ServerRequest $request): array
    {
        $isDeferredDelivery = $prop instanceof DeferProp && $this->isDeferredRequest($request);

        return [
            'inertiaType' => $this->classifyInertiaWrapper($prop, $isDeferredDelivery),
            'deferGroup' => $this->deferGroup($prop, $isDeferredDelivery),
            'reset' => in_array($path, $this->parseDevToolHeader($request, Header::RESET), true),
            'once' => $prop instanceof Onceable && $prop->shouldResolveOnce(),
            'live' => $prop instanceof SupportsLiveUpdates && $prop->isLive(),
            'mergeDirection' => $this->mergeDirection($prop),
            'deepMerge' => $this->isDeepMerge($prop),
        ];
    }

    /**
     * Determine if the request is a deferred follow-up.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return bool
     */
    protected function isDeferredRequest(ServerRequest $request): bool
    {
        return $request->getHeaderLine(DevToolHeader::DEVTOOLS_DEFERRED) !== '';
    }

    /**
     * Resolve the defer group.
     *
     * @param mixed $prop Prop
     * @param bool $isDeferredDelivery Deferred delivery
     * @return string|null
     */
    protected function deferGroup(mixed $prop, bool $isDeferredDelivery): ?string
    {
        if (!$prop instanceof Deferrable || !$prop->shouldDefer()) {
            return null;
        }

        if ($prop instanceof DeferProp && !$isDeferredDelivery) {
            return null;
        }

        return $prop->group();
    }

    /**
     * Determine if the prop is a deep merge.
     *
     * @param mixed $prop Prop
     * @return bool
     */
    protected function isDeepMerge(mixed $prop): bool
    {
        if (!$prop instanceof Mergeable || !$prop->shouldMerge()) {
            return false;
        }

        return $prop->shouldDeepMerge() || count($prop->matchesOn()) > 0;
    }

    /**
     * Resolve the merge direction.
     *
     * @param mixed $prop Prop
     * @return string|null
     */
    protected function mergeDirection(mixed $prop): ?string
    {
        if (!$prop instanceof Mergeable || !$prop->shouldMerge()) {
            return null;
        }

        $prependsNested = count($prop->prependsAtPaths()) > 0;
        $appendsNested = count($prop->appendsAtPaths()) > 0;

        if ($prop->prependsAtRoot() || ($prependsNested && !$appendsNested)) {
            return 'prepend';
        }

        return 'append';
    }

    /**
     * Classify a prop wrapper instance.
     *
     * @param mixed $prop Prop
     * @param bool $isDeferredDelivery Deferred delivery
     * @return \Crustum\InertiaCakephp\DevTool\Data\PropType|null
     */
    protected function classifyInertiaWrapper(mixed $prop, bool $isDeferredDelivery): ?PropType
    {
        return match (true) {
            $prop instanceof AlwaysProp => PropType::Always,
            $prop instanceof DeferProp => $isDeferredDelivery ? PropType::Defer : null,
            $prop instanceof OptionalProp => PropType::Optional,
            $prop instanceof MergeProp => PropType::Merge,
            $prop instanceof ScrollProp => PropType::Scroll,
            $prop instanceof OnceProp => PropType::Once,
            default => null,
        };
    }

    /**
     * Parse a devtools header as a comma list.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param string $key Header name
     * @return array<int, string>
     */
    protected function parseDevToolHeader(ServerRequest $request, string $key): array
    {
        return array_values(array_filter(array_map(
            trim(...),
            explode(',', $request->getHeaderLine($key)),
        )));
    }
}
