<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Validation;

use Cake\Controller\Attribute\Enum\RequestToDtoSource;
use Cake\Http\ServerRequest;

/**
 * Request data extraction by source.
 *
 * Mirrors the core request source selection so the validating attribute and the
 * factory contract branch read identical input without coupling to the core
 * attribute internals.
 */
class RequestParser
{
    /**
     * Extract validatable data from the request.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Controller\Attribute\Enum\RequestToDtoSource $source Data source
     * @return array<string, mixed> Request data
     */
    public static function extract(ServerRequest $request, RequestToDtoSource $source): array
    {
        return match ($source) {
            RequestToDtoSource::Body => (array)$request->getData(),
            RequestToDtoSource::Query => $request->getQueryParams(),
            RequestToDtoSource::Request => array_merge(
                $request->getQueryParams(),
                (array)$request->getData(),
            ),
            RequestToDtoSource::Auto => self::extractAuto($request),
        };
    }

    /**
     * Auto-detect the data source from the request method.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<string, mixed> Request data
     */
    protected static function extractAuto(ServerRequest $request): array
    {
        if ($request->is(['get', 'head'])) {
            return $request->getQueryParams();
        }

        $data = (array)$request->getData();

        if ($data !== []) {
            return $data;
        }

        return $request->getQueryParams();
    }
}
