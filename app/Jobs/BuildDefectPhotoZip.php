<?php

namespace App\Jobs;

use App\Models\Inspection;
use App\Support\DefectPhotoExport;
use App\Support\DefectPhotoZips;
use Illuminate\Foundation\Bus\Dispatchable;
use Throwable;

/**
 * Builds a defect photo ZIP. Dispatched "after response": PHP-FPM sends the
 * reply to the browser first, then runs this in the same worker, so no web
 * timeout applies to it.
 */
class BuildDefectPhotoZip
{
    use Dispatchable;

    public function __construct(public int $inspectionId, public string $token) {}

    public function handle(DefectPhotoExport $export): void
    {
        ignore_user_abort(true);
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $id = $this->inspectionId;
        try {
            $inspection = Inspection::findOrFail($id);
            $last = 0.0;
            $count = $export->build($inspection, DefectPhotoZips::path($id, $this->token), function (int $done, int $total) use ($id, &$last) {
                // Report about once a second, not after every photo.
                if ($done === $total || microtime(true) - $last >= 1) {
                    DefectPhotoZips::update($id, $this->token, ['done' => $done, 'total' => $total]);
                    $last = microtime(true);
                }
            });
            DefectPhotoZips::update($id, $this->token, $count > 0
                ? ['status' => 'ready', 'count' => $count]
                : ['status' => 'empty']);
        } catch (Throwable $e) {
            report($e);
            DefectPhotoZips::update($id, $this->token, ['status' => 'failed']);
        }
    }
}
