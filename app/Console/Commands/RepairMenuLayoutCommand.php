<?php

namespace App\Console\Commands;

use App\Services\System\AdminNavigationData;
use App\Support\SiteDataCache;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RepairMenuLayoutCommand extends Command
{
    protected $signature = 'zjmf:repair-menu-layout {--id=* : Reviewed root menu IDs} {--apply}';
    protected $description = 'Preview old menu layouts or repair selected roots after review';

    public function handle(AdminNavigationData $navigation): int
    {
        if (!$this->option('apply')) {
            $this->table(['ID', 'Name', 'URL', 'Current', 'Suggested'], $navigation->layoutReview());
            return self::SUCCESS;
        }
        $ids = array_unique($this->option('id'));
        if (!$ids) {
            $this->error('Specify reviewed menu IDs with --id.');
            return self::INVALID;
        }
        $result = DB::transaction(function () use ($navigation, $ids): int {
            $converted = array_filter($navigation->layoutReview(true), static fn ($row) => $row['current'] !== null);
            $review = array_column($converted, 'suggested', 'id');
            if (array_diff($ids, array_keys($review))) {
                $this->error('Review the current menu list before applying changes.');
                return self::INVALID;
            }
            foreach ($ids as $id) {
                $row = DB::table('auth_rule')->where('id', $id);
                $metadata = json_decode($row->value('navigation'), false, 512, JSON_THROW_ON_ERROR);
                unset($metadata->legacy_layout_review);
                $metadata->presentation = $review[$id];
                $row->update(['navigation' => json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            }
            return self::SUCCESS;
        });
        if ($result === self::SUCCESS) {
            app(SiteDataCache::class)->clear();
            $this->info('Updated menus: '.count($ids));
        }
        return $result;
    }
}
