<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

use Cake\Http\ServerRequest;

/**
 * Responsable contract.
 */
interface ResponsableInterface
{
    /**
     * Create an HTTP response that represents the object.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return mixed
     */
    public function toResponse(ServerRequest $request): mixed;
}
