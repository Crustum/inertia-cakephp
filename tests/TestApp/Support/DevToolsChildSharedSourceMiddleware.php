<?php
declare(strict_types=1);

namespace TestApp\Support;

use Cake\Http\ServerRequest;

/**
 * Child middleware with a shared key stub.
 */
class DevToolsChildSharedSourceMiddleware extends DevToolsParentSharedSourceMiddleware
{
    /**
     * Padding property so share method lines differ from the parent.
     *
     * @var string
     */
    protected string $padding = 'padding';

    /**
     * Another padding property.
     *
     * @var string
     */
    protected string $morePadding = 'padding';

    /**
     * Define the props that are shared by default.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<string, mixed>
     */
    public function share(ServerRequest $request): array
    {
        return [
            ...parent::share($request),
            'child_shared' => 'child',
        ];
    }
}
