{{--
    Loading popup for "Download Defect Photos (ZIP)". The server builds the ZIP
    in the background; this popup starts it, shows the real progress while
    polling, then downloads the finished file in a hidden frame. When the box
    is hidden, a small pill in the corner (and the browser tab title) keeps
    showing the progress; it also comes back if the page is opened again.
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

    .pz-pill { position: fixed; right: 16px; bottom: 16px; z-index: 9998; display: none; align-items: center; gap: 12px; max-width: calc(100vw - 32px); padding: 10px 16px 10px 10px; border-radius: 16px; background: #fff; border: 1px solid #a7f3d0; box-shadow: 0 10px 30px rgba(0, 0, 0, .18); cursor: pointer; text-align: left; }
    .pz-pill.is-shown { display: flex; }
    .pz-pill:hover { background: #f0fdf4; }
    .pz-ring { --p: 0; position: relative; flex: none; width: 44px; height: 44px; border-radius: 50%; background: conic-gradient(#10b981 calc(var(--p) * 1%), #d1fae5 0); }
    .pz-ring::after { content: ''; position: absolute; inset: 5px; border-radius: 50%; background: #fff; }
    .pz-ring span { position: absolute; inset: 0; z-index: 1; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 800; color: #065f46; }
    .pz-pill-title { font-size: 13px; font-weight: 800; color: #1f2937; }
    .pz-pill-sub { font-size: 12px; color: #6b7280; }
    .pz-pill.is-ready { border-color: #6ee7b7; background: #ecfdf5; }
    .pz-pill.is-failed { border-color: #fecaca; background: #fef2f2; }
    .pz-pill.is-failed .pz-ring { background: #fecaca; }
    .pz-pill.is-failed .pz-ring span { color: #b91c1c; }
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
<button type="button" class="pz-pill" id="photoZipPill" aria-live="polite">
    <div class="pz-ring" id="photoZipRing"><span id="photoZipRingText">0%</span></div>
    <div>
        <div class="pz-pill-title" id="photoZipPillTitle">Preparing defect photos</div>
        <div class="pz-pill-sub" id="photoZipPillSub"></div>
    </div>
</button>
<iframe id="photoZipFrame" title="Photo download" style="display:none"></iframe>

@push('scripts')
<script>
(function () {
    const btn = document.getElementById('photoZipBtn');
    if (!btn) return;
    const $ = function (id) { return document.getElementById(id); };
    const popup = $('photoZipPopup'), wave = $('photoZipWave'), icon = $('photoZipIcon');
    const title = $('photoZipTitle'), progress = $('photoZipProgress'), text = $('photoZipText');
    const closeBtn = $('photoZipClose'), frame = $('photoZipFrame');
    const pill = $('photoZipPill'), ring = $('photoZipRing'), ringText = $('photoZipRingText');
    const pillTitle = $('photoZipPillTitle'), pillSub = $('photoZipPillSub');
    const btnLabel = btn.querySelector('span');
    const BTN_TEXT = btnLabel.textContent;
    const PAGE_TITLE = document.title;
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const SIZE = 140;

    // pillKind: '' while working, 'ready' or 'failed' once it has ended.
    let running = false, timer = null, failures = 0, readyUrl = null, pillKind = '';

    function isOpen() { return popup.classList.contains('is-open'); }

    function setLevel(pct) {
        // The wave's top edge sits at the water line; it overshoots a little so the crest shows.
        wave.style.top = (SIZE - SIZE * Math.max(3, Math.min(100, pct)) / 100 - 10) + 'px';
    }

    function setPill(kind, pct, titleText, sub) {
        pillKind = kind || '';
        pill.classList.remove('is-ready', 'is-failed');
        if (kind) pill.classList.add('is-' + kind);
        ring.style.setProperty('--p', Math.floor(pct));
        ringText.innerHTML = kind === 'ready' ? '<i class="fa-solid fa-check"></i>'
            : kind === 'failed' ? '<i class="fa-solid fa-xmark"></i>' : Math.floor(pct) + '%';
        pillTitle.textContent = titleText;
        pillSub.textContent = sub;
    }

    function showPill() { if (running || readyUrl || pillKind) pill.classList.add('is-shown'); }
    function hidePill() { pill.classList.remove('is-shown'); }

    function resetLabels() {
        btnLabel.textContent = BTN_TEXT;
        document.title = PAGE_TITLE;
    }

    // Progress everywhere: the big popup, the corner pill, the button and the tab title.
    function show(state) {
        const pct = state.total ? state.done / state.total * 100 : 0;
        const line = state.done + ' of ' + state.total + ' photos';
        setLevel(pct);
        progress.textContent = line + ' (' + Math.floor(pct) + '%)';
        setPill('', pct, 'Preparing defect photos', line + ' - click to view');
        btnLabel.textContent = 'Preparing photos... ' + Math.floor(pct) + '%';
        document.title = '(' + Math.floor(pct) + '%) ' + PAGE_TITLE;
    }

    function download(url) {
        frame.src = url;
        readyUrl = null;
        running = false;
        setLevel(100);
        icon.className = 'fa-solid fa-check';
        title.textContent = 'Download started';
        progress.textContent = '';
        text.textContent = 'Check your Downloads folder.';
        closeBtn.textContent = 'Close';
        setPill('ready', 100, 'Download started', 'Check your Downloads folder');
        btnLabel.textContent = BTN_TEXT;
        document.title = '(Done) ' + PAGE_TITLE;
        if (!isOpen()) showPill();
        setTimeout(function () {
            popup.classList.remove('is-open');
            hidePill();
            pillKind = '';
            resetLabels();
        }, 6000);
    }

    function finish(kind, extra) {
        clearTimeout(timer);
        running = false;
        resetLabels();
        setLevel(0);
        progress.textContent = '';
        icon.className = 'fa-solid fa-triangle-exclamation';
        title.textContent = kind === 'empty' ? 'No photos to download' : 'Something went wrong';
        text.textContent = kind === 'empty'
            ? 'This inspection has no defect photos yet.'
            : (extra || 'The photos could not be prepared. Please try again.');
        closeBtn.textContent = 'Close';
        setPill('failed', 0, title.textContent, 'Click for details');
        if (!isOpen()) showPill();
    }

    function open() {
        popup.classList.add('is-open');
        hidePill();
    }

    function close() {
        popup.classList.remove('is-open');
        if (pillKind === 'failed') {
            // The user has seen the error; nothing left to show.
            pillKind = '';
            return;
        }
        showPill();
    }

    function handle(state, auto) {
        if (state.status === 'working') {
            show(state);
            timer = setTimeout(function () { poll(state.status_url); }, 1500);
        } else if (state.status === 'ready') {
            clearTimeout(timer);
            running = false;
            if (auto) {
                download(state.download_url);
            } else {
                // Found ready when the page was opened again: let the user choose to download.
                readyUrl = state.download_url;
                setPill('ready', 100, 'Defect photos are ready', 'Click to download the ZIP');
                showPill();
            }
        } else if (state.status === 'expired') {
            finish('failed', 'This download was replaced or has expired. Please press the button again.');
        } else {
            finish(state.status);
        }
    }

    function poll(url) {
        fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (state) { failures = 0; handle(state, true); })
            .catch(function () {
                // A brief network blip should not end the wait; give up after about a minute.
                if (++failures > 40) return finish('failed');
                timer = setTimeout(function () { poll(url); }, 1500);
            });
    }

    function prepare() {
        setLevel(3);
        icon.className = 'fa-solid fa-file-zipper';
        title.textContent = 'Preparing defect photos';
        text.textContent = 'Large inspections can take a few minutes. You can hide this box or switch tabs: the progress stays in the corner of this page and in the tab title.';
        closeBtn.style.display = 'inline-block';
        closeBtn.textContent = 'Hide';
    }

    btn.addEventListener('click', function (e) {
        e.preventDefault();
        if (readyUrl) return download(readyUrl);
        if (running) return open();
        running = true;
        failures = 0;
        prepare();
        progress.textContent = 'Starting...';
        setPill('', 0, 'Preparing defect photos', 'Starting...');
        open();

        fetch(btn.dataset.start, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            credentials: 'same-origin',
        })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (state) { handle(state, true); })
            .catch(function () { finish('failed'); });
    });

    pill.addEventListener('click', function () {
        if (readyUrl) return download(readyUrl);
        open();
    });
    closeBtn.addEventListener('click', close);

    // Opened again while photos are still being prepared (or are ready): pick it up.
    let resume = null;
    try { resume = JSON.parse(btn.dataset.resume || 'null'); } catch (e) { resume = null; }
    if (resume) {
        prepare();
        if (resume.status === 'working') running = true;
        handle(resume, false);
        showPill();
    }
})();
</script>
@endpush
