<?php

namespace App\Console\Commands;

use App\Models\Inspection;
use App\Support\PlanEnhancer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Builds the sharpened app copy (and focus box) for floor plans uploaded
 * before plan sharpening existed. Safe to run again: it always starts from
 * the normal 600x800 layout, never from a previous sharpened copy.
 */
class EnhanceLayouts extends Command
{
    protected $signature = 'layouts:enhance {--id=* : Only these inspection ids} {--missing : Skip inspections that already have a sharpened copy}';

    protected $description = 'Create the sharpened floor plan copy used by the inspector app';

    public function handle(PlanEnhancer $enhancer): int
    {
        $disk = Storage::disk('public');
        $query = Inspection::query()->whereNotNull('layout_img');
        if ($ids = $this->option('id')) {
            $query->whereIn('id', $ids);
        }

        $done = 0;
        foreach ($query->get() as $inspection) {
            $hdPath = Inspection::hdLayoutPath($inspection->layout_img);
            if ($this->option('missing') && $disk->exists($hdPath)) {
                continue;
            }
            if (! $disk->exists($inspection->layout_img)) {
                $this->warn("#{$inspection->id}: layout file missing, skipped");
                continue;
            }

            $result = $enhancer->enhance($disk->get($inspection->layout_img));
            if (! $result) {
                $this->warn("#{$inspection->id}: not a readable image, skipped");
                continue;
            }

            $disk->put($hdPath, $result['jpeg']);
            $inspection->layout_focus = $result['focus'];
            $inspection->saveQuietly();
            $done++;
            $this->line("#{$inspection->id} {$inspection->title}: {$result['width']}x{$result['height']}");
        }

        $this->info("Sharpened {$done} plan(s).");

        return self::SUCCESS;
    }
}
