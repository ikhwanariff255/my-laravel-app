{{--
    Loading popup for "Download Defect Photos (ZIP)". The ZIP is fetched in a
    hidden frame so the page stays put; the server answers with a status
    cookie (ready / busy / empty) that tells the popup when to close.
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
    const text = document.getElementById('photoZipText');
    const closeBtn = document.getElementById('photoZipClose');
    const frame = document.getElementById('photoZipFrame');
    const COOKIE = 'defect_photos_status';
    const SIZE = 140;

    let running = false, token = null, timer = null, started = 0, expected = 10;

    function setLevel(pct) {
        // The wave's top edge sits at the water line; it overshoots a little so the crest shows.
        wave.style.top = (SIZE - SIZE * pct / 100 - 10) + 'px';
    }

    function readStatus() {
        const m = document.cookie.match(new RegExp('(?:^|; )' + COOKIE + '=([^;]*)'));
        if (!m) return null;
        const [t, s] = decodeURIComponent(m[1]).split(':');
        return t === token ? s : null;
    }

    function clearStatus() {
        document.cookie = COOKIE + '=; Max-Age=0; path=/';
    }

    function finish(kind) {
        clearInterval(timer);
        running = false;
        clearStatus();
        if (kind === 'ready') {
            setLevel(100);
            icon.className = 'fa-solid fa-check';
            title.textContent = 'Download started';
            text.textContent = 'Check your Downloads folder.';
            setTimeout(close, 1500);
            return;
        }
        setLevel(0);
        icon.className = 'fa-solid fa-triangle-exclamation';
        title.textContent = {
            busy: 'Already being prepared',
            empty: 'No photos to download',
        }[kind] || 'Something went wrong';
        text.textContent = {
            busy: 'These photos are already being prepared from another tab or click. Please wait for that download to finish.',
            empty: 'This inspection has no defect photos yet.',
        }[kind] || 'The photos could not be prepared. Please try again.';
        closeBtn.style.display = 'inline-block';
    }

    function close() {
        popup.classList.remove('is-open');
        closeBtn.style.display = 'none';
    }

    function tick() {
        const s = readStatus();
        if (s) return finish(s);
        // No real progress from the server, so the water rises towards 90%
        // over the expected time and slows down near the top.
        const t = (Date.now() - started) / 1000;
        setLevel(90 * (1 - Math.exp(-2 * t / expected)));
        if (t > 360) finish('error');
    }

    btn.addEventListener('click', function (e) {
        e.preventDefault();
        if (running) {
            popup.classList.add('is-open');
            return;
        }
        running = true;
        token = Math.random().toString(36).slice(2) + Date.now().toString(36);
        clearStatus();

        const photos = parseInt(btn.dataset.photos || '0', 10);
        expected = Math.max(4, photos * 0.3);
        started = Date.now();
        setLevel(3);
        icon.className = 'fa-solid fa-file-zipper';
        title.textContent = 'Preparing defect photos';
        text.textContent = photos + ' photo(s). This can take a minute. You can switch tabs, but please do not close this page.';
        closeBtn.style.display = 'none';
        popup.classList.add('is-open');

        frame.src = btn.href + (btn.href.includes('?') ? '&' : '?') + 'token=' + token;
        timer = setInterval(tick, 400);
    });

    // A download does not load the frame; an error page does.
    frame.addEventListener('load', function () {
        if (!running || !frame.src) return;
        setTimeout(function () {
            if (running) finish(readStatus() || 'error');
        }, 500);
    });

    closeBtn.addEventListener('click', close);

    // Leaving the page cancels the download: ask first.
    window.addEventListener('beforeunload', function (e) {
        if (running) { e.preventDefault(); e.returnValue = ''; }
    });
})();
</script>
@endpush
