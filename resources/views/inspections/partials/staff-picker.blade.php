{{--
    Searchable staff picker for the inspection forms.
    Needs: $staffs (users), $selected (array of selected user ids).
    Submits the same user_id[] checkboxes as before; the search only hides rows.
--}}
@php($selected = array_map('intval', (array) $selected))
<style>
    .sp-box { border: 1px solid #d1d5db; border-radius: 10px; background: #fff; overflow: hidden; }
    .sp-chips { display: flex; flex-wrap: wrap; gap: 6px; padding: 10px 12px; border-bottom: 1px solid #e5e7eb; background: #f9fafb; min-height: 44px; align-items: center; }
    .sp-chip { display: inline-flex; align-items: center; gap: 6px; padding: 4px 6px 4px 10px; border-radius: 999px; background: #dbeafe; color: #1e40af; font-size: 13px; font-weight: 600; }
    .sp-chip button { width: 20px; height: 20px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; color: #1e40af; font-size: 11px; }
    .sp-chip button:hover { background: #bfdbfe; }
    .sp-none { font-size: 13px; color: #9ca3af; font-style: italic; }
    .sp-search { position: relative; border-bottom: 1px solid #e5e7eb; }
    .sp-search i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #9ca3af; font-size: 14px; }
    .sp-search input { width: 100%; border: 0; padding: 11px 12px 11px 38px; font-size: 14px; outline: none; box-shadow: none; }
    .sp-search input:focus { background: #f8fafc; }
    .sp-list { max-height: 220px; overflow-y: auto; }
    .sp-row { display: flex; align-items: center; gap: 12px; padding: 9px 14px; cursor: pointer; border-bottom: 1px solid #f3f4f6; }
    .sp-row:hover { background: #f8fafc; }
    .sp-row.is-on { background: #eff6ff; }
    .sp-row input { width: 16px; height: 16px; flex: none; }
    .sp-name { font-size: 14px; font-weight: 600; color: #374151; }
    .sp-role { margin-left: auto; font-size: 12px; color: #9ca3af; white-space: nowrap; }
    .sp-empty { display: none; padding: 14px; text-align: center; font-size: 13px; color: #9ca3af; }
    .sp-count { margin-top: 6px; font-size: 12px; color: #6b7280; }
</style>

<div class="sp-box" id="staffPicker">
    <div class="sp-chips" id="staffChips" aria-live="polite"></div>
    <div class="sp-search">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="search" id="staffSearch" placeholder="Search staff by name..." autocomplete="off" aria-label="Search staff by name">
    </div>
    <div class="sp-list" id="staffList">
        @foreach ($staffs as $staff)
            <label class="sp-row" data-name="{{ strtolower($staff->name.' '.$staff->username) }}">
                <input type="checkbox" name="user_id[]" value="{{ $staff->id }}" data-label="{{ $staff->name }}"
                    {{ in_array($staff->id, $selected, true) ? 'checked' : '' }}
                    class="text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                <span class="sp-name">{{ $staff->name }}</span>
                <span class="sp-role">{{ ucwords(str_replace('_', ' ', (string) $staff->role)) }}</span>
            </label>
        @endforeach
        <div class="sp-empty" id="staffEmpty">No staff match your search.</div>
    </div>
</div>
<div class="sp-count" id="staffCount"></div>

<script>
(function () {
    const list = document.getElementById('staffList');
    const search = document.getElementById('staffSearch');
    const chips = document.getElementById('staffChips');
    const count = document.getElementById('staffCount');
    const empty = document.getElementById('staffEmpty');
    const rows = Array.from(list.querySelectorAll('.sp-row'));

    function render() {
        chips.innerHTML = '';
        let n = 0;
        rows.forEach(function (row) {
            const box = row.querySelector('input');
            row.classList.toggle('is-on', box.checked);
            if (!box.checked) return;
            n++;
            const chip = document.createElement('span');
            chip.className = 'sp-chip';
            chip.textContent = box.dataset.label;
            const x = document.createElement('button');
            x.type = 'button';
            x.setAttribute('aria-label', 'Remove ' + box.dataset.label);
            x.innerHTML = '<i class="fa-solid fa-xmark"></i>';
            x.addEventListener('click', function () { box.checked = false; render(); });
            chip.appendChild(x);
            chips.appendChild(chip);
        });
        if (!n) chips.innerHTML = '<span class="sp-none">No staff selected yet</span>';
        count.textContent = n + ' of ' + rows.length + ' staff selected';
    }

    function filter() {
        const q = search.value.trim().toLowerCase();
        let shown = 0;
        rows.forEach(function (row) {
            const hit = !q || row.dataset.name.includes(q);
            row.style.display = hit ? '' : 'none';
            if (hit) shown++;
        });
        empty.style.display = shown ? 'none' : 'block';
    }

    list.addEventListener('change', render);
    search.addEventListener('input', filter);
    // Enter in the search box ticks the only match instead of submitting the form.
    search.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const visible = rows.filter(function (r) { return r.style.display !== 'none'; });
        if (visible.length === 1) {
            const box = visible[0].querySelector('input');
            box.checked = !box.checked;
            search.value = '';
            filter();
            render();
        }
    });
    render();
})();
</script>
