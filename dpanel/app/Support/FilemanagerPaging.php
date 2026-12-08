<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Which page of a folder the file manager shows, and in what order.
 *
 * The choice travels in the query string of every file manager request, so
 * the redirect after an action lands on the page the user was looking at.
 */
final class FilemanagerPaging
{
    public const SIZES = [100, 250, 500, 1000];

    private const SORTS = ['name', 'type', 'size', 'modified'];

    private function __construct(
        public readonly int $page,
        public readonly int $perPage,
        public readonly string $sort,
        public readonly bool $descending,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $size = (int) self::text($request, 'list_size');
        $sort = self::text($request, 'list_sort');

        return new self(
            max(1, (int) self::text($request, 'list_page')),
            in_array($size, self::SIZES, true) ? $size : self::SIZES[0],
            in_array($sort, self::SORTS, true) ? $sort : self::SORTS[0],
            self::text($request, 'list_dir') === 'desc',
        );
    }

    /** @return array{page:int,per_page:int,sort:string,descending:bool} */
    public function toApi(): array
    {
        return [
            'page' => $this->page,
            'per_page' => $this->perPage,
            'sort' => $this->sort,
            'descending' => $this->descending,
        ];
    }

    /** Query parameters for a redirect; defaults are left out. @return array<string, int|string> */
    public function toQuery(): array
    {
        return array_filter([
            'list_page' => $this->page > 1 ? $this->page : null,
            'list_size' => $this->perPage !== self::SIZES[0] ? $this->perPage : null,
            'list_sort' => $this->sort !== self::SORTS[0] ? $this->sort : null,
            'list_dir' => $this->descending ? 'desc' : null,
        ]);
    }

    private static function text(Request $request, string $key): string
    {
        $value = $request->query($key, '');

        return is_string($value) ? $value : '';
    }
}
