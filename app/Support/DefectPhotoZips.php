<?php

namespace App\Support;

use App\Models\Inspection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Keeps track of defect photo ZIPs being built in the background.
 *
 * A large inspection takes minutes to build, longer than nginx (60 s) and
 * Cloudflare (100 s) keep a request open. So the page asks for a ZIP, the
 * server builds it after replying, and the page polls until it is ready.
 * One build per inspection at a time: a second click joins the running one.
 */
class DefectPhotoZips
{
    /** A build that has not reported progress for this long is treated as dead. */
    public const STALE_SECONDS = 120;

    /** Finished ZIPs are kept this long so a failed download can be retried. */
    public const KEEP_SECONDS = 1800;

    public static function get(int $inspectionId): ?array
    {
        return Cache::get(self::key($inspectionId));
    }

    /**
     * Starts a build, or returns the one already running for this inspection.
     *
     * @return array{state: array, isNew: bool}
     */
    public static function start(int $inspectionId, int $total): array
    {
        return Cache::lock(self::key($inspectionId).':start', 10)->block(5, function () use ($inspectionId, $total) {
            $state = self::get($inspectionId);
            if ($state && $state['status'] === 'working' && ! self::isStale($state)) {
                return ['state' => $state, 'isNew' => false];
            }

            self::cleanup();
            $state = [
                'token' => Str::random(24),
                'status' => 'working',
                'done' => 0,
                'total' => $total,
                'updated' => now()->getTimestamp(),
            ];
            Cache::put(self::key($inspectionId), $state, self::KEEP_SECONDS);

            return ['state' => $state, 'isNew' => true];
        });
    }

    /** Updates the build's state, unless a newer build has taken over. */
    public static function update(int $inspectionId, string $token, array $changes): void
    {
        $state = self::get($inspectionId);
        if (! $state || $state['token'] !== $token) {
            return;
        }
        Cache::put(self::key($inspectionId), array_merge($state, $changes, ['updated' => now()->getTimestamp()]), self::KEEP_SECONDS);
    }

    /** What the page needs to show a build: progress and where to poll / download. */
    public static function payload(Inspection $inspection, array $state): array
    {
        return [
            'status' => self::isStale($state) ? 'failed' : $state['status'],
            'done' => $state['done'],
            'total' => $state['total'],
            'status_url' => route('inspection.photos.status', [$inspection, 'token' => $state['token']]),
            'download_url' => route('inspection.photos', [$inspection, 'token' => $state['token']]),
        ];
    }

    /**
     * A build to pick up again when the inspection page is opened: one still
     * running, or a finished ZIP waiting to be downloaded.
     */
    public static function resumable(Inspection $inspection): ?array
    {
        $state = self::get($inspection->id);
        if (! $state || ! in_array($state['status'], ['working', 'ready'], true) || self::isStale($state)) {
            return null;
        }
        if ($state['status'] === 'ready' && ! is_file(self::path($inspection->id, $state['token']))) {
            return null;
        }

        return self::payload($inspection, $state);
    }

    public static function isStale(array $state): bool
    {
        return $state['status'] === 'working' && now()->getTimestamp() - $state['updated'] > self::STALE_SECONDS;
    }

    public static function path(int $inspectionId, string $token): string
    {
        return self::dir().'/'.$inspectionId.'-'.$token.'.zip';
    }

    /** Deletes old ZIPs (and leftover photo folders) so they do not fill the disk. */
    public static function cleanup(): void
    {
        foreach (glob(self::dir().'/*') ?: [] as $item) {
            if (time() - filemtime($item) < self::KEEP_SECONDS) {
                continue;
            }
            if (is_dir($item)) {
                array_map('unlink', glob($item.'/*') ?: []);
                @rmdir($item);
            } else {
                @unlink($item);
            }
        }
    }

    private static function dir(): string
    {
        $dir = storage_path('app/photo-zips');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    private static function key(int $inspectionId): string
    {
        // "v2": ZIPs made before photos carried a date are not offered again.
        return "defect-photo-zip:v2:{$inspectionId}";
    }
}
