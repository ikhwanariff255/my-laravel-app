<?php

namespace App\Support;

use App\Models\Inspection;
use GdImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Builds a ZIP of every defect photo of an inspection, each one stamped with
 * its location, defect name and a small plan showing where it is.
 */
class DefectPhotoExport
{
    public function __construct(private DefectPhotoStamper $stamper) {}

    /**
     * @return array{path: string, count: int} temporary ZIP file (caller deletes it)
     */
    public function build(Inspection $inspection): array
    {
        $disk = Storage::disk('public');
        $plan = $this->loadPlan($inspection);
        $focus = $inspection->layout_focus;

        $path = tempnam(sys_get_temp_dir(), 'dphotos');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        $count = 0;
        // Numbered in defect order so the numbers match the report.
        foreach ($inspection->defects()->orderBy('id')->get()->values() as $i => $defect) {
            $photos = array_values(array_filter((array) $defect->img));
            $hasPin = (float) $defect->mark_x > 0 || (float) $defect->mark_y > 0;
            $name = sprintf('%03d', $i + 1).' - '.implode(' - ', array_filter([
                $this->clean($defect->location),
                $this->clean($defect->defect),
            ]));

            foreach ($photos as $k => $photoPath) {
                if (! $disk->exists($photoPath)) {
                    continue;
                }
                $jpeg = $this->stamper->stamp(
                    $disk->get($photoPath),
                    [(string) $defect->location, (string) $defect->defect],
                    $hasPin ? $plan : null,
                    $focus,
                    $hasPin ? (float) $defect->mark_x : null,
                    $hasPin ? (float) $defect->mark_y : null,
                );
                if ($jpeg === null) {
                    continue;
                }
                $entry = $name.' ('.($k + 1).').jpg';
                $zip->addFromString($entry, $jpeg);
                $zip->setCompressionName($entry, ZipArchive::CM_STORE); // JPEGs do not shrink
                $count++;
            }
        }

        $zip->close();
        if ($plan) {
            imagedestroy($plan);
        }

        return ['path' => $path, 'count' => $count];
    }

    public function fileName(Inspection $inspection): string
    {
        return ($this->clean($inspection->title) ?: 'Inspection '.$inspection->id).' - Defect Photos.zip';
    }

    private function loadPlan(Inspection $inspection): ?GdImage
    {
        $disk = Storage::disk('public');
        foreach ([Inspection::hdLayoutPath($inspection->layout_img), $inspection->layout_img] as $p) {
            if ($p && $disk->exists($p)) {
                $im = @imagecreatefromstring($disk->get($p));
                if ($im instanceof GdImage) {
                    return $im;
                }
            }
        }

        return null;
    }

    /** Makes text safe for a file name on Windows and Mac. */
    private function clean(?string $text): string
    {
        $text = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/', ' ', (string) $text);

        return Str::limit(trim(preg_replace('/\s+/', ' ', $text)), 60, '');
    }
}
