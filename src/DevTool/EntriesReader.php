<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool;

use Cake\Http\Exception\NotFoundException;
use Cake\Http\ServerRequest;

/**
 * Devtools entries reader.
 *
 * Plain reader (not a controller): takes a request, returns arrays.
 * Wired into Cake HTTP by `Controller\DevToolEntriesController`.
 */
class EntriesReader
{
    /**
     * Create a new controller instance.
     *
     * @param \Crustum\InertiaCakephp\DevTool\EntriesRepository $repository Repository
     */
    public function __construct(protected EntriesRepository $repository)
    {
    }

    /**
     * List entries.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<int, array<string, mixed>>
     */
    public function index(ServerRequest $request): array
    {
        $component = $request->getQuery('component');
        $include = $this->typeList($request->getQuery('type'));
        $exclude = $this->typeList($request->getQuery('exclude'));
        $offset = max(0, (int)$request->getQuery('offset', 0));
        $limit = $request->getQuery('limit');

        /** @var \Cake\Collection\CollectionInterface<int, array<string, mixed>> $entries */
        $entries = collection($this->repository->all());

        return $entries
            ->when(is_string($component) && $component !== '', fn($entries) => $entries->filter(fn(array $entry): bool => ($entry['component'] ?? null) === $component))
            ->when($include !== [], fn($entries) => $entries->filter(fn(array $entry): bool => in_array($entry['requestType'] ?? null, $include, true)))
            ->when($exclude !== [], fn($entries) => $entries->filter(fn(array $entry): bool => !in_array($entry['requestType'] ?? null, $exclude, true)))
            ->when($offset > 0, fn($entries) => $entries->skip($offset))
            ->when(is_numeric($limit), fn($entries) => $entries->take(max(1, (int)$limit)))
            ->values()
            ->toList();
    }

    /**
     * Show an entry.
     *
     * @param string $id Entry id
     * @return array<string, mixed>
     */
    public function show(string $id): array
    {
        if (!Ulid::isValid($id)) {
            throw new NotFoundException('Not found.');
        }

        $entry = $this->repository->get($id);

        if ($entry === null) {
            throw new NotFoundException('Not found.');
        }

        return $entry;
    }

    /**
     * Parse a comma-separated request-type query value.
     *
     * @param mixed $value Value
     * @return array<int, string>
     */
    protected function typeList(mixed $value): array
    {
        if (!is_string($value) || $value === '') {
            return [];
        }

        return array_values(array_filter(array_map(trim(...), explode(',', $value))));
    }
}
