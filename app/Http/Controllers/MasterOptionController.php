<?php

namespace App\Http\Controllers;

use App\Models\MasterOption;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MasterOptionController extends Controller
{
    public function index(Request $request)
    {
        $type = $request->query('type', 'defect');
        if (! array_key_exists($type, MasterOption::TYPES)) {
            $type = 'defect';
        }

        $options = MasterOption::ofType($type)->get();
        $counts = MasterOption::selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type');

        return view('master_options.index', [
            'type' => $type,
            'types' => MasterOption::TYPES,
            'options' => $options,
            'counts' => $counts,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(MasterOption::TYPES))],
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('master_options')->where('type', $request->input('type')),
            ],
        ], [
            'name.unique' => 'This name is already in the list.',
        ]);

        MasterOption::create([
            'type' => $data['type'],
            'name' => trim($data['name']),
            'sort_order' => (int) MasterOption::where('type', $data['type'])->max('sort_order') + 1,
            'is_active' => true,
        ]);

        return redirect()->route('master-options.index', ['type' => $data['type']])
            ->with('success', 'Option added.');
    }

    public function update(Request $request, MasterOption $option)
    {
        $data = $request->validate([
            'name' => [
                'sometimes', 'required', 'string', 'max:100',
                Rule::unique('master_options')->where('type', $option->type)->ignore($option->id),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'name.unique' => 'This name is already in the list.',
        ]);

        if (isset($data['name'])) {
            $data['name'] = trim($data['name']);
        }
        $option->update($data);

        return redirect()->route('master-options.index', ['type' => $option->type])
            ->with('success', 'Option updated.');
    }

    public function reorder(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(MasterOption::TYPES))],
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);

        DB::transaction(function () use ($data) {
            foreach (array_values($data['ids']) as $position => $id) {
                MasterOption::where('type', $data['type'])
                    ->where('id', $id)
                    ->update(['sort_order' => $position + 1]);
            }
        });

        return response()->json(['success' => true]);
    }

    public function destroy(MasterOption $option)
    {
        $type = $option->type;
        $option->delete();

        return redirect()->route('master-options.index', ['type' => $type])
            ->with('success', 'Option deleted. Existing defects keep their saved text.');
    }
}
