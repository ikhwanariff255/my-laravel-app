<?php

namespace Tests\Feature;

use App\Jobs\BuildDefectPhotoZip;
use App\Models\Defect;
use App\Models\Inspection;
use App\Models\User;
use App\Support\DefectPhotoStamper;
use App\Support\DefectPhotoZips;
use Illuminate\Support\Facades\Bus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class DefectPhotoExportTest extends TestCase
{
    use RefreshDatabase;

    private function jpeg(int $w, int $h, array $rgb = [40, 90, 160]): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, ...$rgb));
        ob_start();
        imagejpeg($im, null, 85);
        imagedestroy($im);

        return ob_get_clean();
    }

    private function user(string $role): User
    {
        $n = Str::random(6);

        return User::create([
            'name' => "U {$n}", 'email' => "u{$n}@example.test", 'username' => "u{$n}",
            'password' => 'secret-pass', 'role' => $role,
        ]);
    }

    private function inspectionWithPhotos(User $owner): Inspection
    {
        Storage::disk('public')->put('layouts/plan.jpg', $this->jpeg(600, 800, [255, 255, 255]));
        Storage::disk('public')->put('defects/a1.jpg', $this->jpeg(1200, 900));
        Storage::disk('public')->put('defects/a2.jpg', $this->jpeg(900, 1200));
        Storage::disk('public')->put('defects/b1.jpg', $this->jpeg(800, 600));

        $inspection = Inspection::create([
            'user_id' => $owner->id, 'title' => 'Rumah: Test/1', 'clientname' => 'C', 'address' => 'A',
            'state' => 'Selangor', 'type' => 'Residential', 'layout_img' => 'layouts/plan.jpg',
        ]);
        Defect::create(['inspection_id' => $inspection->id, 'user_id' => $owner->id, 'location' => 'Rooftop',
            'defect' => 'Crack', 'mark_x' => 50, 'mark_y' => 40, 'img' => ['defects/a1.jpg', 'defects/a2.jpg']]);
        Defect::create(['inspection_id' => $inspection->id, 'user_id' => $owner->id, 'location' => 'Kitchen',
            'defect' => 'No photo', 'mark_x' => 10, 'mark_y' => 10, 'img' => []]);
        Defect::create(['inspection_id' => $inspection->id, 'user_id' => $owner->id, 'location' => null,
            'defect' => 'Paint/Stain', 'mark_x' => 0, 'mark_y' => 0, 'img' => ['defects/b1.jpg']]);

        return $inspection;
    }

    public function test_admin_starts_a_zip_watches_progress_and_downloads_it(): void
    {
        Storage::fake('public');
        $owner = $this->user('owner');
        $inspection = $this->inspectionWithPhotos($owner);

        // The reply comes back straight away; the ZIP is built after it.
        $start = $this->actingAs($owner)->postJson(route('inspection.photos.start', $inspection))
            ->assertOk()
            ->assertJson(['status' => 'working', 'done' => 0, 'total' => 3, 'joined' => false]);

        $status = $this->getJson($start->json('status_url'))
            ->assertOk()->assertJson(['status' => 'ready', 'done' => 3, 'total' => 3]);

        $res = $this->get($status->json('download_url'))->assertOk();
        $this->assertStringContainsString('Rumah Test 1 - Defect Photos.zip', $res->headers->get('content-disposition'));

        $zip = new ZipArchive;
        $zip->open($res->getFile()->getPathname());
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $this->assertSame([
            '001 - Rooftop - Crack (1).jpg',
            '001 - Rooftop - Crack (2).jpg',
            '003 - Paint Stain (1).jpg',
        ], $names);

        // Landscape and portrait photos both come out as the same large square.
        $this->assertSame([1600, 1600], array_slice(getimagesizefromstring($zip->getFromIndex(0)), 0, 2));
        $this->assertSame([1600, 1600], array_slice(getimagesizefromstring($zip->getFromIndex(1)), 0, 2));

        // Each photo is dated one second after the one before, so iPhone Photos keeps the order.
        $taken = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $exif = exif_read_data('data://image/jpeg;base64,'.base64_encode($zip->getFromIndex($i)));
            $taken[] = strtotime(str_replace(':', '-', substr($exif['DateTimeOriginal'], 0, 10)).substr($exif['DateTimeOriginal'], 10));
            $this->assertSame($exif['DateTimeOriginal'], $exif['DateTimeDigitized']);
            // ZIP file times only go in 2-second steps.
            $this->assertLessThanOrEqual(1, abs($taken[$i] - $zip->statIndex($i)['mtime']));
        }
        $this->assertSame([$taken[0], $taken[0] + 1, $taken[0] + 2], $taken);
        $zip->close();
    }

    public function test_second_click_joins_the_running_build_instead_of_starting_another(): void
    {
        Storage::fake('public');
        Bus::fake();
        $owner = $this->user('owner');
        $inspection = $this->inspectionWithPhotos($owner);

        $first = $this->actingAs($owner)->postJson(route('inspection.photos.start', $inspection))->json();
        $second = $this->postJson(route('inspection.photos.start', $inspection))->assertJson(['joined' => true])->json();

        $this->assertSame($first['status_url'], $second['status_url']);
        Bus::assertDispatchedAfterResponseTimes(BuildDefectPhotoZip::class, 1);
    }

    public function test_a_build_that_stopped_reporting_is_shown_as_failed_and_can_be_restarted(): void
    {
        Storage::fake('public');
        Bus::fake();
        $owner = $this->user('owner');
        $inspection = $this->inspectionWithPhotos($owner);

        $first = $this->actingAs($owner)->postJson(route('inspection.photos.start', $inspection))->json();
        $this->travel(DefectPhotoZips::STALE_SECONDS + 5)->seconds();

        $this->getJson($first['status_url'])->assertJson(['status' => 'failed']);
        $this->postJson(route('inspection.photos.start', $inspection))->assertJson(['joined' => false]);
        Bus::assertDispatchedAfterResponseTimes(BuildDefectPhotoZip::class, 2);
    }

    public function test_reopened_page_picks_up_a_running_build(): void
    {
        Storage::fake('public');
        Bus::fake();
        $owner = $this->user('owner');
        $inspection = $this->inspectionWithPhotos($owner);

        $this->actingAs($owner)->get(route('inspection.show', $inspection))->assertSee("data-resume='null'", false);

        $started = $this->postJson(route('inspection.photos.start', $inspection))->json();
        $html = $this->get(route('inspection.show', $inspection))->getContent();
        preg_match("/data-resume='([^']*)'/", $html, $m);
        $resume = json_decode(html_entity_decode($m[1]), true);

        $this->assertSame('working', $resume['status']);
        $this->assertSame($started['status_url'], $resume['status_url']);
    }

    public function test_download_needs_the_right_token(): void
    {
        Storage::fake('public');
        $owner = $this->user('owner');
        $inspection = $this->inspectionWithPhotos($owner);
        $this->actingAs($owner)->postJson(route('inspection.photos.start', $inspection));

        $this->get(route('inspection.photos', [$inspection, 'token' => 'wrong']))->assertNotFound();
        $this->getJson(route('inspection.photos.status', [$inspection, 'token' => 'wrong']))->assertJson(['status' => 'expired']);
    }

    public function test_inspection_without_photos_says_so(): void
    {
        $owner = $this->user('owner');
        $inspection = Inspection::create([
            'user_id' => $owner->id, 'title' => 'Empty', 'clientname' => 'C', 'address' => 'A',
            'state' => 'Selangor', 'type' => 'Residential',
        ]);

        $this->actingAs($owner)->postJson(route('inspection.photos.start', $inspection))->assertJson(['status' => 'empty']);
    }

    public function test_button_shows_on_the_inspection_page_for_admin_only(): void
    {
        Storage::fake('public');
        $owner = $this->user('owner');
        $inspection = $this->inspectionWithPhotos($owner);

        $this->actingAs($owner)->get(route('inspection.show', $inspection))
            ->assertOk()->assertSee('Download Defect Photos (ZIP)');
        $this->actingAs($this->user('staff'))->get(route('inspection.show', $inspection))
            ->assertDontSee('Download Defect Photos (ZIP)');
    }

    public function test_staff_cannot_start_or_download_photos(): void
    {
        Storage::fake('public');
        $inspection = $this->inspectionWithPhotos($this->user('owner'));
        $this->actingAs($this->user('staff'));

        $this->postJson(route('inspection.photos.start', $inspection))->assertForbidden();
        $this->get(route('inspection.photos', [$inspection, 'token' => 'x']))->assertForbidden();
    }

    public function test_stamp_draws_the_plan_with_a_red_dot_at_the_pin(): void
    {
        $plan = imagecreatetruecolor(400, 400);
        imagefill($plan, 0, 0, imagecolorallocate($plan, 255, 255, 255));

        $out = imagecreatefromstring((new DefectPhotoStamper)->stamp($this->jpeg(1000, 1000), ['Rooftop', 'Crack'], $plan, null, 50, 50));

        // Output is 1600: a 448px plan with 13px padding, flush in the top-right corner
        // and see-through: the dot at its centre is red, its corner light, the rest untouched.
        $centre = imagecolorat($out, 1600 - 474 + 13 + 224, 13 + 224);
        $this->assertGreaterThan(120, ($centre >> 16) & 0xFF);
        $this->assertLessThan(80, ($centre >> 8) & 0xFF);
        $corner = imagecolorat($out, 1600 - 3, 3);
        $this->assertGreaterThan(200, $corner & 0xFF);
        $this->assertLessThan(250, $corner & 0xFF);
        $this->assertLessThan(120, (imagecolorat($out, 100, 900) >> 16) & 0xFF);
    }

    public function test_sideways_phone_photo_is_turned_upright(): void
    {
        // Stored sideways (400x300) with a red band down the left edge and the
        // "turn 90 degrees clockwise" flag: upright, that band is at the top.
        $im = imagecreatetruecolor(400, 300);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imagefilledrectangle($im, 0, 0, 99, 299, imagecolorallocate($im, 255, 0, 0));
        ob_start();
        imagejpeg($im, null, 90);
        $jpeg = $this->withOrientation(ob_get_clean(), 6);

        $out = imagecreatefromstring((new DefectPhotoStamper)->stamp($jpeg, []));
        $this->assertSame([1600, 1600], [imagesx($out), imagesy($out)]);
        $top = imagecolorat($out, 800, 20);
        $this->assertGreaterThan(200, ($top >> 16) & 0xFF);   // red across the top
        $this->assertLessThan(80, ($top >> 8) & 0xFF);
    }

    /** Adds a minimal EXIF block with the given Orientation to a JPEG. */
    private function withOrientation(string $jpeg, int $orientation): string
    {
        $tiff = 'MM'.pack('n', 42).pack('N', 8).pack('n', 1)
            .pack('n', 0x0112).pack('n', 3).pack('N', 1).pack('n', $orientation).pack('n', 0)
            .pack('N', 0);
        $app1 = "Exif\0\0".$tiff;

        return "\xFF\xD8\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
    }
}
