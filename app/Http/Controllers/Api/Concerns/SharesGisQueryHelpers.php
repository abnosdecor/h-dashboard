<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Http\Requests\UnitScopedRequest;

/**
 * Bbox + cache-key helpers shared by core's GisController and module-owned GIS
 * endpoints (e.g. the hardware layer). Expects `$this->cache`
 * (CacheInvalidationServiceInterface).
 */
trait SharesGisQueryHelpers
{
    /**
     * Bbox filter for queries with prefixed/aliased columns (JOINs) — Issue #404.
     *
     * @template TQuery of \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    protected function applyBboxAliased($query, UnitScopedRequest $request)
    {
        $box = $request->bboxOrNull();

        if ($box === null) {
            return $query;
        }

        $query->whereBetween('units.lat', [$box['minLat'], $box['maxLat']])
            ->whereBetween('units.lng', [$box['minLon'], $box['maxLon']]);

        return $query;
    }

    /**
     * Build a normalized bbox string for cache keys (4 decimal places ≈ 11m precision).
     * Fixes Issue #456: GIS bbox rounding caused incorrect map data display.
     */
    protected function normalizedBbox(UnitScopedRequest $request): string
    {
        $box = $request->bboxOrNull();

        if ($box === null) {
            return 'all';
        }

        return implode(',', [
            round($box['minLon'], 4),
            round($box['minLat'], 4),
            round($box['maxLon'], 4),
            round($box['maxLat'], 4),
        ]);
    }

    /**
     * Build a cache key for GIS endpoints via the unified service.
     * Uses the shared 'gis' namespace (incremented on hardware/person changes)
     * and includes the endpoint in extra data for per-endpoint separation.
     * Sorts accessibleIds to ensure consistent cache keys regardless of DB result order.
     */
    /**
     * @param  array<int, int|string>  $accessibleIds
     * @param  array<string, mixed>  $extra
     */
    protected function gisCacheKey(string $endpoint, array $accessibleIds, string $bbox, array $extra = []): string
    {
        $idStrings = array_map('strval', $accessibleIds);
        sort($idStrings, SORT_STRING);
        $scopeHash = md5(implode(',', $idStrings));
        $extra = array_merge(['endpoint' => $endpoint], $extra);
        $extraHash = md5(serialize($extra));

        return $this->cache->cacheKey('gis', $scopeHash, "{$bbox}:{$extraHash}");
    }
}
