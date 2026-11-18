<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool;

use Cake\Core\Configure;
use FilesystemIterator;
use InvalidArgumentException;
use Throwable;

/**
 * Entries repository.
 */
class EntriesRepository
{
    /**
     * Index file name.
     *
     * @var string
     */
    protected const INDEX_FILE = '_meta.json';

    /**
     * Last prune file name.
     *
     * @var string
     */
    protected const LAST_PRUNE_FILE = '_last_prune';

    /**
     * Create a new repository instance.
     *
     * @param string $path Storage path
     * @param int $autoPruneHours Auto prune hours
     */
    public function __construct(
        protected string $path,
        protected int $autoPruneHours = 24,
    ) {
    }

    /**
     * Save an entry.
     *
     * @param string $id Entry id
     * @param array<string, mixed> $data Data
     * @return void
     */
    public function save(string $id, array $data): void
    {
        if (!Ulid::isValid($id)) {
            throw new InvalidArgumentException('Invalid Inertia DevTools entry id.');
        }

        $encoded = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $this->ensureDirectory();
        $this->atomicWrite($this->filePath($id), $encoded);
        $this->writeIndexMeta($id, $this->normalizeIndexMeta($data['__meta'] ?? []));
    }

    /**
     * Get an entry.
     *
     * @param string $id Entry id
     * @return array<string, mixed>|null
     */
    public function get(string $id): ?array
    {
        if (!Ulid::isValid($id)) {
            return null;
        }

        $file = $this->filePath($id);

        if (!is_file($file)) {
            return null;
        }

        $decoded = $this->readJsonFile($file);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * All recorded entry metadata, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        /** @var \Cake\Collection\CollectionInterface<string, array<string, mixed>> $collection */
        $collection = collection($this->readIndex());

        return $collection
            ->sortBy(fn(array $meta): string => (string)($meta['id'] ?? ''), SORT_DESC, SORT_STRING)
            ->values()
            ->toList();
    }

    /**
     * Prune entries older than the cutoff.
     *
     * @param int $hours Hours
     * @return void
     */
    public function prune(int $hours): void
    {
        if (!is_dir($this->path)) {
            return;
        }

        $cutoff = microtime(true) - ($hours * 3600);

        /** @var \Cake\Collection\CollectionInterface<string, array<string, mixed>> $collection */
        $collection = collection($this->readIndex());

        $expired = $collection
            ->filter(fn(array $meta): bool => ($meta['utime'] ?? 0) < $cutoff)
            ->keys()
            ->toList();

        $this->deleteEntries($expired);
    }

    /**
     * Enforce the tab limit.
     *
     * @param string $tabUuid Tab UUID
     * @param int $limit Limit
     * @return void
     */
    public function enforceTabLimit(string $tabUuid, int $limit): void
    {
        if ($limit <= 0 || !is_dir($this->path)) {
            return;
        }

        /** @var \Cake\Collection\CollectionInterface<string, array<string, mixed>> $collection */
        $collection = collection($this->readIndex());

        $drop = $collection
            ->filter(fn(array $meta): bool => ($meta['tabUuid'] ?? null) === $tabUuid)
            ->sortBy(fn(array $meta): string => (string)($meta['id'] ?? ''), SORT_DESC, SORT_STRING)
            ->toList();

        $drop = array_slice(array_column($drop, 'id'), $limit);

        $this->deleteEntries($drop);
    }

    /**
     * Prune if due.
     *
     * @return void
     */
    public function pruneIfDue(): void
    {
        $intervalSeconds = (int)Configure::read('InertiaCakephp.devtools.storage.prune_interval', 300);

        if ($intervalSeconds <= 0) {
            $this->prune($this->autoPruneHours);

            return;
        }

        $this->ensureDirectory();

        $lastPrunedAt = $this->readLastPrunedAt();

        if ($lastPrunedAt !== null && (time() - $lastPrunedAt) < $intervalSeconds) {
            return;
        }

        $this->prune($this->autoPruneHours);
        $this->writeLastPrunedAt(time());
    }

    /**
     * Ensure the storage directory exists.
     *
     * @return void
     */
    protected function ensureDirectory(): void
    {
        if (!is_dir($this->path)) {
            mkdir($this->path, 0700, true);
        }

        $gitignore = $this->path . DIRECTORY_SEPARATOR . '.gitignore';

        if (!is_file($gitignore)) {
            file_put_contents($gitignore, "*\n");
        }
    }

    /**
     * Write a file atomically.
     *
     * @param string $file File path
     * @param string $contents Contents
     * @return void
     */
    protected function atomicWrite(string $file, string $contents): void
    {
        $tmp = $file . '.' . bin2hex(random_bytes(8)) . '.tmp';
        file_put_contents($tmp, $contents, LOCK_EX);
        rename($tmp, $file);
    }

    /**
     * Get the entry file path.
     *
     * @param string $id Entry id
     * @return string
     */
    protected function filePath(string $id): string
    {
        return $this->path . DIRECTORY_SEPARATOR . $id . '.json';
    }

    /**
     * Determine if an entry id is valid.
     *
     * @param string $id Entry id
     * @return bool
     */
    protected function isValidEntryId(string $id): bool
    {
        return Ulid::isValid($id);
    }

    /**
     * Get the index path.
     *
     * @return string
     */
    protected function indexPath(): string
    {
        return $this->path . DIRECTORY_SEPARATOR . self::INDEX_FILE;
    }

    /**
     * Get the last prune path.
     *
     * @return string
     */
    protected function lastPrunePath(): string
    {
        return $this->path . DIRECTORY_SEPARATOR . self::LAST_PRUNE_FILE;
    }

    /**
     * Normalize entry metadata for the index.
     *
     * @param array<string, mixed> $meta Meta
     * @return array<string, mixed>
     */
    protected function normalizeIndexMeta(array $meta): array
    {
        return array_merge($meta, [
            'id' => (string)($meta['id'] ?? ''),
            'tabUuid' => isset($meta['tabUuid']) && is_string($meta['tabUuid']) && $meta['tabUuid'] !== '' ? $meta['tabUuid'] : null,
            'utime' => isset($meta['utime']) ? (float)$meta['utime'] : microtime(true),
        ]);
    }

    /**
     * Read the index.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function readIndex(): array
    {
        if (!is_file($this->indexPath())) {
            return $this->rebuildIndexFromFiles();
        }

        $decoded = $this->readJsonFile($this->indexPath());

        if (!is_array($decoded)) {
            return $this->rebuildIndexFromFiles();
        }

        /** @var \Cake\Collection\CollectionInterface<string, mixed> $collection */
        $collection = collection($decoded);

        return $collection
            ->filter(fn(mixed $meta): bool => is_array($meta))
            ->map(fn(array $meta): array => $this->normalizeIndexMeta($meta))
            ->toArray();
    }

    /**
     * Rebuild the index from entry files.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function rebuildIndexFromFiles(): array
    {
        $index = $this->metaFromFiles();

        if ($index !== []) {
            $this->mutateIndex(fn(array $current): array => $index);
        }

        return $index;
    }

    /**
     * Build the index map from entry files.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function metaFromFiles(): array
    {
        /** @var \Cake\Collection\CollectionInterface<int, string> $collection */
        $collection = collection($this->jsonFiles());

        /** @var array<string, array<string, mixed>> $index */
        $index = $collection
            ->map(fn(string $file): ?array => $this->readMeta($file))
            ->filter(fn(?array $meta): bool => $meta !== null && (string)($meta['id'] ?? '') !== '')
            ->indexBy(fn(array $meta): string => (string)$meta['id'])
            ->map(fn(array $meta): array => $this->normalizeIndexMeta($meta))
            ->toArray();

        return $index;
    }

    /**
     * Write index metadata.
     *
     * @param string $id Entry id
     * @param array<string, mixed> $meta Meta
     * @return void
     */
    protected function writeIndexMeta(string $id, array $meta): void
    {
        $this->mutateIndex(function (array $index) use ($id, $meta): array {
            $index[$id] = $this->normalizeIndexMeta($meta);

            return $index;
        });
    }

    /**
     * Mutate the index under an exclusive lock.
     *
     * @param callable(array<string, array<string, mixed>>): array<string, array<string, mixed>> $mutator Mutator
     * @return void
     */
    protected function mutateIndex(callable $mutator): void
    {
        $this->ensureDirectory();

        if (!is_writable($this->path)) {
            return;
        }

        $handle = fopen($this->indexPath(), 'c+');

        if ($handle === false) {
            return;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return;
            }

            $contents = stream_get_contents($handle);
            $decoded = is_string($contents) && $contents !== '' ? json_decode($contents, true) : [];
            $index = is_array($decoded) ? $decoded : $this->metaFromFiles();
            $index = $mutator($index);

            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, (string)json_encode($index, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Delete entries.
     *
     * @param array<int, string> $ids Ids
     * @return void
     */
    protected function deleteEntries(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        foreach ($ids as $id) {
            if ($this->isValidEntryId($id) && is_file($this->filePath($id))) {
                unlink($this->filePath($id));
            }
        }

        $this->mutateIndex(function (array $index) use ($ids): array {
            foreach ($ids as $id) {
                unset($index[$id]);
            }

            return $index;
        });
    }

    /**
     * Read entry metadata from a file.
     *
     * @param string $file File path
     * @return array<string, mixed>|null
     */
    protected function readMeta(string $file): ?array
    {
        $decoded = $this->readJsonFile($file);

        if (!is_array($decoded) || !isset($decoded['__meta']) || !is_array($decoded['__meta'])) {
            return null;
        }

        return $decoded['__meta'];
    }

    /**
     * Read the last pruned timestamp.
     *
     * @return int|null
     */
    protected function readLastPrunedAt(): ?int
    {
        $contents = $this->readLockedTextFile($this->lastPrunePath());

        if ($contents === null || !ctype_digit(trim($contents))) {
            return null;
        }

        return (int)trim($contents);
    }

    /**
     * Write the last pruned timestamp.
     *
     * @param int $timestamp Timestamp
     * @return void
     */
    protected function writeLastPrunedAt(int $timestamp): void
    {
        file_put_contents($this->lastPrunePath(), (string)$timestamp, LOCK_EX);
    }

    /**
     * Read a JSON file.
     *
     * @param string $file File path
     * @return array<string, mixed>|null
     */
    protected function readJsonFile(string $file): ?array
    {
        $contents = $this->readLockedTextFile($file);

        if ($contents === null) {
            return null;
        }

        $decoded = json_decode($contents, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Read a text file under a shared lock.
     *
     * @param string $file File path
     * @return string|null
     */
    protected function readLockedTextFile(string $file): ?string
    {
        if (!is_file($file)) {
            return null;
        }

        try {
            if (!is_readable($file)) {
                return null;
            }

            $handle = fopen($file, 'r');

            if ($handle === false) {
                return null;
            }

            try {
                if (!flock($handle, LOCK_SH)) {
                    return null;
                }

                $contents = stream_get_contents($handle);
                flock($handle, LOCK_UN);

                return is_string($contents) ? $contents : null;
            } finally {
                fclose($handle);
            }
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * List entry JSON files.
     *
     * @return iterable<int, string>
     */
    protected function jsonFiles(): iterable
    {
        if (!is_dir($this->path)) {
            return;
        }

        foreach (new FilesystemIterator($this->path, FilesystemIterator::SKIP_DOTS) as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isDir() || $item->getExtension() !== 'json' || $item->getFilename() === self::INDEX_FILE) {
                continue;
            }

            yield $item->getPathname();
        }
    }
}
