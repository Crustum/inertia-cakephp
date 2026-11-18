<?php
declare(strict_types=1);

namespace TestApp\Support;

use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\DevTool\Data\IncomingEntry;
use Crustum\InertiaCakephp\DevTool\IncomingEntryBuilder;
use RuntimeException;

/**
 * Throwing entry builder stub.
 */
class ThrowingIncomingEntryBuilder extends IncomingEntryBuilder
{
    /**
     * Build an entry.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Response
     * @param string $id Entry id
     * @param string|null $batchId Batch id
     * @param bool $isPrefetch Prefetch
     * @param array<string, mixed>|null $payload Collector payload
     * @param int|null $startTime Start time
     * @return \Crustum\InertiaCakephp\DevTool\Data\IncomingEntry
     */
    public function build(
        ServerRequest $request,
        Response $response,
        string $id,
        ?string $batchId,
        bool $isPrefetch,
        ?array $payload = null,
        ?int $startTime = null,
    ): IncomingEntry {
        throw new RuntimeException('builder failure');
    }
}
