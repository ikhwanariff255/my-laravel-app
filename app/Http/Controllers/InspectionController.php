<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\Inspection;
use App\Models\User;
use App\Jobs\BuildDefectPhotoZip;
use App\Support\DefectPhotoExport;
use App\Support\DefectPhotoZips;
use App\Support\PlanEnhancer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InspectionController extends Controller
{
    public function staffs()
    {
        return $this->belongsToMany(User::class, 'inspection_user', 'inspection_id', 'user_id');
    }

    public function create()
    {
        $staffs = User::orderBy('name')->get();

        return view('inspections.create', compact('staffs'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'clientname' => 'required|string|max:255',
            'user_id' => 'required|array',
            'user_id.*' => 'exists:users,id',
            'address' => 'required|string',
            'state' => 'required|string',
            'type' => 'required|string',
            'cropped_image' => 'nullable|string',
            'cropped_layout' => 'nullable|string',
            'cropped_layout_hd' => 'nullable|string',
        ]);

        $imgPath = null;
        $layoutPath = null;
        $layoutFocus = null;

        if ($request->filled('cropped_image')) {
            $base64Image = $request->cropped_image;
            if (str_contains($base64Image, 'data:image')) {
                $base64Image = substr($base64Image, strpos($base64Image, ',') + 1);
            }
            $imageDecoded = base64_decode($base64Image);
            if ($imageDecoded !== false) {
                $filename = 'home_'.time().'_'.Str::random(5).'.jpg';
                Storage::disk('public')->put('inspections/'.$filename, $imageDecoded);
                $imgPath = 'inspections/'.$filename;
            }
        }

        if ($request->filled('cropped_layout')) {
            $base64Layout = $request->cropped_layout;
            if (str_contains($base64Layout, 'data:image')) {
                $base64Layout = substr($base64Layout, strpos($base64Layout, ',') + 1);
            }
            $layoutDecoded = base64_decode($base64Layout);
            if ($layoutDecoded !== false) {
                $filename = 'layout_'.time().'_'.Str::random(5).'.jpg';
                Storage::disk('public')->put('inspections/'.$filename, $layoutDecoded);
                $layoutPath = 'inspections/'.$filename;
                $layoutFocus = $this->storeHdLayout($request, $layoutPath, $layoutDecoded);
            }
        }

        $inspection = Inspection::create([
            'user_id' => Auth::id(),
            'title' => $request->title,
            'clientname' => $request->clientname,
            'address' => $request->address,
            'state' => $request->state,
            'type' => $request->type,
            'img' => $imgPath,
            'layout_img' => $layoutPath,
            'layout_focus' => $layoutFocus,
            'cus_no' => $request->cus_no,
            'cus_email' => $request->cus_email,
            'inspection_date' => $request->inspection_date,
        ]);

        $inspection->staffs()->attach($request->user_id);

        return redirect()->route('inspection.index')->with('success', 'Projek pemeriksaan berjaya didaftarkan!');
    }

    public function show(Inspection $inspection)
    {
        $defects = $inspection->defects()->paginate(5);

        return view('inspections.show', compact('inspection', 'defects'));
    }

    public function edit(Inspection $inspection)
    {
        $staffs = User::orderBy('name')->get();

        return view('inspections.edit', compact('inspection', 'staffs'));
    }

    public function update(Request $request, Inspection $inspection)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'clientname' => 'required|string|max:255',
            'cus_no' => 'nullable|string|max:255',
            'cus_email' => 'nullable|email|max:255',
            'inspection_date' => 'nullable|date',
            'user_id' => 'required|array',
            'user_id.*' => 'exists:users,id',
            'address' => 'required|string',
            'state' => 'required|string',
            'type' => 'required|string',
            'cropped_image' => 'nullable|string',
            'cropped_layout' => 'nullable|string',
            'cropped_layout_hd' => 'nullable|string',
        ]);

        $imgPath = $inspection->img;
        $layoutPath = $inspection->layout_img;
        $layoutFocus = $inspection->layout_focus;

        if ($request->filled('cropped_image')) {
            $base64Image = $request->cropped_image;
            if (str_contains($base64Image, 'data:image')) {
                $base64Image = substr($base64Image, strpos($base64Image, ',') + 1);
            }
            $imageDecoded = base64_decode($base64Image);
            if ($imageDecoded !== false) {
                if ($inspection->img && Storage::disk('public')->exists($inspection->img)) {
                    Storage::disk('public')->delete($inspection->img);
                }
                $filename = 'home_'.time().'_'.Str::random(5).'.jpg';
                Storage::disk('public')->put('inspections/'.$filename, $imageDecoded);
                $imgPath = 'inspections/'.$filename;
            }
        }

        if ($request->filled('cropped_layout')) {
            $base64Layout = $request->cropped_layout;
            if (str_contains($base64Layout, 'data:image')) {
                $base64Layout = substr($base64Layout, strpos($base64Layout, ',') + 1);
            }
            $layoutDecoded = base64_decode($base64Layout);
            if ($layoutDecoded !== false) {
                $this->deleteLayout($inspection->layout_img);
                $filename = 'layout_'.time().'_'.Str::random(5).'.jpg';
                Storage::disk('public')->put('inspections/'.$filename, $layoutDecoded);
                $layoutPath = 'inspections/'.$filename;
                $layoutFocus = $this->storeHdLayout($request, $layoutPath, $layoutDecoded);
            }
        }

        $inspection->update([
            'title' => $request->title,
            'clientname' => $request->clientname,
            'cus_no' => $request->cus_no,
            'cus_email' => $request->cus_email,
            'inspection_date' => $request->inspection_date,
            'address' => $request->address,
            'state' => $request->state,
            'type' => $request->type,
            'img' => $imgPath,
            'layout_img' => $layoutPath,
            'layout_focus' => $layoutFocus,
        ]);

        $inspection->staffs()->sync($request->user_id);

        return redirect()->route('inspection.index')->with('success', 'Maklumat projek berjaya dikemaskini!');
    }

    /*
     * ZIP of every defect photo, stamped with location, defect and a small plan.
     * Built in the background (see DefectPhotoZips): start, poll status, download.
     */
    public function startPhotos(Inspection $inspection, DefectPhotoExport $export)
    {
        $total = $export->photoCount($inspection);
        if ($total === 0) {
            return response()->json(['status' => 'empty']);
        }

        ['state' => $state, 'isNew' => $isNew] = DefectPhotoZips::start($inspection->id, $total);
        if ($isNew) {
            BuildDefectPhotoZip::dispatchAfterResponse($inspection->id, $state['token']);
        }

        return response()->json($this->photoZipState($inspection, $state) + ['joined' => ! $isNew]);
    }

    public function photoStatus(Request $request, Inspection $inspection)
    {
        $state = DefectPhotoZips::get($inspection->id);
        if (! $state || $state['token'] !== $request->query('token')) {
            return response()->json(['status' => 'expired']);
        }
        if (DefectPhotoZips::isStale($state)) {
            $state['status'] = 'failed';
        }

        return response()->json($this->photoZipState($inspection, $state));
    }

    public function downloadPhotos(Request $request, Inspection $inspection, DefectPhotoExport $export)
    {
        $state = DefectPhotoZips::get($inspection->id);
        $token = (string) $request->query('token');
        $path = $state ? DefectPhotoZips::path($inspection->id, $state['token']) : null;
        abort_unless($state && $state['status'] === 'ready' && hash_equals($state['token'], $token) && is_file($path), 404,
            'This ZIP is no longer available. Please press Download Defect Photos again.');

        return response()->download($path, $export->fileName($inspection), ['Content-Type' => 'application/zip']);
    }

    private function photoZipState(Inspection $inspection, array $state): array
    {
        return [
            'status' => $state['status'],
            'done' => $state['done'],
            'total' => $state['total'],
            'status_url' => route('inspection.photos.status', [$inspection, 'token' => $state['token']]),
            'download_url' => route('inspection.photos', [$inspection, 'token' => $state['token']]),
        ];
    }

    public function downloadPDF($id, $template_type)
    {
        $startTime = microtime(true);

        ports:
        ini_set('memory_limit', '512M');
        pdo_timeout:
        ini_set('max_execution_time', 300);

        $inspection = Inspection::with('defects', 'user')->findOrFail($id);
        $settings = CompanySetting::first();

        $indicatedPath = null;
        $locationMaps = [];
        $imgData = null;

        if ($inspection->layout_img && Storage::disk('public')->exists($inspection->layout_img)) {
            $imgData = Storage::disk('public')->get($inspection->layout_img);
        }

        Storage::disk('public')->makeDirectory('inspections');

        if ($imgData) {
            $img = @imagecreatefromstring($imgData);

            if ($img) {
                $width = imagesx($img);
                $height = imagesy($img);
                $red = imagecolorallocate($img, 255, 0, 0);
                $white = imagecolorallocate($img, 255, 255, 255);
                $markerSize = max(15, round($width / 50));

                foreach ($inspection->defects as $defect) {
                    if ($defect->mark_x > 0 || $defect->mark_y > 0) {
                        $px = ($defect->mark_x / 100) * $width;
                        $py = ($defect->mark_y / 100) * $height;
                        imagefilledellipse($img, $px, $py, $markerSize, $markerSize, $red);
                        imageellipse($img, $px, $py, $markerSize, $markerSize, $white);
                    }
                }

                $indicatedFilename = 'indicated_'.$id.'_'.time().'.jpg';
                $indicatedPath = storage_path('app/public/inspections/'.$indicatedFilename);
                imagejpeg($img, $indicatedPath, 90);
                imagedestroy($img);

                $groupedDefects = $inspection->defects->groupBy(function ($item) {
                    return ! empty($item->location) ? strtoupper(trim($item->location)) : 'UNSPECIFIED LOCATION';
                });

                foreach ($groupedDefects as $location => $defects) {
                    $locImg = @imagecreatefromstring($imgData);
                    if ($locImg) {
                        $lW = imagesx($locImg);
                        $lH = imagesy($locImg);
                        $lRed = imagecolorallocate($locImg, 255, 0, 0);
                        $lWhite = imagecolorallocate($locImg, 255, 255, 255);
                        $lMarkerSize = max(15, round($lW / 50));

                        foreach ($defects as $defect) {
                            if ($defect->mark_x > 0 || $defect->mark_y > 0) {
                                $lPx = ($defect->mark_x / 100) * $lW;
                                $lPy = ($defect->mark_y / 100) * $lH;
                                imagefilledellipse($locImg, $lPx, $lPy, $lMarkerSize, $lMarkerSize, $lRed);
                                imageellipse($locImg, $lPx, $lPy, $lMarkerSize, $lMarkerSize, $lWhite);
                            }
                        }

                        $locFilename = 'indicated_loc_'.md5($location).'_'.$id.'_'.time().'.jpg';
                        $locFullPath = storage_path('app/public/inspections/'.$locFilename);
                        imagejpeg($locImg, $locFullPath, 90);
                        $locationMaps[$location] = $locFullPath;
                        imagedestroy($locImg);
                    }
                }
            }

            foreach ($inspection->defects as $defect) {
                if ($defect->mark_x > 0 || $defect->mark_y > 0) {
                    $singleImg = @imagecreatefromstring($imgData);
                    if ($singleImg) {
                        $sW = imagesx($singleImg);
                        $sH = imagesy($singleImg);
                        $sRed = imagecolorallocate($singleImg, 255, 0, 0);
                        $sWhite = imagecolorallocate($singleImg, 255, 255, 255);
                        $sSize = max(25, round($sW / 30));

                        $sPx = ($defect->mark_x / 100) * $sW;
                        $sPy = ($defect->mark_y / 100) * $sH;
                        imagefilledellipse($singleImg, $sPx, $sPy, $sSize, $sSize, $sRed);
                        imageellipse($singleImg, $sPx, $sPy, $sSize, $sSize, $sWhite);

                        $mapFilename = 'map_defect_'.$defect->id.'.jpg';
                        $mapFullPath = storage_path('app/public/inspections/'.$mapFilename);
                        imagejpeg($singleImg, $mapFullPath, 90);
                        imagedestroy($singleImg);

                        $defect->single_map_path = $mapFullPath;
                    }
                }
            }
        }

        $tempEvidenceFiles = [];
        $tempCoverImage = null;

        if ($inspection->img && Storage::disk('public')->exists($inspection->img)) {
            $coverData = Storage::disk('public')->get($inspection->img);
            $tempCoverImage = storage_path('app/public/inspections/cover_'.time().'.jpg');
            file_put_contents($tempCoverImage, $coverData);

            $inspection->local_cover = $tempCoverImage;
        }

        foreach ($inspection->defects as $defect) {
            $localEvidencePaths = [];

            if (! empty($defect->img) && is_array($defect->img)) {
                foreach (array_slice($defect->img, 0, 4) as $path) {
                    if (Storage::disk('public')->exists($path)) {
                        $imgContent = Storage::disk('public')->get($path);
                        $tempFilename = storage_path('app/public/inspections/ev_'.uniqid().'.jpg');
                        file_put_contents($tempFilename, $imgContent);

                        $localEvidencePaths[] = $tempFilename;
                        $tempEvidenceFiles[] = $tempFilename;
                    }
                }
            }
            $defect->local_evidence = $localEvidencePaths;
        }

        $pdf = Pdf::setOptions(['isRemoteEnabled' => true]);

        if ($template_type == 'template1') {
            $pdf->loadView('inspections.pdf_template_1', compact('inspection', 'settings', 'indicatedPath'));
        } else {
            $pdf->loadView('inspections.pdf_template_2', compact('inspection', 'settings', 'indicatedPath', 'locationMaps'));
        }

        $pdf->setPaper('A4', 'portrait');
        $safeTitle = str_replace([' ', '/', '\\'], '_', $inspection->title);
        $response = $pdf->download('Laporan_Defect_'.$safeTitle.'.pdf');

        if ($indicatedPath && file_exists($indicatedPath)) {
            @unlink($indicatedPath);
        }
        foreach ($locationMaps as $locMap) {
            if (file_exists($locMap)) {
                @unlink($locMap);
            }
        }
        foreach ($inspection->defects as $defect) {
            if (isset($defect->single_map_path) && file_exists($defect->single_map_path)) {
                @unlink($defect->single_map_path);
            }
        }

        if ($tempCoverImage && file_exists($tempCoverImage)) {
            @unlink($tempCoverImage);
        }
        foreach ($tempEvidenceFiles as $tempFile) {
            if (file_exists($tempFile)) {
                @unlink($tempFile);
            }
        }

        $endTime = microtime(true);
        $executionTime = round($endTime - $startTime, 2);

        Log::info("PDF Generation Time (Inspection ID: {$id}): {$executionTime} seconds.");

        return $response;
    }

    public function index(Request $request)
    {
        $query = Inspection::with('user')->latest();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('clientname', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            });
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        $inspections = $query->paginate(10)->appends($request->all());

        return view('inspections.index', compact('inspections'));
    }

    public function destroy(Inspection $inspection)
    {
        if ($inspection->img && Storage::disk('public')->exists($inspection->img)) {
            Storage::disk('public')->delete($inspection->img);
        }

        $this->deleteLayout($inspection->layout_img);

        $inspection->staffs()->detach();
        $inspection->delete();

        return redirect()->route('inspection.index')->with('success', 'Projek pemeriksaan berjaya dipadam!');
    }

    /**
     * Saves the sharpened copy of the layout for the inspector app next to
     * the normal one (see Inspection::hdLayoutPath) and returns where the
     * drawing sits in it. Uses the full-detail crop the browser sends, or the
     * normal 600x800 copy when there is none. The PDF keeps the small copy.
     */
    private function storeHdLayout(Request $request, string $layoutPath, string $normalBytes): ?array
    {
        $source = $normalBytes;
        if ($request->filled('cropped_layout_hd')) {
            $data = $request->cropped_layout_hd;
            if (str_contains($data, 'data:image')) {
                $data = substr($data, strpos($data, ',') + 1);
            }
            $decoded = base64_decode($data, true);
            if ($decoded !== false && @getimagesizefromstring($decoded) !== false) {
                $source = $decoded;
            }
        }

        $result = app(PlanEnhancer::class)->enhance($source);
        if (! $result) {
            return null;
        }
        Storage::disk('public')->put(Inspection::hdLayoutPath($layoutPath), $result['jpeg']);

        return $result['focus'];
    }

    private function deleteLayout(?string $layoutPath): void
    {
        foreach ([$layoutPath, Inspection::hdLayoutPath($layoutPath)] as $path) {
            if ($path && Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }
    }
}