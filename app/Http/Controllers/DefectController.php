<?php

namespace App\Http\Controllers;

use App\Models\Defect;
use App\Models\Inspection;
use App\Models\MasterOption;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage; 

class DefectController extends Controller
{
    public function createRapid(Inspection $inspection)
    {
        return view('defects.add_items', array_merge(compact('inspection'), $this->pickLists()));
    }

    /**
     * Active Location / Element / Defect choices from Master Lists.
     */
    private function pickLists(): array
    {
        return [
            'locationOptions' => MasterOption::namesFor('location'),
            'elementOptions' => MasterOption::namesFor('element'),
            'defectOptions' => MasterOption::namesFor('defect'),
        ];
    }

    public function storeRapid(Request $request, Inspection $inspection)
    {
        $imagePaths = [];

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $file) {
                // Simpan ke disk public tempatan
                $imagePaths[] = $file->store('defects', 'public');
            }
        }

        $defect = new Defect();
        $defect->inspection_id = $inspection->id;
        $defect->user_id = Auth::id();
        $defect->location = $request->location;
        $defect->category = $request->category;   // shown as "Element" in UI and reports
        $defect->defect = $request->defect;
        $defect->desc = $request->description;
        $defect->mark_x = $request->mx ?? 0;
        $defect->mark_y = $request->my ?? 0;
        $defect->img = $imagePaths; 

        $defect->save();

        return response()->json([
            'success' => true, 
            'item_id' => $defect->id
        ]);
    }

    // Paparkan UI Edit
    public function edit(Defect $defect)
    {
        $inspection = $defect->inspection;

        // Same order as the defect listing on the inspection page (by id).
        $ids = $inspection->defects()->orderBy('id')->pluck('id')->all();
        $pos = array_search($defect->id, $ids, true);
        $prevId = $pos > 0 ? $ids[$pos - 1] : null;
        $nextId = $pos !== false && $pos < count($ids) - 1 ? $ids[$pos + 1] : null;
        $position = $pos === false ? null : $pos + 1;
        $total = count($ids);

        return view('defects.edit', array_merge(
            compact('defect', 'inspection', 'prevId', 'nextId', 'position', 'total'),
            $this->pickLists()
        ));
    }

    // Proses Update Data
    public function update(Request $request, Defect $defect)
    {
        // Element Type (defects.type) is no longer edited; existing values are kept.
        $defect->location = $request->location;
        $defect->category = $request->category;
        $defect->defect = $request->defect;
        $defect->desc = $request->description; 
        $defect->mark_x = $request->mx ?? $defect->mark_x;
        $defect->mark_y = $request->my ?? $defect->mark_y;

        // Kalau ada gambar baru di-upload, kita gantikan yang lama
        if ($request->hasFile('images')) {
            // Padam gambar lama dari Storage tempatan
            if (is_array($defect->img)) {
                foreach ($defect->img as $oldImage) {
                    if (Storage::disk('public')->exists($oldImage)) {
                        Storage::disk('public')->delete($oldImage);
                    }
                }
            }

            // Masukkan gambar baru ke disk public tempatan
            $imagePaths = [];
            foreach ($request->file('images') as $file) {
                $imagePaths[] = $file->store('defects', 'public');
            }
            $defect->img = $imagePaths;
        }

        $defect->save();

        return response()->json(['success' => true]);
    }

    // Proses Delete Data
    public function destroy(Defect $defect)
    {
        // Padam gambar dari Storage tempatan sebelum delete rekod
        if (is_array($defect->img)) {
            foreach ($defect->img as $image) {
                if (Storage::disk('public')->exists($image)) {
                    Storage::disk('public')->delete($image);
                }
            }
        }
        
        $defect->delete();

        return redirect()->back()->with('success', 'Defect berjaya dipadam.');
    }
}