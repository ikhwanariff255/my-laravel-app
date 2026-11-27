<?php

namespace App\Support;

use GdImage;

/**
 * Makes a floor plan stay sharp when zoomed in on the inspector app.
 *
 * Plans usually arrive as small screenshots (often through WhatsApp). A plan
 * is black line art on white, so after enlarging it the grey, blurry edges
 * can be pushed to clean black or white. This is plain image processing: it
 * never adds lines or text that were not in the picture.
 *
 * It also finds where the drawing sits in the picture (the "focus" box), so
 * the app can open the plan zoomed to the drawing instead of the white margin.
 */
class PlanEnhancer
{
    public const TARGET_LONG_SIDE = 2000;

    /**
     * @return array{jpeg: string, width: int, height: int, focus: array{x: float, y: float, w: float, h: float}|null}|null
     */
    public function enhance(string $imageBytes): ?array
    {
        $src = @imagecreatefromstring($imageBytes);
        if (! $src instanceof GdImage) {
            return null;
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);
        $scale = self::TARGET_LONG_SIDE / max($srcW, $srcH);
        $w = max(1, (int) round($srcW * $scale));
        $h = max(1, (int) round($srcH * $scale));

        // Flatten onto white first (PNG screenshots may be transparent).
        $flat = imagecreatetruecolor($srcW, $srcH);
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $src, 0, 0, 0, 0, $srcW, $srcH);
        imagedestroy($src);

        $lineArt = $this->isMostlyGrey($flat);

        imagesetinterpolation($flat, IMG_BICUBIC);
        $out = imagescale($flat, $w, $h, IMG_BICUBIC);
        imagedestroy($flat);

        if ($lineArt) {
            // Soften the stair-steps from enlarging, then snap grey to black/white.
            $passes = $scale > 1 ? min(4, (int) round($scale / 2) + 1) : 0;
            for ($i = 0; $i < $passes; $i++) {
                imagefilter($out, IMG_FILTER_GAUSSIAN_BLUR);
            }
            // Maps 150 -> 0 and 225 -> 255 (brightness shifts the midpoint to 128,
            // contrast -84 stretches it by about 3.4x).
            imagefilter($out, IMG_FILTER_BRIGHTNESS, -60);
            imagefilter($out, IMG_FILTER_CONTRAST, -84);
        }

        $focus = $this->focusBox($out);

        ob_start();
        imagejpeg($out, null, 88);
        $jpeg = ob_get_clean();
        imagedestroy($out);

        return ['jpeg' => $jpeg, 'width' => $w, 'height' => $h, 'focus' => $focus];
    }

    /** True when the picture is black/grey on white (no coloured fills). */
    private function isMostlyGrey(GdImage $im): bool
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $coloured = 0;
        $samples = 0;
        for ($y = 0; $y < $h; $y += max(1, intdiv($h, 80))) {
            for ($x = 0; $x < $w; $x += max(1, intdiv($w, 60))) {
                $c = imagecolorat($im, $x, $y);
                $r = ($c >> 16) & 0xFF;
                $g = ($c >> 8) & 0xFF;
                $b = $c & 0xFF;
                $samples++;
                if (max($r, $g, $b) - min($r, $g, $b) > 40) {
                    $coloured++;
                }
            }
        }

        return $samples > 0 && $coloured / $samples < 0.03;
    }

    /**
     * Bounding box of the drawing, in percent of the picture, with a small
     * margin. Null when the drawing already fills the picture.
     *
     * @return array{x: float, y: float, w: float, h: float}|null
     */
    private function focusBox(GdImage $im): ?array
    {
        $sw = 150;
        $sh = max(1, (int) round(imagesy($im) * $sw / imagesx($im)));
        $small = imagescale($im, $sw, $sh, IMG_BILINEAR_FIXED);

        $minX = $sw;
        $minY = $sh;
        $maxX = -1;
        $maxY = -1;
        for ($y = 0; $y < $sh; $y++) {
            for ($x = 0; $x < $sw; $x++) {
                $c = imagecolorat($small, $x, $y);
                $lum = (((($c >> 16) & 0xFF) * 3) + ((($c >> 8) & 0xFF) * 6) + ($c & 0xFF)) / 10;
                if ($lum < 200) {
                    $minX = min($minX, $x);
                    $maxX = max($maxX, $x);
                    $minY = min($minY, $y);
                    $maxY = max($maxY, $y);
                }
            }
        }
        imagedestroy($small);

        if ($maxX < 0) {
            return null;
        }

        $pad = 2; // percent
        $x1 = max(0, $minX / $sw * 100 - $pad);
        $y1 = max(0, $minY / $sh * 100 - $pad);
        $x2 = min(100, ($maxX + 1) / $sw * 100 + $pad);
        $y2 = min(100, ($maxY + 1) / $sh * 100 + $pad);

        // Not worth zooming for less than 10% of empty margin overall.
        if (($x2 - $x1) * ($y2 - $y1) > 9000) {
            return null;
        }

        return [
            'x' => round($x1, 2),
            'y' => round($y1, 2),
            'w' => round($x2 - $x1, 2),
            'h' => round($y2 - $y1, 2),
        ];
    }
}
