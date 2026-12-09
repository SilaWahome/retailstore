<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Fingerprint Attendance Kiosk - {{ $tenantName }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo.svg') }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="{{ $brandColor }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
    <style>
        :root {
            --brand: {{ $brandColor }};
            --bg: #070b14;
            --card: rgba(15, 23, 42, 0.88);
            --border: rgba(148, 163, 184, 0.16);
            --text: #f8fafc;
            --muted: #94a3b8;
            --emerald: #10b981;
            --amber: #f59e0b;
            --rose: #ef4444;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100dvh;
            background: radial-gradient(circle at 20% 10%, rgba(16, 185, 129, 0.12), transparent 45%),
                        radial-gradient(circle at 80% 90%, rgba(139, 92, 246, 0.16), transparent 50%),
                        var(--bg);
            color: var(--text);
            font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            display: flex;
            flex-direction: column;
        }
        .kiosk-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 0.75rem;
            padding: 0.9rem 1.5rem;
            border-bottom: 1px solid var(--border);
            background: rgba(7, 11, 20, 0.85);
            backdrop-filter: blur(12px);
        }
        .kiosk-brand {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        .kiosk-logo {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: linear-gradient(135deg, var(--brand), #10b981);
            display: grid;
            place-items: center;
            font-weight: 900;
            font-size: 1.15rem;
            color: #fff;
        }
        .pill-group {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.5rem;
        }
        .pill {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.38rem 0.75rem;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 700;
            border: 1px solid var(--border);
            background: rgba(30, 41, 59, 0.7);
            color: var(--text);
        }
        .pill.ok {
            background: rgba(16, 185, 129, 0.14);
            border-color: rgba(16, 185, 129, 0.4);
            color: #34d399;
        }
        .pill.warn {
            background: rgba(245, 158, 11, 0.14);
            border-color: rgba(245, 158, 11, 0.4);
            color: #fbbf24;
        }
        .pill.bad {
            background: rgba(239, 68, 68, 0.14);
            border-color: rgba(239, 68, 68, 0.4);
            color: #f87171;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            padding: 0.48rem 0.85rem;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: rgba(30, 41, 59, 0.85);
            color: var(--text);
            font-size: 0.8rem;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            transition: transform 0.15s ease, background 0.15s ease;
        }
        .btn:hover { background: rgba(51, 65, 85, 0.9); }
        .btn:active { transform: scale(0.98); }
        .btn.primary {
            background: #10b981;
            border-color: #10b981;
            color: #052e16;
        }
        .btn.primary:hover { background: #34d399; }

        .kiosk-main {
            flex: 1;
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(300px, 0.9fr);
            gap: 1.5rem;
            padding: 1.5rem;
            max-width: 1440px;
            width: 100%;
            margin: 0 auto;
            align-items: stretch;
        }
        @media (max-width: 960px) {
            .kiosk-main { grid-template-columns: 1fr; }
        }
        .card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 1.75rem;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
        }
        .scanner-card {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            gap: 1.35rem;
            min-height: 460px;
        }
        .orb-wrap {
            position: relative;
            width: 220px;
            height: 220px;
            display: grid;
            place-items: center;
        }
        .orb-ring {
            position: absolute;
            inset: 0;
            border-radius: 50%;
            border: 4px solid rgba(16, 185, 129, 0.15);
            border-top-color: #10b981;
            border-right-color: rgba(16, 185, 129, 0.55);
            animation: kioskSpin 2.2s linear infinite;
        }
        .orb-ring.verifying {
            border-color: rgba(245, 158, 11, 0.18);
            border-top-color: #f59e0b;
            border-right-color: #fbbf24;
            animation-duration: 0.75s;
        }
        .orb-ring.success {
            border-color: #10b981;
            animation: none;
            box-shadow: 0 0 36px rgba(16, 185, 129, 0.4);
        }
        .orb-ring.cooldown {
            border-color: #f59e0b;
            animation: none;
            box-shadow: 0 0 28px rgba(245, 158, 11, 0.35);
        }
        .orb-ring.error, .orb-ring.offline {
            border-color: #ef4444;
            animation: none;
            box-shadow: 0 0 28px rgba(239, 68, 68, 0.3);
        }
        .orb-ring.paused {
            border-color: rgba(148, 163, 184, 0.35);
            animation: none;
        }
        .orb-core {
            width: 170px;
            height: 170px;
            border-radius: 50%;
            background: rgba(15, 23, 42, 0.96);
            border: 1px solid var(--border);
            display: grid;
            place-items: center;
            color: #34d399;
            transition: color 0.2s ease, transform 0.2s ease;
        }
        .orb-core.verifying { color: #fbbf24; transform: scale(1.03); }
        .orb-core.error, .orb-core.offline { color: #f87171; }
        .orb-core.paused { color: var(--muted); }
        @keyframes kioskSpin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        @media (prefers-reduced-motion: reduce) {
            .orb-ring, .orb-ring.verifying { animation: none; }
        }
        .status-title {
            margin: 0;
            font-size: clamp(1.4rem, 2.5vw, 2rem);
            font-weight: 800;
            letter-spacing: -0.02em;
        }
        .status-sub {
            margin: 0;
            max-width: 520px;
            color: var(--muted);
            font-size: 0.98rem;
            line-height: 1.5;
        }
        .result-banner {
            width: 100%;
            max-width: 540px;
            border-radius: 14px;
            padding: 1rem 1.25rem;
            border: 1px solid var(--border);
            background: rgba(30, 41, 59, 0.6);
            text-align: left;
            display: none;
        }
        .result-banner.visible { display: block; }
        .result-banner.success {
            background: rgba(16, 185, 129, 0.14);
            border-color: rgba(16, 185, 129, 0.45);
        }
        .result-banner.cooldown {
            background: rgba(245, 158, 11, 0.14);
            border-color: rgba(245, 158, 11, 0.45);
        }
        .result-banner.error {
            background: rgba(239, 68, 68, 0.14);
            border-color: rgba(239, 68, 68, 0.45);
        }
        .feed-card {
            display: flex;
            flex-direction: column;
            min-height: 460px;
            max-height: calc(100dvh - 125px);
        }
        .feed-list {
            flex: 1;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 0.65rem;
            margin-top: 0.9rem;
            padding-right: 0.25rem;
            scrollbar-width: thin;
            scrollbar-color: rgba(148, 163, 184, 0.4) transparent;
        }
        .feed-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.75rem 0.9rem;
            border-radius: 12px;
            background: rgba(30, 41, 59, 0.55);
            border: 1px solid var(--border);
        }
        .feed-name {
            font-weight: 700;
            font-size: 0.92rem;
            color: var(--text);
        }
        .feed-meta {
            font-size: 0.76rem;
            color: var(--muted);
            margin-top: 0.15rem;
        }
        .tag {
            font-size: 0.68rem;
            font-weight: 800;
            padding: 0.2rem 0.55rem;
            border-radius: 999px;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .tag.present { background: rgba(16, 185, 129, 0.16); color: #34d399; }
        .tag.late { background: rgba(245, 158, 11, 0.18); color: #fbbf24; }
        .tag.out { background: rgba(99, 102, 241, 0.18); color: #a5b4fc; }
    </style>
</head>
<body>
    <header class="kiosk-topbar">
        <div class="kiosk-brand">
            <div class="kiosk-logo">{{ strtoupper(substr($tenantName, 0, 1)) }}</div>
            <div>
                <div style="font-weight: 800; font-size: 1rem;">{{ $tenantName }} — Fingerprint Attendance Kiosk</div>
                <div style="font-size: 0.76rem; color: var(--muted);">Dedicated hands-free rotating scanner • Attendance only (no system login)</div>
            </div>
        </div>

        <div class="pill-group">
            <span class="pill ok">Hours: {{ $officeHoursLabel }}</span>
            <span class="pill" id="kiosk-clock">{{ now()->format('D, d M Y H:i:s') }} EAT</span>
            <span class="pill warn" id="bridge-status-pill">Checking Scanner…</span>
        </div>

        <div class="pill-group">
            <button type="button" class="btn" id="btn-toggle-sound">🔊 Sound On</button>
            <button type="button" class="btn" id="btn-toggle-pause">⏸ Pause Auto-Scan</button>
            <button type="button" class="btn" id="btn-fullscreen">⛶ Fullscreen</button>
            <a href="{{ $isLoggedIn ? route('attendance.biometrics.index') : route('login') }}" class="btn">
                ← {{ $isLoggedIn ? 'Biometrics' : 'Back to Login' }}
            </a>
        </div>
    </header>

    <main class="kiosk-main">
        <section class="card scanner-card">
            <div class="orb-wrap">
                <div class="orb-ring" id="orb-ring"></div>
                <div class="orb-core" id="orb-core">
                    <svg width="78" height="78" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 10a2 2 0 0 0-2 2c0 1.02-.1 2.51-.26 4"/>
                        <path d="M14 13.12c0 2.38 0 6.38-1 8.88"/>
                        <path d="M17.29 21.02c.12-.6.43-2.3.5-3.02"/>
                        <path d="M2 12a10 10 0 0 1 18-6"/>
                        <path d="M2 16h.01"/>
                        <path d="M21.8 16c.2-2 .131-5.354 0-6"/>
                        <path d="M5 19.5C5.5 18 6 15 6 12a6 6 0 0 1 .34-2"/>
                        <path d="M8.65 22c.21-.66.45-1.32.57-2"/>
                        <path d="M9 6.8a6 6 0 0 1 9 5.2v2"/>
                    </svg>
                </div>
            </div>

            <div>
                <h1 class="status-title" id="status-title">Starting Scanner…</h1>
                <p class="status-sub" id="status-sub">Connecting to ZKTeco USB Fingerprint Bridge on this PC.</p>
            </div>

            <div class="result-banner" id="result-banner">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                    <strong id="banner-name" style="font-size: 1.1rem;"></strong>
                    <span class="tag present" id="banner-tag"></span>
                </div>
                <div id="banner-detail" style="margin-top: 0.4rem; font-size: 0.9rem; color: var(--text);"></div>
                <div id="banner-countdown" style="margin-top: 0.4rem; font-size: 0.78rem; color: var(--muted);"></div>
            </div>

            <div id="offline-help" style="display: none; max-width: 480px; width: 100%;">
                <a href="/downloads/LuxeShop-ZKTeco-Bridge-Windows.zip" class="btn primary" style="width: 100%; padding: 0.65rem 1rem;">
                    ⬇ Download Free ZKTeco Bridge Installer (Windows)
                </a>
                <p style="font-size: 0.76rem; color: var(--muted); margin: 0.5rem 0 0 0;">
                    Unzip and run <strong>Install-AutoStart.bat</strong> once on this counter PC. This kiosk will auto-reconnect as soon as it starts.
                </p>
            </div>

            <div style="display: flex; gap: 0.65rem; flex-wrap: wrap; justify-content: center;">
                <button type="button" class="btn" id="btn-scan-now">↻ Scan Immediately</button>
                <button type="button" class="btn" id="btn-upload-test">📁 Upload Test Image</button>
                <input type="file" id="kiosk-file-input" accept="image/png,image/bmp,image/jpeg,image/webp" style="display: none;">
            </div>
        </section>

        <aside class="card feed-card">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.5rem;">
                <div>
                    <h2 style="margin: 0; font-size: 1.05rem; font-weight: 800;">Today's Rotating Check-In Log</h2>
                    <p style="margin: 0.2rem 0 0 0; font-size: 0.76rem; color: var(--muted);">
                        {{ $isLoggedIn ? 'Live shift activity for ' . $tenantName : 'Live punches captured during this kiosk session' }}
                    </p>
                </div>
                <span class="pill" id="punch-counter">{{ $recentPunches->count() }} punch(es)</span>
            </div>

            <div class="feed-list" id="feed-list">
                @forelse($recentPunches as $att)
                    @php
                        $staffName = $att->user?->name ?? $att->fingerprintTemplate?->person_name ?? ('Staff #' . ($att->user_id ?? $att->id));
                        $isOut = !empty($att->check_out);
                        $badgeClass = $isOut ? 'out' : ($att->status === 'late' ? 'late' : 'present');
                        $badgeLabel = $isOut ? 'CHECKED OUT' : strtoupper($att->status ?? 'PRESENT');
                    @endphp
                    <div class="feed-item">
                        <div>
                            <div class="feed-name">{{ $staffName }}</div>
                            <div class="feed-meta">
                                In: {{ $att->check_in ?? '-' }}
                                @if($att->clock_in_method) • {{ strtoupper($att->clock_in_method) }} @endif
                                @if($att->check_out) • Out: {{ $att->check_out }} ({{ number_format((float) $att->hours_worked, 2) }}h) @endif
                            </div>
                        </div>
                        <span class="tag {{ $badgeClass }}">{{ $badgeLabel }}</span>
                    </div>
                @empty
                    <div id="feed-empty" style="text-align: center; color: var(--muted); padding: 2.5rem 1rem; font-size: 0.86rem;">
                        Waiting for the first fingerprint scan…
                    </div>
                @endforelse
            </div>
        </aside>
    </main>

    <script src="{{ asset('vendor/zkteco/zkteco.sdk.js') }}"></script>
    <script>
        (function () {
            const KIOSK_ENDPOINT = @json(route('attendance.kiosk_checkin'));
            const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').content;
            const TIMEZONE = @json($timezone);
            const COOLDOWN_SECONDS = 60;
            const RESET_SECONDS = 4;

            const orbRing = document.getElementById('orb-ring');
            const orbCore = document.getElementById('orb-core');
            const statusTitle = document.getElementById('status-title');
            const statusSub = document.getElementById('status-sub');
            const resultBanner = document.getElementById('result-banner');
            const bannerName = document.getElementById('banner-name');
            const bannerTag = document.getElementById('banner-tag');
            const bannerDetail = document.getElementById('banner-detail');
            const bannerCountdown = document.getElementById('banner-countdown');
            const offlineHelp = document.getElementById('offline-help');
            const bridgePill = document.getElementById('bridge-status-pill');
            const feedList = document.getElementById('feed-list');
            const punchCounter = document.getElementById('punch-counter');
            const kioskClock = document.getElementById('kiosk-clock');

            const btnSound = document.getElementById('btn-toggle-sound');
            const btnPause = document.getElementById('btn-toggle-pause');
            const btnFullscreen = document.getElementById('btn-fullscreen');
            const btnScanNow = document.getElementById('btn-scan-now');
            const btnUploadTest = document.getElementById('btn-upload-test');
            const fileInput = document.getElementById('kiosk-file-input');

            let isPaused = false;
            let soundEnabled = true;
            let isDestroyed = false;
            let activeAbort = null;
            let punchTotal = {{ $recentPunches->count() }};
            let audioCtx = null;

            const savedCustomUrl = (localStorage.getItem('luxeshop_fp_custom_url') || '').trim().replace(/\/+$/, '');
            const bridgeBaseUrl = (savedCustomUrl && savedCustomUrl.indexOf('http') === 0 && !/\/capture$/i.test(savedCustomUrl))
                ? savedCustomUrl
                : 'http://127.0.0.1:8081';

            function updateClock() {
                try {
                    const fmt = new Intl.DateTimeFormat('en-GB', {
                        timeZone: TIMEZONE,
                        weekday: 'short',
                        day: '2-digit',
                        month: 'short',
                        year: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit',
                        second: '2-digit',
                        hour12: false,
                    });
                    kioskClock.textContent = fmt.format(new Date()) + ' EAT';
                } catch (_err) {
                    kioskClock.textContent = new Date().toLocaleTimeString();
                }
            }
            updateClock();
            setInterval(updateClock, 1000);

            function playBeep(ok) {
                if (!soundEnabled) return;
                try {
                    const Ctx = window.AudioContext || window.webkitAudioContext;
                    if (!Ctx) return;
                    if (!audioCtx) audioCtx = new Ctx();
                    if (audioCtx.state === 'suspended') audioCtx.resume();
                    const osc = audioCtx.createOscillator();
                    const gain = audioCtx.createGain();
                    osc.type = ok ? 'sine' : 'triangle';
                    osc.frequency.setValueAtTime(ok ? 880 : 320, audioCtx.currentTime);
                    if (ok) {
                        osc.frequency.setValueAtTime(1174, audioCtx.currentTime + 0.08);
                    }
                    gain.gain.setValueAtTime(0.08, audioCtx.currentTime);
                    gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + 0.25);
                    osc.connect(gain);
                    gain.connect(audioCtx.destination);
                    osc.start();
                    osc.stop(audioCtx.currentTime + 0.26);
                } catch (_ignored) {}
            }

            function setState(mode, title, sub) {
                orbRing.className = 'orb-ring ' + (mode === 'listening' ? '' : mode);
                orbCore.className = 'orb-core ' + (mode === 'listening' ? '' : mode);
                statusTitle.textContent = title;
                statusSub.textContent = sub;
                offlineHelp.style.display = mode === 'offline' ? 'block' : 'none';
            }

            function showBanner(kind, name, tagText, tagClass, detailText) {
                resultBanner.className = 'result-banner visible ' + kind;
                bannerName.textContent = name || '';
                bannerTag.className = 'tag ' + (tagClass || 'present');
                bannerTag.textContent = tagText || '';
                bannerDetail.textContent = detailText || '';
                bannerCountdown.textContent = '';
            }

            function hideBanner() {
                resultBanner.className = 'result-banner';
                bannerCountdown.textContent = '';
            }

            function prependFeedItem(data) {
                const empty = document.getElementById('feed-empty');
                if (empty) empty.remove();

                const isOut = data.status === 'checked_out';
                const tagClass = isOut ? 'out' : (data.attendance_status === 'late' ? 'late' : 'present');
                const tagLabel = isOut
                    ? 'CHECKED OUT'
                    : (data.status === 'cooldown' ? 'JUST CHECKED IN' : (data.attendance_status || 'PRESENT').toUpperCase());

                const item = document.createElement('div');
                item.className = 'feed-item';

                const left = document.createElement('div');
                const nameEl = document.createElement('div');
                nameEl.className = 'feed-name';
                nameEl.textContent = data.person_name || 'Staff Member';

                const metaEl = document.createElement('div');
                metaEl.className = 'feed-meta';
                const parts = [];
                if (data.check_in) parts.push('In: ' + data.check_in);
                if (data.clock_in_method) parts.push(String(data.clock_in_method).toUpperCase());
                if (data.check_out) parts.push('Out: ' + data.check_out);
                if (data.hours_worked !== undefined && data.hours_worked !== null) parts.push(data.hours_worked + 'h');
                metaEl.textContent = parts.join(' • ');

                left.appendChild(nameEl);
                left.appendChild(metaEl);

                const badge = document.createElement('span');
                badge.className = 'tag ' + tagClass;
                badge.textContent = tagLabel;

                item.appendChild(left);
                item.appendChild(badge);
                feedList.prepend(item);

                if (data.status === 'checked_in' || data.status === 'checked_out') {
                    punchTotal += 1;
                    punchCounter.textContent = punchTotal + ' punch(es)';
                }
            }

            function sleep(ms) {
                return new Promise((resolve) => setTimeout(resolve, ms));
            }

            async function countdownWait(seconds) {
                for (let s = seconds; s > 0; s--) {
                    if (isPaused || isDestroyed) return;
                    bannerCountdown.textContent = 'Ready for next staff member in ' + s + 's…';
                    await sleep(1000);
                }
            }

            async function checkBridgeHealth() {
                try {
                    const res = await fetch(bridgeBaseUrl + '/info', { cache: 'no-store' });
                    const data = await res.json().catch(() => ({}));
                    if (res.ok && data.ret === 0) {
                        const count = Number(data.device_count || 0);
                        bridgePill.className = count > 0 ? 'pill ok' : 'pill warn';
                        bridgePill.textContent = count > 0
                            ? '● Scanner Ready (' + count + ')'
                            : '● Bridge Online (Plug USB Scanner)';
                        return { online: true, deviceCount: count, message: data.message };
                    }
                    bridgePill.className = 'pill bad';
                    bridgePill.textContent = '● Scanner Error';
                    return { online: true, deviceCount: 0, message: data.message || 'USB scanner error.' };
                } catch (_err) {
                    bridgePill.className = 'pill bad';
                    bridgePill.textContent = '○ Bridge Offline';
                    return { online: false, deviceCount: 0, message: 'Local ZKTeco bridge not reachable at ' + bridgeBaseUrl };
                }
            }

            async function captureOneCycle() {
                if (savedCustomUrl && (/^wss?:/i.test(savedCustomUrl) || /\/capture$/i.test(savedCustomUrl))) {
                    return await window.ZKTecoSDK.captureFingerprint({
                        baseUrl: savedCustomUrl,
                        timeoutMs: 8000,
                    });
                }

                activeAbort = new AbortController();
                const timer = setTimeout(() => {
                    if (activeAbort) activeAbort.abort();
                }, 11000);

                try {
                    const res = await fetch(bridgeBaseUrl + '/capture?timeout=8000', {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
                        body: JSON.stringify({ Timeout: 8000, ImageFormat: 'PNG' }),
                        signal: activeAbort.signal,
                    });
                    const data = await res.json().catch(() => ({}));

                    if (res.status === 408 || data.ret === -5 || /timed out/i.test(data.message || '')) {
                        return { timeout: true };
                    }
                    if (!res.ok || data.ret !== 0) {
                        const err = new Error(data.message || 'ZKTeco USB capture failed (' + res.status + ').');
                        err.httpStatus = res.status;
                        throw err;
                    }
                    const img = window.ZKTecoSDK.extractImage(data);
                    if (!img) {
                        throw new Error('Bridge returned an empty fingerprint frame.');
                    }
                    return { base64: img.base64 };
                } finally {
                    clearTimeout(timer);
                    activeAbort = null;
                }
            }

            async function submitFingerprint({ imageBase64, file }) {
                setState('verifying', 'Verifying Fingerprint…', 'Matching template with AFIS server. Keep finger still.');
                const fd = new FormData();
                fd.append('kiosk_cooldown_seconds', String(COOLDOWN_SECONDS));
                if (imageBase64) fd.append('image_base64', imageBase64);
                if (file) fd.append('fingerprint_image', file);

                const res = await fetch(KIOSK_ENDPOINT, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': CSRF_TOKEN,
                        Accept: 'application/json',
                    },
                    body: fd,
                });

                if (res.status === 419) {
                    window.location.reload();
                    return;
                }

                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    playBeep(false);
                    setState('error', 'Not Recognized', data.message || 'Fingerprint not recognized.');
                    showBanner('error', 'Try Again', 'NO MATCH', 'late', data.message || 'Place finger cleanly on the sensor and try again.');
                    await countdownWait(3);
                    hideBanner();
                    return;
                }

                playBeep(true);
                if (data.status === 'cooldown') {
                    setState('cooldown', 'Already Checked In', 'Next staff member may place their finger on the scanner.');
                    showBanner('cooldown', data.person_name, 'COOLDOWN', 'late', data.message);
                } else if (data.status === 'already_completed') {
                    setState('cooldown', 'Shift Already Completed', data.message);
                    showBanner('cooldown', data.person_name, 'COMPLETED', 'out', data.message);
                } else {
                    const titleText = data.status === 'checked_out' ? 'Goodbye — Checked Out!' : 'Welcome — Attendance Recorded!';
                    const tagClass = data.status === 'checked_out' ? 'out' : (data.attendance_status === 'late' ? 'late' : 'present');
                    const tagLabel = data.status === 'checked_out' ? 'CHECKED OUT' : (data.attendance_status || 'PRESENT').toUpperCase();
                    setState('success', titleText, 'Remove your finger — rotating to next staff member.');
                    showBanner('success', data.person_name, tagLabel, tagClass, data.message);
                    prependFeedItem(data);
                }

                await countdownWait(RESET_SECONDS);
                hideBanner();
            }

            async function rotatingLoop() {
                while (!isDestroyed) {
                    if (isPaused) {
                        setState('paused', 'Auto-Scan Paused', 'Click "Resume Auto-Scan" whenever you are ready to accept staff punches.');
                        await sleep(400);
                        continue;
                    }

                    const health = await checkBridgeHealth();
                    if (!health.online) {
                        setState('offline', 'Scanner Bridge Offline', 'Waiting for LuxeShopZKTecoBridge on this PC (auto-checking every 3s)…');
                        await sleep(3000);
                        continue;
                    }

                    if (health.deviceCount <= 0 && (!savedCustomUrl || savedCustomUrl.indexOf('http') === 0)) {
                        setState('offline', 'Plug In ZKTeco USB Scanner', health.message || 'Bridge is online, waiting for USB reader…');
                        await sleep(2500);
                        continue;
                    }

                    setState('listening', 'Ready — Place Finger on Scanner', 'Auto-rotating hands-free attendance kiosk is listening for the next employee.');
                    try {
                        const sample = await captureOneCycle();
                        if (isPaused || isDestroyed) continue;
                        if (sample && sample.timeout) {
                            continue;
                        }
                        if (sample && sample.base64) {
                            await submitFingerprint({ imageBase64: sample.base64 });
                        }
                    } catch (err) {
                        if (err && err.name === 'AbortError') {
                            continue;
                        }
                        playBeep(false);
                        setState('error', 'Scanner Wait / Error', err.message || 'Unable to capture fingerprint.');
                        await sleep(2500);
                    }
                }
            }

            btnSound.addEventListener('click', () => {
                soundEnabled = !soundEnabled;
                btnSound.textContent = soundEnabled ? '🔊 Sound On' : '🔇 Sound Off';
            });

            btnPause.addEventListener('click', () => {
                isPaused = !isPaused;
                btnPause.textContent = isPaused ? '▶ Resume Auto-Scan' : '⏸ Pause Auto-Scan';
                if (isPaused && activeAbort) {
                    activeAbort.abort();
                }
            });

            btnFullscreen.addEventListener('click', () => {
                if (!document.fullscreenElement) {
                    document.documentElement.requestFullscreen().catch(() => null);
                } else {
                    document.exitFullscreen().catch(() => null);
                }
            });

            btnScanNow.addEventListener('click', () => {
                if (activeAbort) activeAbort.abort();
                if (isPaused) {
                    isPaused = false;
                    btnPause.textContent = '⏸ Pause Auto-Scan';
                }
            });

            btnUploadTest.addEventListener('click', () => fileInput.click());
            fileInput.addEventListener('change', async () => {
                const file = fileInput.files && fileInput.files[0];
                fileInput.value = '';
                if (!file) return;
                const prevPaused = isPaused;
                isPaused = true;
                if (activeAbort) activeAbort.abort();
                try {
                    await submitFingerprint({ file });
                } finally {
                    isPaused = prevPaused;
                }
            });

            window.addEventListener('beforeunload', () => {
                isDestroyed = true;
                if (activeAbort) activeAbort.abort();
            });

            rotatingLoop();
        })();
    </script>
</body>
</html>
