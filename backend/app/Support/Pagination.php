<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Shared list conventions for admin endpoints:
 *   ?page=1&page_size=20&q=term
 * Response: { "data": [...], "meta": { "page", "page_size", "total", "last_page" } }
 */
class Pagination
{
    public const DEFAULT_PAGE_SIZE = 20;

    public const MAX_PAGE_SIZE = 100;

    /** Validation rules for controllers: $request->validate(Pagination::rules() + [...]). */
    public static function rules(): array
    {
        return [
            'page' => 'sometimes|integer|min:1',
            'page_size' => 'sometimes|integer|min:1|max:'.self::MAX_PAGE_SIZE,
            'q' => 'sometimes|nullable|string|max:100',
        ];
    }

    public static function paginate(Builder $query, array $params, ?callable $map = null): array
    {
        $paginator = $query->paginate(
            perPage: (int) ($params['page_size'] ?? self::DEFAULT_PAGE_SIZE),
            page: (int) ($params['page'] ?? 1),
        );

        $items = $paginator->getCollection();

        return [
            'data' => ($map ? $items->map($map) : $items)->values(),
            'meta' => [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    /** "%term%" for a LIKE search, or null when the term is empty. */
    public static function likeTerm(?string $q): ?string
    {
        $q = trim((string) $q);

        return $q === '' ? null : "%{$q}%";
    }
}
