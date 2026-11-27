<?php

namespace Tests\Feature;

use App\Support\PlanEnhancer;
use Tests\TestCase;

class PlanEnhancerTest extends TestCase
{
    private function jpeg(int $w, int $h, callable $draw): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        $draw($im);
        ob_start();
        imagejpeg($im, null, 80);
        imagedestroy($im);

        return ob_get_clean();
    }

    public function test_small_plan_is_enlarged_and_lines_become_solid(): void
    {
        // A narrow 300x400 "plan": a grey-ish wall outline in the middle third.
        $bytes = $this->jpeg(300, 400, function ($im) {
            $grey = imagecolorallocate($im, 90, 90, 90);
            imagesetthickness($im, 3);
            imagerectangle($im, 110, 20, 190, 380, $grey);
        });

        $r = (new PlanEnhancer)->enhance($bytes);

        $this->assertSame([1500, 2000], [$r['width'], $r['height']]);
        $out = imagecreatefromstring($r['jpeg']);
        // Middle of the left wall (x = 111 * 5) is now black, the room inside white.
        $this->assertLessThan(40, imagecolorat($out, 556, 1000) & 0xFF);
        $this->assertGreaterThan(240, imagecolorat($out, 750, 1000) & 0xFF);

        // Focus box hugs the drawing (about 36%-64% wide), with a margin.
        $this->assertEqualsWithDelta(34.7, $r['focus']['x'], 2);
        $this->assertEqualsWithDelta(30.0, $r['focus']['w'], 3);
    }

    public function test_plan_that_fills_the_picture_has_no_focus_box(): void
    {
        $bytes = $this->jpeg(600, 800, function ($im) {
            imagesetthickness($im, 6);
            imagerectangle($im, 5, 5, 594, 794, imagecolorallocate($im, 0, 0, 0));
        });

        $this->assertNull((new PlanEnhancer)->enhance($bytes)['focus']);
    }

    public function test_coloured_plan_is_not_turned_black_and_white(): void
    {
        $bytes = $this->jpeg(300, 400, function ($im) {
            imagefilledrectangle($im, 20, 20, 280, 380, imagecolorallocate($im, 170, 200, 240));
        });

        $out = imagecreatefromstring((new PlanEnhancer)->enhance($bytes)['jpeg']);
        $c = imagecolorat($out, 750, 1000);
        $this->assertGreaterThan(30, ($c & 0xFF) - (($c >> 16) & 0xFF)); // still blue-ish
    }

    public function test_unreadable_input_returns_null(): void
    {
        $this->assertNull((new PlanEnhancer)->enhance('not an image'));
    }
}
