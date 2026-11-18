<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Closure;
use Crustum\InertiaCakephp\Support\Header;

/**
 * Scroll prop.
 *
 * Paginated property merged during partial reloads.
 *
 * @template T
 */
class ScrollProp implements Deferrable, Mergeable
{
    use DefersPropsTrait;
    use MergesPropsTrait;
    use ResolvesCallablesTrait;

    /**
     * The property value.
     *
     * @var mixed
     */
    protected mixed $value;

    /**
     * The resolved property value.
     *
     * @var mixed
     */
    protected mixed $resolved;

    /**
     * The wrapper key for the data array.
     *
     * @var string
     */
    protected string $wrapper;

    /**
     * The scroll metadata provider.
     *
     * @var \Crustum\InertiaCakephp\Prop\ProvidesScrollMetadata|\Closure|null
     */
    protected ProvidesScrollMetadata|Closure|null $metadata;

    /**
     * Create a new scroll property instance.
     *
     * @param mixed $value Property value
     * @param string $wrapper Wrapper key
     * @param \Crustum\InertiaCakephp\Prop\ProvidesScrollMetadata|callable|null $metadata Metadata provider
     */
    public function __construct(mixed $value, string $wrapper = 'data', ProvidesScrollMetadata|callable|null $metadata = null)
    {
        $this->merge = true;
        $this->value = $value;
        $this->wrapper = $wrapper;
        $this->metadata = $metadata instanceof Closure || $metadata === null || $metadata instanceof ProvidesScrollMetadata
            ? $metadata
            : Closure::fromCallable($metadata);
    }

    /**
     * Configure the merge strategy based on the infinite scroll merge intent header.
     *
     * @param \Cake\Http\ServerRequest|null $request Current request
     * @return static
     */
    public function configureMergeIntent(?ServerRequest $request = null): static
    {
        $request ??= Router::getRequest() ?? new ServerRequest();

        return $request->getHeaderLine(Header::INFINITE_SCROLL_MERGE_INTENT) === 'prepend'
            ? $this->prepend($this->wrapper)
            : $this->append($this->wrapper);
    }

    /**
     * Resolve the scroll metadata provider.
     *
     * @return \Crustum\InertiaCakephp\Prop\ProvidesScrollMetadata
     */
    protected function resolveMetadataProvider(): ProvidesScrollMetadata
    {
        if ($this->metadata instanceof ProvidesScrollMetadata) {
            return $this->metadata;
        }

        $value = $this();

        if (!$this->metadata instanceof Closure) {
            return ScrollMetadata::fromPaginated($value);
        }

        return call_user_func($this->metadata, $value);
    }

    /**
     * Get the pagination meta information.
     *
     * @return array{pageName: string, previousPage: int|string|null, nextPage: int|string|null, currentPage: int|string|null}
     */
    public function metadata(): array
    {
        $metadataProvider = $this->resolveMetadataProvider();

        return [
            'pageName' => $metadataProvider->getPageName(),
            'previousPage' => $metadataProvider->getPreviousPage(),
            'nextPage' => $metadataProvider->getNextPage(),
            'currentPage' => $metadataProvider->getCurrentPage(),
        ];
    }

    /**
     * Resolve the property value.
     *
     * @return mixed
     */
    public function __invoke(): mixed
    {
        if (isset($this->resolved)) {
            return $this->resolved;
        }

        return $this->resolved = $this->resolveCallable($this->value);
    }
}
