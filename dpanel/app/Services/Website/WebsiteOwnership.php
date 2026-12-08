<?php

namespace App\Services\Website;

use App\Models\Website;
use Illuminate\Support\Facades\DB;

/** Who a website belongs to. Its subdomains and aliases always go with it. */
class WebsiteOwnership
{
    /** @return list<string> the website and everything below it */
    public function family(Website $website): array
    {
        $ids = $frontier = [(string) $website->id];
        while ($frontier !== []) {
            $children = Website::query()->whereIn('parent_id', $frontier)->pluck('id')->map(fn ($id): string => (string) $id)->all();
            $frontier = array_values(array_diff($children, $ids));
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }

    /** @return list<string> the IDs that changed */
    public function assign(Website $website, ?int $userId, ?int $resellerId): array
    {
        return DB::transaction(function () use ($website, $userId, $resellerId): array {
            $ids = $this->family($website);
            Website::query()->whereIn('id', $ids)->update(['assigned_user_id' => $userId, 'assigned_reseller_id' => $resellerId, 'updated_at' => now()]);

            return $ids;
        });
    }
}
