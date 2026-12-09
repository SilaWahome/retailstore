<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Timeclock Kiosk — {{ $tenantName }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo.svg') }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="#F4F3EE">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --paper: #F4F3EE;
            --plate: #FFFFFF;
            --plate-sub: #FAF9F6;
            --rule: #DFDDD5;
            --rule-soft: #ECEAE3;
            --ink: #141413;
            --stone: #6B6860;
            --glass: #121518;
            --glass-edge: #2B3036;
            --ok: #0D6E4F;
            --ok-soft: #ECF7F2;
            --warn: #B45309;
            --warn-soft: #FEF7EC;
            --err: #B91C1C;
            --err-soft: #FEF2F2;
            --font-sans: 'Plus Jakarta Sans', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            --font-mono: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        }

        * { box-sizing: border-box; }

        html, body {
            margin: 0;
            padding: 0;
            min-height: 100dvh;
            background: var(--paper);
            color: var(--ink);
            font-family: var(--font-sans);
            -webkit-font-smoothing: antialiased;
        }

        body {
            display: flex;
            flex-direction: column;
        }

        /* ── Top Utility Bar (56px) ── */
        .topbar {
            min-height: 56px;
            background: var(--plate);
            border-bottom: 1px solid var(--rule);
            padding: 0.5rem 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .brand-cluster {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-width: 0;
        }

        .brand-mark {
            width: 32px;
            height: 32px;
            border-radius: 6px;
            background: var(--ink);
            color: var(--plate);
            font-weight: 800;
            font-size: 0.9rem;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            overflow: hidden;
        }

        .brand-mark img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .brand-title {
            font-weight: 700;
            font-size: 0.95rem;
            letter-spacing: -0.01em;
            color: var(--ink);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .brand-meta {
            font-family: var(--font-mono);
            font-size: 0.7rem;
            color: var(--stone);
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        .topbar-actions {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .hw-indicator {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.34rem 0.7rem;
            border: 1px solid var(--rule);
            border-radius: 6px;
            background: var(--plate-sub);
            font-family: var(--font-mono);
            font-size: 0.72rem;
            font-weight: 600;
            letter-spacing: 0.04em;
            color: var(--stone);
        }

        .hw-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--stone);
        }

        .hw-indicator.ok { border-color: rgba(13, 110, 79, 0.35); background: var(--ok-soft); color: var(--ok); }
        .hw-indicator.ok .hw-dot { background: var(--ok); }
        .hw-indicator.warn { border-color: rgba(180, 83, 9, 0.35); background: var(--warn-soft); color: var(--warn); }
        .hw-indicator.warn .hw-dot { background: var(--warn); }
        .hw-indicator.bad { border-color: rgba(185, 28, 28, 0.35); background: var(--err-soft); color: var(--err); }
        .hw-indicator.bad .hw-dot { background: var(--err); }

        .tool-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.38rem;
            height: 32px;
            padding: 0 0.7rem;
            border-radius: 6px;
            border: 1px solid var(--rule);
            background: var(--plate);
            color: var(--ink);
            font-family: var(--font-sans);
            font-size: 0.76rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: background 0.12s ease, border-color 0.12s ease;
        }

        .tool-btn:hover { background: var(--paper); border-color: #C9C6BC; }
        .tool-btn.active-warn { background: var(--warn-soft); border-color: rgba(180, 83, 9, 0.4); color: var(--warn); }

        /* ── Main Architectural Split ── */
        .stage-grid {
            flex: 1;
            display: grid;
            grid-template-columns: minmax(0, 1.18fr) minmax(320px, 0.82fr);
            min-height: 0;
        }

        @media (max-width: 960px) {
            .stage-grid { grid-template-columns: 1fr; }
        }

        /* ── Left: Timeclock Stage ── */
        .clock-stage {
            padding: clamp(1.5rem, 3.5vw, 3rem);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            border-right: 1px solid var(--rule);
            background: var(--paper);
            gap: 1.5rem;
        }

        @media (max-width: 960px) {
            .clock-stage {
                border-right: none;
                border-bottom: 1px solid var(--rule);
            }
        }

        .clock-block {
            text-align: center;
        }

        .wall-clock-row {
            display: inline-flex;
            align-items: baseline;
            gap: 0.5rem;
        }

        .wall-clock {
            font-family: var(--font-mono);
            font-size: clamp(2.85rem, 5.6vw, 4.5rem);
            font-weight: 700;
            letter-spacing: -0.04em;
            line-height: 1;
            font-variant-numeric: tabular-nums;
            color: var(--ink);
        }

        .wall-tz {
            font-family: var(--font-mono);
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--stone);
            letter-spacing: 0.08em;
        }

        .wall-date {
            margin-top: 0.45rem;
            font-family: var(--font-mono);
            font-size: 0.78rem;
            color: var(--stone);
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        /* ── Recessed Optical Fingerprint Prism Platen ── */
        .scanner-chassis {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 1.25rem;
            width: 100%;
            max-width: 520px;
        }

        .bezel {
            width: 224px;
            padding: 14px;
            border-radius: 24px;
            background: linear-gradient(180deg, #E8E6DE 0%, #D9D6CC 100%);
            border: 1px solid #C6C2B5;
            box-shadow: 0 18px 38px rgba(20, 20, 19, 0.09), inset 0 1px 0 rgba(255, 255, 255, 0.85);
            position: relative;
        }

        .platen {
            position: relative;
            height: 228px;
            border-radius: 16px;
            background: var(--glass);
            border: 2px solid var(--glass-edge);
            box-shadow: inset 0 10px 26px rgba(0, 0, 0, 0.75);
            overflow: hidden;
            display: grid;
            place-items: center;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .platen.verifying { border-color: #D97706; }
        .platen.success { border-color: #10B981; box-shadow: inset 0 0 28px rgba(16, 185, 129, 0.28); }
        .platen.cooldown { border-color: #D97706; box-shadow: inset 0 0 24px rgba(217, 119, 6, 0.22); }
        .platen.error, .platen.offline { border-color: #DC2626; box-shadow: inset 0 0 24px rgba(220, 38, 38, 0.22); }

        .reticle {
            position: absolute;
            width: 16px;
            height: 16px;
            border-color: rgba(255, 255, 255, 0.26);
            border-style: solid;
            pointer-events: none;
        }
        .reticle.tl { top: 12px; left: 12px; border-width: 2px 0 0 2px; }
        .reticle.tr { top: 12px; right: 12px; border-width: 2px 2px 0 0; }
        .reticle.bl { bottom: 12px; left: 12px; border-width: 0 0 2px 2px; }
        .reticle.br { bottom: 12px; right: 12px; border-width: 0 2px 2px 0; }

        .sweep-beam {
            position: absolute;
            left: 10px;
            right: 10px;
            height: 2px;
            background: linear-gradient(90deg, transparent, #34D399, transparent);
            box-shadow: 0 0 10px rgba(52, 211, 153, 0.8);
            opacity: 0;
            pointer-events: none;
        }

        .platen.listening .sweep-beam {
            opacity: 0.9;
            animation: sensorSweep 2.4s ease-in-out infinite;
        }

        .platen.verifying .sweep-beam {
            opacity: 1;
            background: linear-gradient(90deg, transparent, #FBBF24, transparent);
            box-shadow: 0 0 12px rgba(251, 191, 36, 0.9);
            animation: sensorSweep 0.85s ease-in-out infinite;
        }

        .fp-svg {
            color: rgba(226, 232, 240, 0.72);
            transition: color 0.2s ease;
        }
        .platen.listening .fp-svg { color: rgba(167, 243, 208, 0.88); }
        .platen.verifying .fp-svg { color: #FCD34D; }
        .platen.success .fp-svg { color: #34D399; }
        .platen.error .fp-svg, .platen.offline .fp-svg { color: #FCA5A5; }
        .platen.paused .fp-svg { color: rgba(148, 163, 184, 0.4); }

        @keyframes sensorSweep {
            0% { top: 20px; }
            50% { top: calc(100% - 22px); }
            100% { top: 20px; }
        }

        @keyframes dialSpin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        @media (prefers-reduced-motion: reduce) {
            .platen.listening .sweep-beam,
            .platen.verifying .sweep-beam,
            .dial-spinner {
                animation: none !important;
            }
        }

        .state-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.35rem 0.85rem;
            border-radius: 999px;
            background: var(--plate);
            border: 1px solid var(--rule);
            font-family: var(--font-mono);
            font-size: 0.72rem;
            font-weight: 600;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--ink);
        }

        .dial-spinner {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            border: 2px solid var(--rule);
            border-top-color: var(--ok);
            animation: dialSpin 1.1s linear infinite;
            display: none;
        }

        .dial-spinner.active { display: inline-block; }

        .status-headline {
            margin: 0;
            font-size: clamp(1.35rem, 2.3vw, 1.85rem);
            font-weight: 800;
            letter-spacing: -0.02em;
            text-align: center;
            color: var(--ink);
        }

        .status-copy {
            margin: 0.35rem 0 0 0;
            font-size: 0.92rem;
            color: var(--stone);
            text-align: center;
            line-height: 1.5;
        }

        /* ── Architectural Punch Confirmation Card ── */
        .punch-card {
            width: 100%;
            background: var(--plate);
            border: 1px solid var(--rule);
            border-left: 4px solid var(--ok);
            border-radius: 8px;
            padding: 1rem 1.15rem;
            display: none;
        }

        .punch-card.visible { display: block; }
        .punch-card.cooldown { border-left-color: var(--warn); background: var(--warn-soft); }
        .punch-card.error { border-left-color: var(--err); background: var(--err-soft); }

        .punch-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }

        .punch-person {
            font-size: 1.08rem;
            font-weight: 800;
            color: var(--ink);
        }

        .punch-detail {
            margin-top: 0.35rem;
            font-size: 0.86rem;
            color: var(--stone);
            line-height: 1.45;
        }

        .countdown-track {
            margin-top: 0.75rem;
            height: 3px;
            width: 100%;
            background: var(--rule-soft);
            border-radius: 2px;
            overflow: hidden;
        }

        .countdown-fill {
            height: 100%;
            width: 100%;
            background: var(--ok);
            transition: width 0.95s linear;
        }

        .punch-card.cooldown .countdown-fill { background: var(--warn); }
        .punch-card.error .countdown-fill { background: var(--err); }

        .countdown-label {
            margin-top: 0.35rem;
            font-family: var(--font-mono);
            font-size: 0.7rem;
            color: var(--stone);
        }

        .offline-panel {
            width: 100%;
            background: var(--plate);
            border: 1px solid rgba(185, 28, 28, 0.35);
            border-left: 4px solid var(--err);
            border-radius: 8px;
            padding: 0.9rem 1.1rem;
            display: none;
        }

        .offline-panel.visible { display: block; }

        .stage-footer {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 1.25rem;
            flex-wrap: wrap;
        }

        .quiet-link {
            background: transparent;
            border: none;
            padding: 0.25rem 0;
            font-family: var(--font-mono);
            font-size: 0.72rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--stone);
            cursor: pointer;
            text-decoration: underline;
            text-underline-offset: 3px;
        }
        .quiet-link:hover { color: var(--ink); }

        /* ── Right: Today's Shift Register Ledger ── */
        .register-panel {
            background: var(--plate);
            display: flex;
            flex-direction: column;
            min-height: 0;
        }

        .register-header {
            padding: 1.15rem 1.5rem;
            border-bottom: 1px solid var(--rule);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }

        .register-title {
            margin: 0;
            font-family: var(--font-mono);
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--ink);
        }

        .register-sub {
            margin: 0.2rem 0 0 0;
            font-size: 0.8rem;
            color: var(--stone);
        }

        .register-count {
            font-family: var(--font-mono);
            font-size: 0.72rem;
            font-weight: 700;
            padding: 0.28rem 0.6rem;
            border: 1px solid var(--rule);
            border-radius: 4px;
            background: var(--plate-sub);
            color: var(--ink);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        .register-list {
            flex: 1;
            overflow-y: auto;
            max-height: calc(100dvh - 130px);
            scrollbar-width: thin;
            scrollbar-color: #CBC8BE transparent;
        }

        .register-row {
            padding: 0.9rem 1.5rem;
            border-bottom: 1px solid var(--rule-soft);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }

        .register-name {
            font-weight: 700;
            font-size: 0.9rem;
            color: var(--ink);
        }

        .register-meta {
            margin-top: 0.2rem;
            font-family: var(--font-mono);
            font-size: 0.74rem;
            color: var(--stone);
            font-variant-numeric: tabular-nums;
        }

        .stamp {
            display: inline-block;
            padding: 0.22rem 0.5rem;
            border-radius: 4px;
            font-family: var(--font-mono);
            font-size: 0.66rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            white-space: nowrap;
            border: 1px solid transparent;
        }

        .stamp.present { background: var(--ok-soft); color: var(--ok); border-color: rgba(13, 110, 79, 0.25); }
        .stamp.late { background: var(--warn-soft); color: var(--warn); border-color: rgba(180, 83, 9, 0.28); }
        .stamp.out { background: #F1F5F9; color: #334155; border-color: #CBD5E1; }

        .register-empty {
            padding: 3rem 1.5rem;
            text-align: center;
            color: var(--stone);
            font-size: 0.85rem;
        }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="brand-cluster">
            <div class="brand-mark">
                @if(!empty($tenantLogo))
                    <img src="{{ asset('storage/' . $tenantLogo) }}" alt="{{ $tenantName }}">
                @else
                    {{ strtoupper(substr($tenantName, 0, 1)) }}
                @endif
            </div>
            <div style="min-width: 0;">
                <div class="brand-title">{{ $tenantName }}</div>
                <div class="brand-meta">Timeclock Terminal{{ $branchName ? ' · ' . $branchName : '' }}</div>
            </div>
        </div>

        <div class="topbar-actions">
            <span class="hw-indicator warn" id="bridge-status-pill">
                <span class="hw-dot"></span>
                <span id="bridge-status-text">CONNECTING</span>
            </span>

            <button type="button" class="tool-btn" id="btn-toggle-sound">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/></svg>
                <span id="sound-label">Sound On</span>
            </button>

            <button type="button" class="tool-btn" id="btn-toggle-pause">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
                <span id="pause-label">Pause</span>
            </button>

            <button type="button" class="tool-btn" id="btn-fullscreen">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
                <span>Fullscreen</span>
            </button>

            <a href="{{ $isLoggedIn ? route('attendance.biometrics.index') : route('login') }}" class="tool-btn">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
                <span>{{ $isLoggedIn ? 'Biometrics' : 'Sign In' }}</span>
            </a>
        </div>
    </header>

    <main class="stage-grid">
        <section class="clock-stage">
            <div class="clock-block">
                <div class="wall-clock-row">
                    <span class="wall-clock" id="kiosk-clock">{{ now()->format('H:i:s') }}</span>
                    <span class="wall-tz">EAT</span>
                </div>
                <div class="wall-date" id="kiosk-date">
                    {{ strtoupper(now()->format('D, d M Y')) }} · OFFICIAL HOURS {{ strtoupper($officeHoursLabel) }}
                </div>
            </div>

            <div class="scanner-chassis">
                <div class="bezel">
                    <div class="platen listening" id="scanner-platen">
                        <span class="reticle tl"></span>
                        <span class="reticle tr"></span>
                        <span class="reticle bl"></span>
                        <span class="reticle br"></span>
                        <div class="sweep-beam"></div>
                        <svg class="fp-svg" width="84" height="84" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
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

                <div class="state-pill">
                    <span class="dial-spinner active" id="dial-spinner"></span>
                    <span id="state-tag-text">AUTO-ROTATING</span>
                </div>

                <div>
                    <h1 class="status-headline" id="status-title">Starting Scanner</h1>
                    <p class="status-copy" id="status-sub">Connecting to local ZKTeco USB fingerprint bridge.</p>
                </div>

                <div class="punch-card" id="result-banner">
                    <div class="punch-card-top">
                        <span class="punch-person" id="banner-name"></span>
                        <span class="stamp present" id="banner-tag"></span>
                    </div>
                    <div class="punch-detail" id="banner-detail"></div>
                    <div class="countdown-track">
                        <div class="countdown-fill" id="countdown-fill"></div>
                    </div>
                    <div class="countdown-label" id="banner-countdown"></div>
                </div>

                <div class="offline-panel" id="offline-help">
                    <div style="font-weight: 700; font-size: 0.9rem; color: var(--err);">ZKTeco USB Bridge Not Reachable</div>
                    <p style="margin: 0.3rem 0 0.75rem 0; font-size: 0.82rem; color: var(--stone); line-height: 1.45;">
                        Ensure the scanner is plugged into this Windows PC and <strong>Install-AutoStart.bat</strong> has been run once. This page automatically retries every 3 seconds.
                    </p>
                    <a href="/downloads/LuxeShop-ZKTeco-Bridge-Windows.zip" class="tool-btn" style="background: var(--ink); color: var(--plate); border-color: var(--ink);">
                        Download Windows Bridge Installer
                    </a>
                </div>
            </div>

            <div class="stage-footer">
                <button type="button" class="quiet-link" id="btn-scan-now">Trigger scan now</button>
                <button type="button" class="quiet-link" id="btn-upload-test">Upload test fingerprint</button>
                <input type="file" id="kiosk-file-input" accept="image/png,image/bmp,image/jpeg,image/webp" style="display: none;">
            </div>
        </section>

        <aside class="register-panel">
            <div class="register-header">
                <div>
                    <h2 class="register-title">Today's Shift Register</h2>
                    <p class="register-sub">
                        {{ $isLoggedIn ? 'Live punches recorded for ' . $tenantName : 'Live punches recorded in this terminal session' }}
                    </p>
                </div>
                <span class="register-count" id="punch-counter">{{ str_pad((string) $recentPunches->count(), 2, '0', STR_PAD_LEFT) }} RECORDED</span>
            </div>

            <div class="register-list" id="feed-list">
                @forelse($recentPunches as $att)
                    @php
                        $staffName = $att->user?->name ?? $att->fingerprintTemplate?->person_name ?? ('Staff #' . ($att->user_id ?? $att->id));
                        $isOut = !empty($att->check_out);
                        $badgeClass = $isOut ? 'out' : ($att->status === 'late' ? 'late' : 'present');
                        $badgeLabel = $isOut ? 'CHECKED OUT' : ($att->status === 'late' ? 'LATE' : 'ON TIME');
                    @endphp
                    <div class="register-row">
                        <div>
                            <div class="register-name">{{ $staffName }}</div>
                            <div class="register-meta">
                                IN {{ $att->check_in ?? '--:--' }}
                                @if($att->clock_in_method) · {{ strtoupper(str_replace('+', ' + ', $att->clock_in_method)) }} @endif
                                @if($att->check_out) · OUT {{ $att->check_out }} ({{ number_format((float) $att->hours_worked, 2) }}h) @endif
                            </div>
                        </div>
                        <span class="stamp {{ $badgeClass }}">{{ $badgeLabel }}</span>
                    </div>
                @empty
                    <div class="register-empty" id="feed-empty">
                        No fingerprint punches recorded in this session yet. Place a finger on the optical platen to begin.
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
            const OFFICE_HOURS = @json(strtoupper($officeHoursLabel));
            const COOLDOWN_SECONDS = 60;
            const RESET_SECONDS = 4;

            const platen = document.getElementById('scanner-platen');
            const dialSpinner = document.getElementById('dial-spinner');
            const stateTagText = document.getElementById('state-tag-text');
            const statusTitle = document.getElementById('status-title');
            const statusSub = document.getElementById('status-sub');
            const resultBanner = document.getElementById('result-banner');
            const bannerName = document.getElementById('banner-name');
            const bannerTag = document.getElementById('banner-tag');
            const bannerDetail = document.getElementById('banner-detail');
            const bannerCountdown = document.getElementById('banner-countdown');
            const countdownFill = document.getElementById('countdown-fill');
            const offlineHelp = document.getElementById('offline-help');
            const bridgePill = document.getElementById('bridge-status-pill');
            const bridgeStatusText = document.getElementById('bridge-status-text');
            const feedList = document.getElementById('feed-list');
            const punchCounter = document.getElementById('punch-counter');
            const kioskClock = document.getElementById('kiosk-clock');
            const kioskDate = document.getElementById('kiosk-date');

            const btnSound = document.getElementById('btn-toggle-sound');
            const soundLabel = document.getElementById('sound-label');
            const btnPause = document.getElementById('btn-toggle-pause');
            const pauseLabel = document.getElementById('pause-label');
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
                    const now = new Date();
                    kioskClock.textContent = new Intl.DateTimeFormat('en-GB', {
                        timeZone: TIMEZONE,
                        hour: '2-digit',
                        minute: '2-digit',
                        second: '2-digit',
                        hour12: false,
                    }).format(now);
                    const datePart = new Intl.DateTimeFormat('en-GB', {
                        timeZone: TIMEZONE,
                        weekday: 'short',
                        day: '2-digit',
                        month: 'short',
                        year: 'numeric',
                    }).format(now).toUpperCase();
                    kioskDate.textContent = datePart + ' · OFFICIAL HOURS ' + OFFICE_HOURS;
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
                    osc.frequency.setValueAtTime(ok ? 880 : 310, audioCtx.currentTime);
                    if (ok) {
                        osc.frequency.setValueAtTime(1174, audioCtx.currentTime + 0.08);
                    }
                    gain.gain.setValueAtTime(0.07, audioCtx.currentTime);
                    gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + 0.24);
                    osc.connect(gain);
                    gain.connect(audioCtx.destination);
                    osc.start();
                    osc.stop(audioCtx.currentTime + 0.25);
                } catch (_ignored) {}
            }

            function setState(mode, tagLabel, title, sub) {
                platen.className = 'platen ' + mode;
                dialSpinner.className = 'dial-spinner' + ((mode === 'listening' || mode === 'verifying') ? ' active' : '');
                stateTagText.textContent = tagLabel;
                statusTitle.textContent = title;
                statusSub.textContent = sub;
                offlineHelp.className = 'offline-panel' + (mode === 'offline' ? ' visible' : '');
            }

            function showBanner(kind, name, tagText, tagClass, detailText) {
                resultBanner.className = 'punch-card visible ' + kind;
                bannerName.textContent = name || '';
                bannerTag.className = 'stamp ' + (tagClass || 'present');
                bannerTag.textContent = tagText || '';
                bannerDetail.textContent = detailText || '';
                countdownFill.style.width = '100%';
                bannerCountdown.textContent = '';
            }

            function hideBanner() {
                resultBanner.className = 'punch-card';
                bannerCountdown.textContent = '';
            }

            function prependFeedItem(data) {
                const empty = document.getElementById('feed-empty');
                if (empty) empty.remove();

                const isOut = data.status === 'checked_out';
                const tagClass = isOut ? 'out' : (data.attendance_status === 'late' ? 'late' : 'present');
                const tagLabel = isOut
                    ? 'CHECKED OUT'
                    : (data.status === 'cooldown' ? 'COOLING DOWN' : (data.attendance_status === 'late' ? 'LATE' : 'ON TIME'));

                const row = document.createElement('div');
                row.className = 'register-row';

                const left = document.createElement('div');
                const nameEl = document.createElement('div');
                nameEl.className = 'register-name';
                nameEl.textContent = data.person_name || 'Staff Member';

                const metaEl = document.createElement('div');
                metaEl.className = 'register-meta';
                const parts = [];
                if (data.check_in) parts.push('IN ' + data.check_in);
                if (data.clock_in_method) parts.push(String(data.clock_in_method).replace('+', ' + ').toUpperCase());
                if (data.check_out) parts.push('OUT ' + data.check_out);
                if (data.hours_worked !== undefined && data.hours_worked !== null) parts.push(data.hours_worked + 'h');
                metaEl.textContent = parts.join(' · ');

                left.appendChild(nameEl);
                left.appendChild(metaEl);

                const badge = document.createElement('span');
                badge.className = 'stamp ' + tagClass;
                badge.textContent = tagLabel;

                row.appendChild(left);
                row.appendChild(badge);
                feedList.prepend(row);

                if (data.status === 'checked_in' || data.status === 'checked_out') {
                    punchTotal += 1;
                    punchCounter.textContent = String(punchTotal).padStart(2, '0') + ' RECORDED';
                }
            }

            function sleep(ms) {
                return new Promise((resolve) => setTimeout(resolve, ms));
            }

            async function countdownWait(seconds) {
                for (let s = seconds; s > 0; s--) {
                    if (isPaused || isDestroyed) return;
                    bannerCountdown.textContent = 'ROTATING TO NEXT STAFF MEMBER IN ' + s + 'S';
                    countdownFill.style.width = Math.max(0, Math.round(((s - 1) / seconds) * 100)) + '%';
                    await sleep(1000);
                }
            }

            async function checkBridgeHealth() {
                try {
                    const res = await fetch(bridgeBaseUrl + '/info', { cache: 'no-store' });
                    const data = await res.json().catch(() => ({}));
                    if (res.ok && data.ret === 0) {
                        const count = Number(data.device_count || 0);
                        bridgePill.className = 'hw-indicator ' + (count > 0 ? 'ok' : 'warn');
                        bridgeStatusText.textContent = count > 0
                            ? 'READER READY (' + count + ')'
                            : 'PLUG IN USB SCANNER';
                        return { online: true, deviceCount: count, message: data.message };
                    }
                    bridgePill.className = 'hw-indicator bad';
                    bridgeStatusText.textContent = 'SCANNER ERROR';
                    return { online: true, deviceCount: 0, message: data.message || 'USB scanner error.' };
                } catch (_err) {
                    bridgePill.className = 'hw-indicator bad';
                    bridgeStatusText.textContent = 'BRIDGE OFFLINE';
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
                setState('verifying', 'MATCHING', 'Verifying Fingerprint', 'Hold finger still on the platen while matching.');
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
                    setState('error', 'NO MATCH', 'Fingerprint Not Recognized', 'Reposition finger flat on the sensor and try again.');
                    showBanner('error', 'Scan Rejected', 'NO MATCH', 'late', data.message || 'Fingerprint not recognized.');
                    await countdownWait(3);
                    hideBanner();
                    return;
                }

                playBeep(true);
                if (data.status === 'cooldown') {
                    setState('cooldown', 'COOLDOWN ACTIVE', 'Already Checked In', 'Lift finger so the next staff member can scan.');
                    showBanner('cooldown', data.person_name, 'COOLDOWN', 'late', data.message);
                } else if (data.status === 'already_completed') {
                    setState('cooldown', 'COMPLETED', 'Shift Already Completed', data.message);
                    showBanner('cooldown', data.person_name, 'COMPLETED', 'out', data.message);
                } else {
                    const titleText = data.status === 'checked_out' ? 'Checked Out' : 'Attendance Recorded';
                    const tagClass = data.status === 'checked_out' ? 'out' : (data.attendance_status === 'late' ? 'late' : 'present');
                    const tagLabel = data.status === 'checked_out' ? 'CHECKED OUT' : (data.attendance_status === 'late' ? 'LATE' : 'ON TIME');
                    setState('success', 'VERIFIED', titleText, 'Remove finger — terminal is rotating to next person.');
                    showBanner('success', data.person_name, tagLabel, tagClass, data.message);
                    prependFeedItem(data);
                }

                await countdownWait(RESET_SECONDS);
                hideBanner();
            }

            async function rotatingLoop() {
                while (!isDestroyed) {
                    if (isPaused) {
                        setState('paused', 'PAUSED', 'Auto-Scan Paused', 'Select Resume in the top bar when ready for staff punches.');
                        await sleep(400);
                        continue;
                    }

                    const health = await checkBridgeHealth();
                    if (!health.online) {
                        setState('offline', 'OFFLINE', 'Scanner Bridge Offline', 'Waiting for LuxeShopZKTecoBridge on this counter PC.');
                        await sleep(3000);
                        continue;
                    }

                    if (health.deviceCount <= 0 && (!savedCustomUrl || savedCustomUrl.indexOf('http') === 0)) {
                        setState('offline', 'NO READER', 'Plug In USB Scanner', health.message || 'Bridge online — waiting for ZKTeco USB device.');
                        await sleep(2500);
                        continue;
                    }

                    setState('listening', 'AUTO-ROTATING', 'Place Finger on Scanner', 'Hands-free timeclock ready for the next staff member.');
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
                        setState('error', 'ERROR', 'Capture Interrupted', err.message || 'Unable to capture fingerprint.');
                        await sleep(2500);
                    }
                }
            }

            btnSound.addEventListener('click', () => {
                soundEnabled = !soundEnabled;
                soundLabel.textContent = soundEnabled ? 'Sound On' : 'Sound Off';
            });

            btnPause.addEventListener('click', () => {
                isPaused = !isPaused;
                pauseLabel.textContent = isPaused ? 'Resume' : 'Pause';
                btnPause.className = 'tool-btn' + (isPaused ? ' active-warn' : '');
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
                    pauseLabel.textContent = 'Pause';
                    btnPause.className = 'tool-btn';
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
