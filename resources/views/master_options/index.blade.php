@extends('layouts.app')

@section('content')
<div class="max-w-4xl mx-auto mt-8">
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-6 py-5 border-b border-gray-100 bg-gray-50/50">
            <h3 class="text-lg font-bold text-gray-800">Master Lists</h3>
            <p class="text-sm text-gray-500">Choices shown in the defect forms and in the inspector app. Drag rows to change the order; the top items appear first.</p>
        </div>

        {{-- Tabs --}}
        <div class="px-6 pt-4 flex gap-2 border-b border-gray-100">
            @foreach($types as $key => $label)
                <a href="{{ route('master-options.index', ['type' => $key]) }}"
                   class="px-4 py-2 text-sm font-bold rounded-t-lg border-b-2 {{ $type === $key ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                    {{ $label }}
                    <span class="ml-1 px-2 py-0.5 text-xs rounded-full {{ $type === $key ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500' }}">{{ $counts[$key] ?? 0 }}</span>
                </a>
            @endforeach
        </div>

        @if(session('success'))
            <div class="p-4 text-sm text-green-800 rounded-lg bg-green-50 mx-6 mt-4">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="p-4 text-sm text-red-800 rounded-lg bg-red-50 mx-6 mt-4">{{ $errors->first() }}</div>
        @endif

        @if($type === 'defect')
            <div class="mx-6 mt-4 p-3 text-sm text-blue-800 bg-blue-50 rounded-lg">
                <i class="fa-solid fa-mobile-screen mr-1"></i>
                The first 10 active defects are shown as large buttons in the inspector app.
            </div>
        @elseif($type === 'element')
            <div class="mx-6 mt-4 p-3 text-sm text-blue-800 bg-blue-50 rounded-lg">
                <i class="fa-solid fa-circle-info mr-1"></i>
                Shown as <strong>ELEMENT</strong> in the PDF report.
            </div>
        @endif

        {{-- Add new --}}
        <form action="{{ route('master-options.store') }}" method="POST" class="px-6 pt-4 flex gap-2">
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">
            <input type="text" name="name" maxlength="100" required placeholder="Add a new {{ strtolower($types[$type]) }}..."
                   class="flex-1 px-4 py-2 border border-gray-300 rounded-lg focus:ring-blue-500 focus:border-blue-500">
            <button type="submit" class="px-4 py-2 bg-emerald-100 text-emerald-700 hover:bg-emerald-200 font-bold rounded-lg text-sm transition-colors whitespace-nowrap">
                <i class="fas fa-plus mr-1"></i> Add
            </button>
        </form>

        <div class="px-6 py-2 text-xs text-gray-400" id="reorder-status">&nbsp;</div>

        {{-- List --}}
        <ul id="option-list" class="px-6 pb-6 space-y-2">
            @forelse($options as $index => $option)
                <li data-id="{{ $option->id }}" class="flex items-center gap-3 p-2 border rounded-xl {{ $option->is_active ? 'bg-white border-gray-200' : 'bg-gray-50 border-dashed border-gray-300' }}">
                    <span class="drag-handle cursor-move px-2 text-gray-400 hover:text-gray-600" title="Drag to reorder">
                        <i class="fa-solid fa-grip-vertical"></i>
                    </span>
                    <span class="position w-6 text-right text-sm font-bold {{ $type === 'defect' && $option->is_active ? 'text-blue-600' : 'text-gray-400' }}">{{ $index + 1 }}</span>

                    <form action="{{ route('master-options.update', $option) }}" method="POST" class="flex-1 flex gap-2">
                        @csrf @method('PATCH')
                        <input type="text" name="name" value="{{ $option->name }}" maxlength="100" required
                               class="flex-1 px-3 py-1.5 border border-transparent hover:border-gray-300 focus:border-blue-500 rounded-lg text-sm font-medium {{ $option->is_active ? 'text-gray-900' : 'text-gray-400 line-through' }}">
                        <button type="submit" class="px-3 py-1.5 bg-blue-50 text-blue-600 hover:bg-blue-100 rounded text-xs font-bold">Save</button>
                    </form>

                    <form action="{{ route('master-options.update', $option) }}" method="POST">
                        @csrf @method('PATCH')
                        <input type="hidden" name="is_active" value="{{ $option->is_active ? 0 : 1 }}">
                        @if($option->is_active)
                            <button type="submit" class="px-3 py-1.5 bg-gray-100 text-gray-600 hover:bg-gray-200 rounded text-xs font-bold" title="Hide from forms and app">
                                <i class="fa-regular fa-eye-slash mr-1"></i> Hide
                            </button>
                        @else
                            <button type="submit" class="px-3 py-1.5 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 rounded text-xs font-bold" title="Show in forms and app">
                                <i class="fa-regular fa-eye mr-1"></i> Show
                            </button>
                        @endif
                    </form>

                    <form action="{{ route('master-options.destroy', $option) }}" method="POST"
                          data-confirm="Delete &quot;{{ $option->name }}&quot;? Existing defects keep their saved text."
                          onsubmit="return confirm(this.dataset.confirm);">
                        @csrf @method('DELETE')
                        <button type="submit" class="px-3 py-1.5 bg-red-50 text-red-600 hover:bg-red-100 rounded text-xs font-bold" title="Delete">
                            <i class="fa-regular fa-trash-can"></i>
                        </button>
                    </form>
                </li>
            @empty
                <li class="p-6 text-center text-sm text-gray-400">No options yet. Add the first one above.</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.15.0/Sortable.min.js"></script>
<script>
    (function () {
        const list = document.getElementById('option-list');
        const status = document.getElementById('reorder-status');
        if (!list || !window.Sortable) return;

        Sortable.create(list, {
            handle: '.drag-handle',
            animation: 150,
            onEnd: function () {
                const ids = Array.from(list.querySelectorAll('li[data-id]')).map(li => li.dataset.id);
                list.querySelectorAll('li[data-id] .position').forEach((el, i) => { el.textContent = i + 1; });
                status.textContent = 'Saving order...';

                fetch(@json(route('master-options.reorder')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token()),
                    },
                    body: JSON.stringify({ type: @json($type), ids: ids }),
                })
                .then(r => { if (!r.ok) throw new Error(); return r.json(); })
                .then(() => { status.textContent = 'Order saved.'; })
                .catch(() => { status.textContent = 'Could not save the order. Please refresh and try again.'; });
            },
        });
    })();
</script>
@endpush
