<?php

namespace App\Support;

use GdImage;

/**
 * Turns one defect photo into the picture the client receives: the photo cut
 * to a square, the location and defect name at the top, and a small floor
 * plan in the top-right corner with a red dot where the defect is.
 */
class DefectPhotoStamper
{
    /**
     * Every picture comes out at this size (square). Stored photos are often
     * only 800 x 800; drawing the label and plan at 1600 keeps them crisp.
     */
    public const OUTPUT_SIDE = 1600;

    public const JPEG_QUALITY = 92;

    /** How solid the plan and the label are (0-100); the photo shows through the rest. */
    public const PLAN_OPACITY = 55;
    public const TEXT_ALPHA = 89;   // GD alpha: 0 solid, 127 invisible

    private string $font;

    /** @var array<string, GdImage> shrunk plans, see drawPlan() */
    private array $planCache = [];

    public function __construct(?string $fontPath = null)
    {
        $this->font = $fontPath ?? resource_path('fonts/DejaVuSans.ttf');
    }

    /**
     * @param  string[]  $lines  label lines, top to bottom (empty ones are skipped)
     * @param  GdImage|null  $plan  the whole floor plan picture
     * @param  array{x: float, y: float, w: float, h: float}|null  $focus  where the drawing sits in $plan, in percent
     * @return string|null JPEG bytes, or null when the photo cannot be read
     */
    public function stamp(string $photoBytes, array $lines, ?GdImage $plan = null, ?array $focus = null, ?float $markX = null, ?float $markY = null): ?string
    {
        $photo = $this->readPhoto($photoBytes);
        if (! $photo) {
            return null;
        }

        $w = imagesx($photo);
        $h = imagesy($photo);
        $short = min($w, $h);
        $margin = (int) round($short * 0.025);

        $thumbW = 0;
        if ($plan && $markX !== null && $markY !== null) {
            $thumbW = $this->drawPlan($photo, $plan, $focus, $markX, $markY);
        }

        $lines = array_values(array_filter(array_map('trim', $lines), fn ($l) => $l !== ''));
        if ($lines) {
            // Keep the label clear of the plan on both sides so it stays centred.
            $room = $w - 2 * ($thumbW ? $thumbW + $margin : $margin);
            $this->drawLabel($photo, $lines, $short, $margin, max($room, (int) ($w * 0.3)));
        }

        ob_start();
        imagejpeg($photo, null, self::JPEG_QUALITY);
        imagedestroy($photo);

        return ob_get_clean();
    }

    private function readPhoto(string $bytes): ?GdImage
    {
        $im = @imagecreatefromstring($bytes);
        if (! $im instanceof GdImage) {
            return null;
        }

        // Photos straight from a phone are often stored sideways with a rotate flag.
        $orientation = 1;
        if (function_exists('exif_read_data') && str_starts_with($bytes, "\xFF\xD8")) {
            $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
            $orientation = (int) ($exif['Orientation'] ?? 1);
        }
        $angle = [3 => 180, 6 => 270, 8 => 90][$orientation] ?? 0;
        if ($angle) {
            $rotated = imagerotate($im, $angle, 0);
            imagedestroy($im);
            $im = $rotated;
        }

        // Centre-crop to a square, like the photos in the client report.
        $w = imagesx($im);
        $h = imagesy($im);
        $side = min($w, $h);
        $square = imagecrop($im, ['x' => intdiv($w - $side, 2), 'y' => intdiv($h - $side, 2), 'width' => $side, 'height' => $side]);
        imagedestroy($im);

        $size = self::OUTPUT_SIDE;
        if ($side === $size) {
            return $square;
        }
        // Bicubic keeps enlarged photos smooth. (A sharpen pass was tried here but
        // took about 0.7 s per photo for very little visible gain.)
        $out = imagescale($square, $size, $size, IMG_BICUBIC);
        imagedestroy($square);

        return $out;
    }

    /** Draws the plan in the top-right corner and returns its width on the photo. */
    private function drawPlan(GdImage $photo, GdImage $plan, ?array $focus, float $markX, float $markY): int
    {
        $pw = imagesx($plan);
        $ph = imagesy($plan);
        $f = $focus ?: ['x' => 0, 'y' => 0, 'w' => 100, 'h' => 100];

        // Show only the drawing (not the white around it), but always include the pin.
        $pad = 3;
        $x1 = max(0, min($f['x'], $markX - $pad));
        $y1 = max(0, min($f['y'], $markY - $pad));
        $x2 = min(100, max($f['x'] + $f['w'], $markX + $pad));
        $y2 = min(100, max($f['y'] + $f['h'], $markY + $pad));
        $cx = (int) round($pw * $x1 / 100);
        $cy = (int) round($ph * $y1 / 100);
        $cw = max(1, (int) round($pw * ($x2 - $x1) / 100));
        $ch = max(1, (int) round($ph * ($y2 - $y1) / 100));

        $w = imagesx($photo);
        $h = imagesy($photo);
        $scale = min($w * 0.28 / $cw, $h * 0.38 / $ch);
        $tw = max(1, (int) round($cw * $scale));
        $th = max(1, (int) round($ch * $scale));

        $inner = max(4, (int) round(max($tw, $th) * 0.03));
        $boxW = $tw + 2 * $inner;
        $boxH = $th + 2 * $inner;

        // Shrinking the large plan is the slow part, and most defects of an
        // inspection share the same crop, so keep each shrunk plan and reuse it.
        $key = spl_object_id($plan)."|{$cx},{$cy},{$cw},{$ch},{$tw},{$th},{$inner}";
        if (! isset($this->planCache[$key])) {
            if (count($this->planCache) >= 20) {
                array_map('imagedestroy', $this->planCache);
                $this->planCache = [];
            }
            $shrunk = imagecreatetruecolor($boxW, $boxH);
            imagefill($shrunk, 0, 0, imagecolorallocate($shrunk, 255, 255, 255));
            imagecopyresampled($shrunk, $plan, $inner, $inner, $cx, $cy, $tw, $th, $cw, $ch);
            $this->planCache[$key] = $shrunk;
        }
        $box = imagecreatetruecolor($boxW, $boxH);
        imagecopy($box, $this->planCache[$key], 0, 0, 0, 0, $boxW, $boxH);

        $dx = $inner + (int) round(($pw * $markX / 100 - $cx) * $scale);
        $dy = $inner + (int) round(($ph * $markY / 100 - $cy) * $scale);
        $r = max(6, (int) round(max($tw, $th) * 0.022));
        $ring = max(2, (int) round($r * 0.3));
        imagefilledellipse($box, $dx, $dy, 2 * ($r + $ring), 2 * ($r + $ring), imagecolorallocate($box, 255, 255, 255));
        imagefilledellipse($box, $dx, $dy, 2 * $r, 2 * $r, imagecolorallocate($box, 220, 20, 20));

        // Flush in the top-right corner, see-through so the photo still shows.
        imagecopymerge($photo, $box, $w - $boxW, 0, 0, 0, $boxW, $boxH, self::PLAN_OPACITY);
        imagedestroy($box);

        return $boxW;
    }

    /** See-through white text with a faint dark edge, centred at the top. */
    private function drawLabel(GdImage $photo, array $lines, int $short, int $margin, int $room): void
    {
        $size = $short * 0.05;
        $min = $short * 0.022;
        while ($size > $min && $this->widest($lines, $size) > $room) {
            $size *= 0.92;
        }

        $white = imagecolorallocatealpha($photo, 255, 255, 255, self::TEXT_ALPHA);
        // One faint shadow (not an outline) so the label is just as faint on a
        // bright photo as on a dark one.
        $dark = imagecolorallocatealpha($photo, 0, 0, 0, 110);
        $shift = max(1, (int) round($size / 25));
        $w = imagesx($photo);
        $y = $margin + $size * 1.05;

        foreach ($lines as $line) {
            $x = (int) round(($w - $this->textWidth($line, $size)) / 2);
            imagettftext($photo, $size, 0, $x + $shift, (int) round($y) + $shift, $dark, $this->font, $line);
            imagettftext($photo, $size, 0, $x, (int) round($y), $white, $this->font, $line);
            $y += $size * 1.3;
        }
    }

    private function widest(array $lines, float $size): int
    {
        return max(array_map(fn ($l) => $this->textWidth($l, $size), $lines));
    }

    private function textWidth(string $text, float $size): int
    {
        $box = imagettfbbox($size, 0, $this->font, $text);

        return abs($box[2] - $box[0]);
    }
}
