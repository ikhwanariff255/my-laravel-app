{{--
    Loading popup for "Download Defect Photos (ZIP)". The server builds the ZIP
    in the background; this popup starts it, shows the real progress while
    polling, then downloads the finished file in a hidden frame.
--}}
<style>
    .pz-overlay { position: fixed; inset: 0; z-index: 9999; display: none; align-items: center; justify-content: center; padding: 16px; background: rgba(15, 23, 42, .55); backdrop-filter: blur(2px); }
    .pz-overlay.is-open { display: flex; }
    .pz-card { width: 100%; max-width: 360px; background: #fff; border-radius: 20px; padding: 28px 24px 22px; text-align: center; box-shadow: 0 20px 50px rgba(0, 0, 0, .25); }
    .pz-water { position: relative; width: 140px; height: 140px; margin: 0 auto 18px; border-radius: 50%; border: 4px solid #10b981; background: #ecfdf5; overflow: hidden; }
    .pz-wave { position: absolute; left: 50%; width: 320px; height: 320px; margin-left: -160px; top: 140px; transition: top .6s ease-out; }
    .pz-wave::before, .pz-wave::after { content: ''; position: absolute; inset: 0; border-radius: 42%; animation: pz-spin 6s linear infinite; }
    .pz-wave::before { background: rgba(16, 185, 129, .85); }
    .pz-wave::after { background: rgba(52, 211, 153, .45); border-radius: 38%; animation-duration: 9s; top: -8px; }
    .pz-icon { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-size: 34px; color: #065f46; z-index: 1; }
    @keyframes pz-spin { to { transform: rotate(360deg); } }
    .pz-title { font-size: 17px; font-weight: 800; color: #1f2937; }
    .pz-text { margin-top: 6px; font-size: 13px; color: #6b7280; line-height: 1.5; }
    .pz-progress { margin-top: 10px; font-size: 13px; font-weight: 700; color: #047857; }
    .pz-close { margin-top: 16px; display: none; padding: 8px 18px; border-radius: 12px; background: #f3f4f6; color: #374151; font-weight: 700; font-size: 13px; }
    .pz-close:hover { background: #e5e7eb; }
</style>

<div class="pz-overlay" id="photoZipPopup" role="dialog" aria-modal="true" aria-labelledby="photoZipTitle">
    <div class="pz-card">
        <div class="pz-water">
            <div class="pz-wave" id="photoZipWave"></div>
            <div class="pz-icon"><i class="fa-solid fa-file-zipper" id="photoZipIcon"></i></div>
        </div>
        <div class="pz-title" id="photoZipTitle">Preparing defect photos</div>
        <div class="pz-progress" id="photoZipProgress"></div>
        <div class="pz-text" id="photoZipText"></div>
        <button type="button" class="pz-close" id="photoZipClose">Close</button>
    </div>
</div>
<iframe id="photoZipFrame" title="Photo download" style="display:none"></iframe>

@push('scripts')
<script>
(function () {
    const btn = document.getElementById('photoZipBtn');
    if (!btn) return;
    const popup = document.getElementById('photoZipPopup');
    const wave = document.getElementById('photoZipWave');
    const icon = document.getElementById('photoZipIcon');
    const title = document.getElementById('photoZipTitle');
    const progress = document.getElementById('photoZipProgress');
    const text = document.getElementById('photoZipText');
    const closeBtn = document.getElementById('photoZipClose');
    const frame = document.getElementById('photoZipFrame');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const SIZE = 140;

    let running = false, timer = null, failures = 0;

    function setLevel(pct) {
        // The wave's top edge sits at the water line; it overshoots a little so the crest shows.
        wave.style.top = (SIZE - SIZE * Math.max(3, Math.min(100, pct)) / 100 - 10) + 'px';
    }

    function show(state) {
        const pct = state.total ? state.done / state.total * 100 : 0;
        setLevel(pct);
        progress.textContent = state.done + ' of ' + state.total + ' photos (' + Math.floor(pct) + '%)';
    }

    function finish(kind, extra) {
        clearTimeout(timer);
        running = false;
        if (kind === 'ready') {
            setLevel(100);
            icon.className = 'fa-solid fa-check';
            title.textContent = 'Download started';
            progress.textContent = '';
            text.textContent = 'Check your Downloads folder.';
            setTimeout(close, 1800);
            return;
        }
        setLevel(0);
        progress.textContent = '';
        icon.className = 'fa-solid fa-triangle-exclamation';
        title.textContent = kind === 'empty' ? 'No photos to download' : 'Something went wrong';
        text.textContent = kind === 'empty'
            ? 'This inspection has no defect photos yet.'
            : (extra || 'The photos could not be prepared. Please try again.');
        closeBtn.style.display = 'inline-block';
    }

    function close() {
        popup.classList.remove('is-open');
        closeBtn.style.display = 'none';
    }

    function handle(state) {
        if (state.status === 'working') {
            show(state);
            timer = setTimeout(function () { poll(state.status_url); }, 1500);
        } else if (state.status === 'ready') {
            show(state);
            frame.src = state.download_url;
            finish('ready');
        } else if (state.status === 'expired') {
            finish('failed', 'This download was replaced or has expired. Please press the button again.');
        } else {
            finish(state.status);
        }
    }

    function poll(url) {
        fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (state) { failures = 0; handle(state); })
            .catch(function () {
                // A brief network blip should not end the wait; give up after about a minute.
                if (++failures > 40) return finish('failed');
                timer = setTimeout(function () { poll(url); }, 1500);
            });
    }

    btn.addEventListener('click', function (e) {
        e.preventDefault();
        popup.classList.add('is-open');
        if (running) return;
        running = true;
        failures = 0;

        setLevel(3);
        icon.className = 'fa-solid fa-file-zipper';
        title.textContent = 'Preparing defect photos';
        progress.textContent = 'Starting...';
        text.textContent = 'Large inspections can take a few minutes. You can switch tabs or close this box; the photos keep being prepared. Press the button again to come back to it.';
        closeBtn.style.display = 'inline-block';

        fetch(btn.dataset.start, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            credentials: 'same-origin',
        })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(handle)
            .catch(function () { finish('failed'); });
    });

    closeBtn.addEventListener('click', close);
})();
</script>
@endpush
