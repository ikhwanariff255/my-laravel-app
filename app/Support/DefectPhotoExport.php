<?php

namespace App\Support;

use App\Models\Inspection;
use Carbon\CarbonImmutable;
use DateTimeInterface;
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

        // iPhone Photos sorts by the date a photo was taken, not by file name,
        // and stamping drops the original date. So each photo gets a made-up
        // date one second after the one before, in report order.
        $takenAt = CarbonImmutable::now(config('app.timezone'))->startOfSecond();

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
                    $at = $takenAt->addSeconds($count);
                    $part = $scratch.'/'.$seen.'.jpg';
                    file_put_contents($part, self::withTakenAt($jpeg, $at));
                    $entry = $name.' ('.($k + 1).').jpg';
                    $zip->addFile($part, $entry);
                    $zip->setCompressionName($entry, ZipArchive::CM_STORE); // JPEGs do not shrink
                    $zip->setMtimeName($entry, $at->getTimestamp());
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

    /**
     * Puts an EXIF block with DateTimeOriginal (and DateTime, DateTimeDigitized)
     * at the start of a JPEG, in place of the JFIF header GD writes.
     */
    public static function withTakenAt(string $jpeg, DateTimeInterface $at): string
    {
        if (! str_starts_with($jpeg, "\xFF\xD8")) {
            return $jpeg;
        }
        $rest = substr($jpeg, 2);
        if (str_starts_with($rest, "\xFF\xE0")) { // drop GD's JFIF header
            $rest = substr($rest, 2 + unpack('n', substr($rest, 2, 2))[1]);
        }

        $date = $at->format('Y:m:d H:i:s')."\0"; // 20 bytes, EXIF style
        $entry = fn (int $tag, int $type, int $n, int $value) => pack('vvVV', $tag, $type, $n, $value);
        // Little-endian TIFF: IFD0 at 8 (DateTime + pointer to the Exif IFD),
        // DateTime text at 38, Exif IFD at 58, its two dates at 88 and 108.
        $tiff = 'II'.pack('vV', 42, 8)
            .pack('v', 2).$entry(0x0132, 2, 20, 38).$entry(0x8769, 4, 1, 58).pack('V', 0)
            .$date
            .pack('v', 2).$entry(0x9003, 2, 20, 88).$entry(0x9004, 2, 20, 108).pack('V', 0)
            .$date.$date;
        $app1 = "Exif\0\0".$tiff;

        return "\xFF\xD8\xFF\xE1".pack('n', strlen($app1) + 2).$app1.$rest;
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
