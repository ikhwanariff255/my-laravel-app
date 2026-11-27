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
     * Writes the ZIP to $zipPath and returns how many photos went in.
     *
     * Stamped photos are written to a scratch folder and added by file, so a
     * ZIP of hundreds of photos does not have to fit in memory.
     *
     * @param  callable(int $done, int $total): void|null  $progress
     */
    public function build(Inspection $inspection, string $zipPath, ?callable $progress = null): int
    {
        $disk = Storage::disk('public');
        $plan = $this->loadPlan($inspection);
        $focus = $inspection->layout_focus;
        $defects = $inspection->defects()->orderBy('id')->get()->values();
        $total = $this->photoCount($inspection);

        $scratch = $zipPath.'.parts';
        @mkdir($scratch, 0775, true);
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $count = 0;
        $seen = 0;
        // Numbered in defect order so the numbers match the report.
        foreach ($defects as $i => $defect) {
            $photos = array_values(array_filter((array) $defect->img));
            $hasPin = (float) $defect->mark_x > 0 || (float) $defect->mark_y > 0;
            $name = sprintf('%03d', $i + 1).' - '.implode(' - ', array_filter([
                $this->clean($defect->location),
                $this->clean($defect->defect),
            ]));

            foreach ($photos as $k => $photoPath) {
                $seen++;
                $jpeg = $disk->exists($photoPath) ? $this->stamper->stamp(
                    $disk->get($photoPath),
                    [(string) $defect->location, (string) $defect->defect],
                    $hasPin ? $plan : null,
                    $focus,
                    $hasPin ? (float) $defect->mark_x : null,
                    $hasPin ? (float) $defect->mark_y : null,
                ) : null;
                if ($jpeg !== null) {
                    $part = $scratch.'/'.$seen.'.jpg';
                    file_put_contents($part, $jpeg);
                    $entry = $name.' ('.($k + 1).').jpg';
                    $zip->addFile($part, $entry);
                    $zip->setCompressionName($entry, ZipArchive::CM_STORE); // JPEGs do not shrink
                    $count++;
                }
                if ($progress) {
                    $progress($seen, $total);
                }
            }
        }

        $zip->close();
        if ($plan) {
            imagedestroy($plan);
        }
        array_map('unlink', glob($scratch.'/*.jpg') ?: []);
        @rmdir($scratch);

        return $count;
    }

    public function photoCount(Inspection $inspection): int
    {
        return $inspection->defects()->get(['img'])->sum(fn ($d) => count(array_filter((array) $d->img)));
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
