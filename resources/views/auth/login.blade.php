<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SaaS Portal & Sign In - Luxeshop Retail POS</title>

    <script>
        const initialTheme = localStorage.getItem('theme') || 'dark';
        if (initialTheme === 'light') {
            document.documentElement.classList.add('light-theme', 'light');
            document.documentElement.classList.remove('dark');
        } else {
            document.documentElement.classList.add('dark');
            document.documentElement.classList.remove('light-theme', 'light');
        }
    </script>

    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo.svg') }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="#8b5cf6">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Luxeshop">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">

    <style>
        :root {
            --accent-1: #f59e0b;
            --accent-2: #ea580c;
        }

        /* ── Clean Mobile-First & Desktop Login Layout (Mockup-Inspired) ──── */
        body {
            background: #f3f4f6 !important;
            color: #0f172a !important;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        .login-split-wrapper {
            display: flex;
            min-height: 100vh;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            background: radial-gradient(circle at top right, color-mix(in srgb, var(--accent-1) 18%, #f8fafc), #f3f4f6 60%);
        }

        .login-hero-panel {
            display: none !important;
        }

        .login-form-panel {
            position: relative;
            width: 100%;
            max-width: 440px;
            background: #ffffff;
            color: #0f172a;
            border-radius: 28px;
            padding: 2.25rem 2rem;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.10);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            gap: 1.15rem;
        }

        .login-top-accent {
            position: absolute;
            top: -12px;
            right: -12px;
            width: 175px;
            height: 145px;
            pointer-events: none;
            z-index: 0;
        }

        .login-form-panel > *:not(.login-top-accent) {
            position: relative;
            z-index: 1;
        }

        .login-form-panel .form-label {
            color: #64748b !important;
            font-size: 0.78rem !important;
            font-weight: 600 !important;
        }

        .login-form-panel .form-input {
            background: #ffffff !important;
            color: #0f172a !important;
            border: 1.5px solid #e2e8f0 !important;
            border-radius: 12px !important;
        }

        .login-form-panel .form-input:focus {
            border-color: var(--accent-1) !important;
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent-1) 18%, transparent) !important;
        }

        .login-form-panel h1,
        .login-form-panel h2 {
            color: #0f172a !important;
        }

        .login-form-panel p,
        .login-form-panel span {
            --text-main: #0f172a;
            --text-muted: #64748b;
        }

        #submit-btn {
            border-radius: 999px !important;
            background: linear-gradient(135deg, var(--accent-1), var(--accent-2)) !important;
            color: #ffffff !important;
            box-shadow: 0 10px 22px color-mix(in srgb, var(--accent-2) 30%, transparent) !important;
        }

        .portal-tabs {
            display: flex;
            background: #f1f5f9;
            padding: 4px;
            border-radius: 999px;
            gap: 4px;
        }

        .portal-tab {
            flex: 1;
            border: none;
            background: transparent;
            padding: 0.5rem 0.75rem;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 700;
            color: #64748b;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .portal-tab.active {
            background: #ffffff;
            color: #0f172a;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08);
        }

        .demo-credentials-box {
            display: none;
        }
    </style>
    <script>
        try {
            const c1 = localStorage.getItem('luxeshop_brand_color');
            const c2 = localStorage.getItem('luxeshop_brand_secondary');
            if (c1 && /^#[0-9A-Fa-f]{6}$/.test(c1)) document.documentElement.style.setProperty('--accent-1', c1);
            if (c2 && /^#[0-9A-Fa-f]{6}$/.test(c2)) document.documentElement.style.setProperty('--accent-2', c2);
        } catch (e) {}
    </script>
                135deg,
                rgba(8, 8, 16, 0.70) 0%,
                rgba(139, 92, 246, 0.40) 60%,
                rgba(16, 185, 129, 0.25) 100%
            );
        }

        /* Overlay text on the hero */
        .hero-caption {
            position: absolute;
            bottom: 2.5rem;
            left: 2.5rem;
            right: 2.5rem;
            z-index: 2;
            color: #fff;
        }

        .hero-caption h2 {
            font-size: 2.1rem;
            font-weight: 800;
            line-height: 1.25;
            letter-spacing: -0.5px;
            margin-bottom: 0.6rem;
            text-shadow: 0 2px 12px rgba(0,0,0,0.5);
        }

        .hero-caption p {
            font-size: 0.95rem;
            color: rgba(255,255,255,0.85);
            line-height: 1.55;
            text-shadow: 0 1px 6px rgba(0,0,0,0.5);
        }

        /* Pill badges on hero */
        .hero-badges-row {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            margin-bottom: 0.85rem;
            flex-wrap: wrap;
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            background: rgba(139, 92, 246, 0.35);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(139, 92, 246, 0.5);
            border-radius: 999px;
            padding: 0.35rem 0.85rem;
            font-size: 0.78rem;
            font-weight: 600;
            color: #c4b5fd;
            letter-spacing: 0.03em;
        }

        .hero-badge::before {
            content: '';
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #a78bfa;
            box-shadow: 0 0 6px #8b5cf6;
            flex-shrink: 0;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            background: rgba(16, 185, 129, 0.2);
            border: 1px solid rgba(16, 185, 129, 0.4);
            border-radius: 999px;
            padding: 0.35rem 0.85rem;
            font-size: 0.78rem;
            font-weight: 600;
            color: #34d399;
        }

        .status-badge::before {
            content: '';
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #10b981;
            box-shadow: 0 0 8px #10b981;
            flex-shrink: 0;
        }

        /* Stats row */
        .hero-stats {
            display: flex;
            gap: 1.5rem;
            margin-top: 1.2rem;
        }

        .hero-stat {
            display: flex;
            flex-direction: column;
        }

        .hero-stat strong {
            font-size: 1.3rem;
            font-weight: 800;
            color: #fff;
        }

        .hero-stat span {
            font-size: 0.75rem;
            color: rgba(255,255,255,0.70);
            margin-top: 0.1rem;
        }

        /* Right panel – form */
        .login-form-panel {
            width: 100%;
            max-width: 440px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 3rem 2.5rem;
            background: var(--card-bg);
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border-left: 1px solid var(--card-border);
            gap: 1.5rem;
        }

        /* Mode Selector Tabs */
        .portal-tabs {
            display: flex;
            background: rgba(255,255,255,0.05);
            border: 1px solid var(--card-border);
            border-radius: 10px;
            padding: 4px;
            gap: 4px;
        }

        .portal-tab {
            flex: 1;
            text-align: center;
            padding: 0.55rem 0.75rem;
            font-size: 0.82rem;
            font-weight: 600;
            border-radius: 8px;
            cursor: pointer;
            border: none;
            background: transparent;
            color: var(--text-muted);
            transition: all 0.2s ease;
        }

        .portal-tab.active {
            background: var(--primary);
            color: #ffffff;
            box-shadow: 0 2px 8px rgba(139, 92, 246, 0.4);
        }

        /* Quick Demo Credentials Box */
        .demo-credentials-box {
            background: rgba(139, 92, 246, 0.08);
            border: 1px dashed rgba(139, 92, 246, 0.35);
            border-radius: 12px;
            padding: 1rem;
        }

        .demo-credentials-title {
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--primary);
            margin-bottom: 0.65rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .demo-pills {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .demo-btn {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            color: var(--text-main);
            font-size: 0.76rem;
            font-weight: 600;
            padding: 0.35rem 0.7rem;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }

        .demo-btn:hover {
            border-color: var(--primary);
            color: var(--primary);
            transform: translateY(-1px);
        }

        /* Show hero on larger screens */
        @media (min-width: 900px) {
            .login-hero-panel {
                display: block;
            }
        }

        /* Tighter on small screens */
        @media (max-width: 520px) {
            .login-form-panel {
                padding: 2rem 1.25rem;
            }
        }

        /* Dynamic focus glow */
        .form-input:focus {
            outline: none;
            border-color: var(--primary) !important;
            box-shadow: 0 0 0 3px var(--primary-glow);
        }
    </style>
</head>
<body style="margin:0; padding:0;">

    <div class="login-split-wrapper">

        {{-- ── LEFT: SaaS Hero Panel / Product Slider ── --}}
        <div class="login-hero-panel" id="heroSliderPanel">
            @if(isset($sliderProducts) && $sliderProducts->count() > 0)
                @foreach($sliderProducts as $idx => $sp)
                    @php
                        $spSym = $sp->tenant?->currencies?->first()?->symbol ?? '';
                        $spStoreName = $sp->tenant?->business_name ?: $sp->tenant?->name;
                        $spLocation = $sp->branch?->address ?: $sp->tenant?->location ?: $sp->tenant?->branches?->first()?->address;
                        $spPhone = $sp->branch?->phone ?: $sp->tenant?->phone ?: $sp->tenant?->branches?->first()?->phone;
                    @endphp
                    <div class="hero-slide" data-slide="{{ $idx }}" style="position:absolute;inset:0;transition:opacity 0.6s ease;opacity:{{ $idx === 0 ? '1' : '0' }};pointer-events:{{ $idx === 0 ? 'auto' : 'none' }};">
                        <img src="{{ asset('storage/' . $sp->image_path) }}" alt="{{ $sp->name }}" style="width:100%;height:100%;object-fit:cover;">
                        <div style="position:absolute;top:1.75rem;left:2rem;z-index:3;max-width:340px;background:rgba(15,23,42,0.78);backdrop-filter:blur(8px);padding:0.75rem 1.15rem;border-radius:12px;border:1px solid rgba(255,255,255,0.18);color:#fff;">
                            <div style="font-size:0.75rem;text-transform:uppercase;letter-spacing:0.06em;color:#c4b5fd;font-weight:700;">
                                Featured Product @if($spStoreName) &bull; {{ $spStoreName }} @endif
                            </div>
                            <div style="font-size:1.15rem;font-weight:800;margin-top:0.15rem;">{{ $sp->name }}</div>
                            <div style="font-size:0.95rem;font-weight:700;color:#34d399;">{{ $spSym }} {{ number_format($sp->price, 0) }}</div>
                            @if($spLocation || $spPhone)
                                <div style="margin-top:0.5rem;padding-top:0.45rem;border-top:1px solid rgba(255,255,255,0.15);display:flex;flex-direction:column;gap:0.2rem;font-size:0.78rem;color:rgba(255,255,255,0.9);">
                                    @if($spLocation)
                                        <div>📍 {{ $spLocation }}</div>
                                    @endif
                                    @if($spPhone)
                                        <div>
                                            <a href="tel:{{ preg_replace('/[^0-9+]/', '', $spPhone) }}" style="color:#c4b5fd;text-decoration:none;font-weight:600;">
                                                📞 {{ $spPhone }}
                                            </a>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
                <div style="position:absolute;top:1.75rem;right:2rem;z-index:4;display:flex;gap:0.5rem;">
                    <button type="button" onclick="moveHeroSlide(-1)" style="width:36px;height:36px;border-radius:50%;background:rgba(15,23,42,0.75);color:#fff;border:1px solid rgba(255,255,255,0.2);cursor:pointer;font-weight:800;">‹</button>
                    <button type="button" onclick="moveHeroSlide(1)" style="width:36px;height:36px;border-radius:50%;background:rgba(15,23,42,0.75);color:#fff;border:1px solid rgba(255,255,255,0.2);cursor:pointer;font-weight:800;">›</button>
                </div>
                <script>
                    (function() {
                        let currentSlide = 0;
                        const slides = document.querySelectorAll('.hero-slide');
                        window.moveHeroSlide = function(dir) {
                            if (!slides.length) return;
                            slides[currentSlide].style.opacity = '0';
                            slides[currentSlide].style.pointerEvents = 'none';
                            currentSlide = (currentSlide + dir + slides.length) % slides.length;
                            slides[currentSlide].style.opacity = '1';
                            slides[currentSlide].style.pointerEvents = 'auto';
                        };
                        if (slides.length > 1) {
                            setInterval(() => window.moveHeroSlide(1), 4500);
                        }
                    })();
                </script>
            @else
                <img
                    src="{{ asset('images/login-hero.png') }}"
                    alt="Luxeshop SaaS Point of Sale System"
                    onerror="this.style.display='none';"
                >
            @endif
            <div class="hero-caption">
                <div class="hero-badges-row">
                    <div class="hero-badge">SaaS Cloud Platform</div>
                    <div class="status-badge">99.99% Systems Operational</div>
                </div>
                <h2>Multi-Tenant Retail POS<br>& Enterprise Engine</h2>
                <p>Manage multi-branch inventory, real-time sales checkout, accounting, and tenant subscriptions — all from a single unified cloud portal.</p>
                <div class="hero-stats">
                    <div class="hero-stat">
                        <strong>POS</strong>
                        <span>Fast Checkout</span>
                    </div>
                    <div class="hero-stat">
                        <strong>SaaS</strong>
                        <span>Multi-Tenant</span>
                    </div>
                    <div class="hero-stat">
                        <strong>256-bit</strong>
                        <span>SSL Encrypted</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── RIGHT: SaaS Auth Form Panel ── --}}
        <div class="login-form-panel">
            <svg class="login-top-accent" viewBox="0 0 200 170" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs>
                    <linearGradient id="loginBlobGrad" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0%" stop-color="var(--accent-1)" />
                        <stop offset="100%" stop-color="var(--accent-2)" />
                    </linearGradient>
                </defs>
                <path d="M55 0H200V145C175 160 142 152 132 124C122 96 92 98 76 74C60 50 32 30 55 0Z" fill="url(#loginBlobGrad)" />
            </svg>

            {{-- Header --}}
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div style="display: flex; align-items: center; gap: 0.75rem;">
                    <div style="width: 42px; height: 42px; border-radius: 12px; background: linear-gradient(135deg, #8b5cf6, #6366f1); color: #ffffff; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 1.25rem; box-shadow: 0 4px 12px rgba(139, 92, 246, 0.4);">
                        L
                    </div>
                    <div>
                        <h1 style="font-size: 1.3rem; font-weight: 800; color: var(--text-main); margin: 0; line-height: 1.2; letter-spacing: -0.3px;">Luxeshop SaaS</h1>
                        <span style="font-size: 0.75rem; color: var(--text-muted); font-weight: 500;">Retail Cloud Portal</span>
                    </div>
                </div>

                <button type="button" id="theme-toggle-btn" class="btn-secondary" style="font-size: 0.75rem; padding: 0.4rem 0.75rem; border-radius: 8px; border-color: var(--card-border);">
                    Toggle Theme
                </button>
            </div>

            {{-- Mode Selector Tabs --}}
            <div class="portal-tabs">
                <button type="button" class="portal-tab active" id="tab-store" onclick="switchMode('store')">
                    🏪 Tenant Store Login
                </button>
                <button type="button" class="portal-tab" id="tab-saas" onclick="switchMode('saas')">
                    ⚡ Superadmin Portal
                </button>
            </div>

            <div id="form-heading">
                <h2 id="login-title" style="font-size: 1.45rem; font-weight: 700; color: var(--text-main); margin-bottom: 0.35rem;">Sign in to your account</h2>
                <p id="login-subtitle" style="color: var(--text-muted); font-size: 0.88rem; margin: 0;">Enter your tenant store credentials below to continue.</p>
            </div>

            {{-- Quick Demo Preset Login Box --}}
            <div class="demo-credentials-box">
                <div class="demo-credentials-title">
                    <span>⚡ Instant Demo Presets (Click to Fill)</span>
                    <span style="font-weight: 400; font-size: 0.7rem; opacity: 0.8;">Pass: password</span>
                </div>
                <div class="demo-pills">
                    <button type="button" class="demo-btn" onclick="fillDemo('superadmin@luxeshop.com', 'password', 'saas')">
                        👑 Superadmin
                    </button>
                    <button type="button" class="demo-btn" onclick="fillDemo('admin@luxeshop.com', 'password', 'store')">
                        💼 Store Admin
                    </button>
                    <button type="button" class="demo-btn" onclick="fillDemo('cashier@luxeshop.com', 'password', 'store')">
                        🛒 Cashier
                    </button>
                </div>
            </div>

            @if($errors->any())
                <div class="alert alert-danger" style="border-radius: var(--radius-sm); font-size: 0.85rem; padding: 0.75rem 1rem; margin: 0;">
                    {{ $errors->first() }}
                </div>
            @endif

            {{-- Form --}}
            <form action="{{ route('login') }}" method="POST" style="display: flex; flex-direction: column; gap: 1.15rem;">
                @csrf

                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="email" style="font-size: 0.85rem; font-weight: 600;" id="email-label">Email Address</label>
                    <input class="form-input" type="email" id="email" name="email" value="{{ old('email') }}" required placeholder="you@store.com" autofocus style="padding: 0.75rem; font-size: 0.9rem;">
                </div>

                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="password" style="font-size: 0.85rem; font-weight: 600;">Password</label>
                    <div style="position: relative; display: flex; align-items: center;">
                        <input class="form-input" type="password" id="password" name="password" required placeholder="••••••••" style="padding: 0.75rem; font-size: 0.9rem; width: 100%; padding-right: 4rem;">
                        <button type="button" id="toggle-password" style="position: absolute; right: 0.75rem; background: transparent; border: none; color: var(--text-muted); font-size: 0.8rem; font-weight: 600; cursor: pointer;">
                            Show
                        </button>
                    </div>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem; color: var(--text-muted); cursor: pointer; user-select: none;">
                        <input type="checkbox" id="remember" name="remember" style="accent-color: var(--primary); width: 15px; height: 15px;">
                        Remember this session
                    </label>
                </div>

                <button type="submit" id="submit-btn" class="btn-primary" style="padding: 0.85rem; font-size: 0.95rem; font-weight: 700; background: var(--primary); border: none; border-radius: var(--radius-sm); cursor: pointer; margin-top: 0.25rem; transition: background 0.2s ease;">
                    Sign In to Store
                </button>
            </form>

            {{-- Fingerprint Sign In --}}
            <div style="display: flex; flex-direction: column; gap: 0.7rem;">
                <div style="display: flex; align-items: center; gap: 0.75rem; color: var(--text-muted); font-size: 0.72rem; font-weight: 700; letter-spacing: 0.06em;">
                    <span style="flex: 1; height: 1px; background: var(--card-border);"></span>
                    <span>OR SIGN IN WITH FINGERPRINT</span>
                    <span style="flex: 1; height: 1px; background: var(--card-border);"></span>
                </div>

                <select id="login-fp-driver" class="form-input" aria-label="Fingerprint Scanner Driver" style="padding: 0.5rem 0.7rem; font-size: 0.78rem;">
                    <option value="digitalpersona">Scanner: HID DigitalPersona (U.are.U)</option>
                    <option value="zkteco_sdk">Scanner: ZKTeco USB (ZK4500 / ZK9500 / SLK20R)</option>
                    <option value="zkteco">Scanner: Local Bridge (127.0.0.1:8081)</option>
                </select>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.6rem;">
                    <button type="button" id="btn-fp-login" class="btn-secondary" style="padding: 0.75rem; font-size: 0.84rem; font-weight: 700; border-radius: var(--radius-sm); cursor: pointer;">
                        Scan Finger to Sign In
                    </button>
                    <button type="button" id="btn-fp-checkin" class="btn-secondary" style="padding: 0.75rem; font-size: 0.84rem; font-weight: 700; border-radius: var(--radius-sm); cursor: pointer; border-color: rgba(16, 185, 129, 0.45); color: #10b981;">
                        Office Check-In / Out (No Login)
                    </button>
                </div>

                <div style="display: flex; justify-content: center; gap: 1rem; flex-wrap: wrap;">
                    <button type="button" id="trigger-upload-login" style="background: transparent; border: none; padding: 0; font-size: 0.75rem; color: var(--text-muted); cursor: pointer; text-decoration: underline;">
                        Upload scan to sign in
                    </button>
                    <button type="button" id="trigger-upload-checkin" style="background: transparent; border: none; padding: 0; font-size: 0.75rem; color: #10b981; cursor: pointer; text-decoration: underline;">
                        Upload scan for check-in only
                    </button>
                    <a href="{{ route('attendance.kiosk') }}" style="font-size: 0.75rem; color: var(--primary-hover); text-decoration: underline; font-weight: 700;">
                        Open Rotating Fingerprint Kiosk →
                    </a>
                    <input type="file" id="fp-login-file" accept="image/png,image/bmp,image/jpeg,image/webp" style="display: none;">
                </div>

                <div id="fp-login-status" style="display: none; padding: 0.7rem 0.9rem; border-radius: var(--radius-sm); font-size: 0.82rem; font-weight: 600;"></div>
            </div>

            {{-- Footer --}}
            <div style="text-align: center; border-top: 1px solid var(--card-border); padding-top: 1.15rem; font-size: 0.85rem; color: var(--text-muted);">
                Need a new SaaS store account?
                <a href="{{ route('register') }}" style="color: var(--primary-hover); text-decoration: none; font-weight: 600; margin-left: 0.25rem;">Register New Shop</a>
            </div>
        </div>

    </div>

    <script>
        // Password Visibility Toggle
        const toggleBtn = document.getElementById('toggle-password');
        const passwordInput = document.getElementById('password');

        if (toggleBtn && passwordInput) {
            toggleBtn.addEventListener('click', () => {
                const isPassword = passwordInput.getAttribute('type') === 'password';
                passwordInput.setAttribute('type', isPassword ? 'text' : 'password');
                toggleBtn.textContent = isPassword ? 'Hide' : 'Show';
            });
        }

        // Theme Toggle Handler
        const themeBtn = document.getElementById('theme-toggle-btn');
        if (themeBtn) {
            themeBtn.addEventListener('click', () => {
                const isLight = document.documentElement.classList.contains('light');
                if (isLight) {
                    document.documentElement.classList.add('dark');
                    document.documentElement.classList.remove('light-theme', 'light');
                    localStorage.setItem('theme', 'dark');
                } else {
                    document.documentElement.classList.add('light-theme', 'light');
                    document.documentElement.classList.remove('dark');
                    localStorage.setItem('theme', 'light');
                }
            });
        }

        // Mode Switching (Store vs SaaS Superadmin)
        function switchMode(mode) {
            const tabStore = document.getElementById('tab-store');
            const tabSaas = document.getElementById('tab-saas');
            const title = document.getElementById('login-title');
            const subtitle = document.getElementById('login-subtitle');
            const submitBtn = document.getElementById('submit-btn');

            if (mode === 'saas') {
                tabSaas.classList.add('active');
                tabStore.classList.remove('active');
                title.textContent = 'Superadmin Portal Sign In';
                subtitle.textContent = 'Enter global SaaS platform administrative credentials.';
                submitBtn.textContent = 'Sign In to SaaS Platform';
            } else {
                tabStore.classList.add('active');
                tabSaas.classList.remove('active');
                title.textContent = 'Sign in to your account';
                subtitle.textContent = 'Enter your tenant store credentials below to continue.';
                submitBtn.textContent = 'Sign In to Store';
            }
        }

        // Instant Fill Demo Helper
        function fillDemo(email, password, mode) {
            document.getElementById('email').value = email;
            document.getElementById('password').value = password;
            switchMode(mode);
        }
    </script>
    <script src="{{ asset('vendor/digitalpersona/websdk.client.ui.min.js') }}"></script>
    <script src="{{ asset('vendor/digitalpersona/fingerprint.sdk.min.js') }}"></script>
    <script src="{{ asset('vendor/zkteco/zkteco.sdk.js') }}"></script>
    <script>
        (function () {
            const btnFpLogin = document.getElementById('btn-fp-login');
            const btnFpCheckin = document.getElementById('btn-fp-checkin');
            const fpDriverSelect = document.getElementById('login-fp-driver');
            const fpFileInput = document.getElementById('fp-login-file');
            const triggerUploadLogin = document.getElementById('trigger-upload-login');
            const triggerUploadCheckin = document.getElementById('trigger-upload-checkin');
            const fpStatus = document.getElementById('fp-login-status');
            if (!btnFpLogin || !btnFpCheckin || !fpStatus) return;

            let fpUploadMode = 'login';

            const showFpStatus = (msg, ok) => {
                fpStatus.style.display = 'block';
                fpStatus.style.background = ok ? 'rgba(16, 185, 129, 0.14)' : 'rgba(239, 68, 68, 0.14)';
                fpStatus.style.color = ok ? '#10b981' : '#ef4444';
                fpStatus.textContent = msg;
            };

            const submitFingerprintLogin = async ({ imageBase64 = null, file = null }) => {
                const fd = new FormData();
                if (imageBase64) fd.append('image_base64', imageBase64);
                if (file) fd.append('fingerprint_image', file);

                const typedEmail = document.getElementById('email')?.value?.trim();
                if (typedEmail) fd.append('email', typedEmail);
                if (document.getElementById('remember')?.checked) fd.append('remember', '1');

                const res = await fetch('{{ route("login.fingerprint") }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    body: fd,
                });
                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || 'Fingerprint login failed.');
                }
                showFpStatus(data.message || 'Signed in! Redirecting...', true);
                window.location.href = data.redirect || '{{ url("/") }}';
            };

            const submitFingerprintCheckinOnly = async ({ imageBase64 = null, file = null }) => {
                const fd = new FormData();
                if (imageBase64) fd.append('image_base64', imageBase64);
                if (file) fd.append('fingerprint_image', file);

                const res = await fetch('{{ route("attendance.kiosk_checkin") }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    body: fd,
                });
                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || 'Check-in failed.');
                }
                showFpStatus(data.message || 'Attendance recorded.', true);
            };

            const captureDigitalPersona = async () => {
                if (!window.WebSdk || !window.Fingerprint?.WebApi) {
                    throw new Error('HID DigitalPersona SDK did not load.');
                }
                const api = new window.Fingerprint.WebApi();
                const devices = await api.enumerateDevices();
                if (!Array.isArray(devices) || devices.length === 0) {
                    throw new Error('No DigitalPersona reader detected. Ensure USB reader and HID Lite Client are running.');
                }

                return await new Promise((resolve, reject) => {
                    let settled = false;
                    const timer = setTimeout(async () => {
                        if (settled) return;
                        settled = true;
                        try { await api.stopAcquisition(); } catch (ignored) {}
                        reject(new Error('Scan timed out (15s). Place finger firmly on the sensor and try again.'));
                    }, 15000);

                    const done = async (fn, val) => {
                        if (settled) return;
                        settled = true;
                        clearTimeout(timer);
                        try { await api.stopAcquisition(); } catch (ignored) {}
                        fn(val);
                    };

                    api.onCommunicationFailed = () => done(reject, new Error('Cannot reach HID Authentication Device Client on this PC.'));
                    api.onErrorOccurred = (ev) => done(reject, new Error(`DigitalPersona reader error (${ev?.error ?? 'unknown'}).`));
                    api.onSamplesAcquired = (ev) => {
                        try {
                            const raw = typeof ev.samples === 'string' ? JSON.parse(ev.samples) : ev.samples;
                            const first = Array.isArray(raw) ? raw[0] : raw;
                            const sample = typeof first === 'string' ? first : (first?.Data || first?.data);
                            if (!sample) return done(reject, new Error('Empty sample received.'));
                            const b64 = typeof window.Fingerprint.b64UrlTo64 === 'function'
                                ? window.Fingerprint.b64UrlTo64(sample)
                                : sample;
                            done(resolve, b64);
                        } catch (e) {
                            done(reject, new Error('Failed to parse fingerprint sample.'));
                        }
                    };

                    api.startAcquisition(window.Fingerprint.SampleFormat.PngImage, devices[0])
                        .catch((err) => done(reject, new Error(err?.message || 'Failed to start scanner.')));
                });
            };

            if (fpDriverSelect) {
                try {
                    const saved = JSON.parse(localStorage.getItem('retailstore_fp_bridge') || 'null');
                    if (saved?.preset) {
                        const hasOption = Array.from(fpDriverSelect.options).some((opt) => opt.value === saved.preset);
                        if (hasOption) {
                            fpDriverSelect.value = saved.preset;
                        }
                    }
                } catch (ignored) {}

                fpDriverSelect.addEventListener('change', () => {
                    let prev = {};
                    try {
                        prev = JSON.parse(localStorage.getItem('retailstore_fp_bridge') || 'null') || {};
                    } catch (ignored) {}
                    const nextPreset = fpDriverSelect.value;
                    localStorage.setItem('retailstore_fp_bridge', JSON.stringify({
                        ...prev,
                        preset: nextPreset,
                        url: nextPreset === 'zkteco' && !prev.url ? 'http://127.0.0.1:8081/capture' : (nextPreset === 'zkteco_sdk' ? '' : (prev.url || '')),
                    }));
                });
            }

            const captureFromBridge = async () => {
                let cfg = { preset: fpDriverSelect?.value || 'digitalpersona' };
                try {
                    cfg = JSON.parse(localStorage.getItem('retailstore_fp_bridge') || 'null') || cfg;
                } catch (ignored) {}
                if (fpDriverSelect?.value) {
                    cfg.preset = fpDriverSelect.value;
                }

                if (!cfg.preset || cfg.preset === 'digitalpersona') {
                    return await captureDigitalPersona();
                }

                if (cfg.preset === 'zkteco_sdk') {
                    if (!window.ZKTecoSDK) {
                        throw new Error('ZKTeco WebSDK script did not load.');
                    }
                    const res = await window.ZKTecoSDK.captureFingerprint({
                        baseUrl: cfg.url || '',
                        timeoutMs: 15000,
                    });
                    return res.base64;
                }

                const targetUrl = (cfg.url || '').trim() || 'http://127.0.0.1:8081/capture';
                if (targetUrl.startsWith('ws://') || targetUrl.startsWith('wss://')) {
                    if (!window.ZKTecoSDK) {
                        throw new Error('ZKTeco WebSocket adapter did not load.');
                    }
                    const wsRes = await window.ZKTecoSDK.captureViaWebSocket(targetUrl, 15000);
                    return wsRes.base64;
                }

                const opts = { method: cfg.method || 'POST', headers: { 'Accept': 'application/json' } };
                if ((cfg.method || 'POST') === 'POST') {
                    opts.headers['Content-Type'] = 'application/json';
                    opts.body = JSON.stringify({ Timeout: 10000, Quality: 50, ImageFormat: 'PNG' });
                }
                const res = await fetch(targetUrl, opts);
                if (!res.ok) throw new Error(`Scanner bridge HTTP ${res.status}`);
                const json = await res.json();
                const extracted = window.ZKTecoSDK ? window.ZKTecoSDK.extractImage(json) : null;
                if (extracted?.base64) return extracted.base64;
                const b64 = json.BMPBase64 || json.ImageBase64 || json.image_base64 || json.base64 || json.image;
                if (!b64) throw new Error('Scanner bridge did not return an image.');
                return b64;
            };

            btnFpLogin.addEventListener('click', async () => {
                btnFpLogin.disabled = true;
                btnFpCheckin.disabled = true;
                btnFpLogin.textContent = 'Place finger on scanner...';
                fpStatus.style.display = 'none';
                try {
                    const imageBase64 = await captureFromBridge();
                    btnFpLogin.textContent = 'Verifying fingerprint...';
                    await submitFingerprintLogin({ imageBase64 });
                } catch (err) {
                    showFpStatus(err.message || 'Fingerprint login failed.', false);
                } finally {
                    btnFpLogin.disabled = false;
                    btnFpCheckin.disabled = false;
                    btnFpLogin.textContent = 'Scan Finger to Sign In';
                }
            });

            btnFpCheckin.addEventListener('click', async () => {
                btnFpLogin.disabled = true;
                btnFpCheckin.disabled = true;
                btnFpCheckin.textContent = 'Place finger on scanner...';
                fpStatus.style.display = 'none';
                try {
                    const imageBase64 = await captureFromBridge();
                    btnFpCheckin.textContent = 'Recording check-in...';
                    await submitFingerprintCheckinOnly({ imageBase64 });
                } catch (err) {
                    showFpStatus(err.message || 'Office check-in failed.', false);
                } finally {
                    btnFpLogin.disabled = false;
                    btnFpCheckin.disabled = false;
                    btnFpCheckin.textContent = 'Office Check-In / Out (No Login)';
                }
            });

            if (triggerUploadLogin && fpFileInput) {
                triggerUploadLogin.addEventListener('click', () => {
                    fpUploadMode = 'login';
                    fpFileInput.click();
                });
            }

            if (triggerUploadCheckin && fpFileInput) {
                triggerUploadCheckin.addEventListener('click', () => {
                    fpUploadMode = 'checkin';
                    fpFileInput.click();
                });
            }

            if (fpFileInput) {
                fpFileInput.addEventListener('change', async () => {
                    const file = fpFileInput.files?.[0];
                    if (!file) return;
                    btnFpLogin.disabled = true;
                    btnFpCheckin.disabled = true;
                    fpStatus.style.display = 'none';
                    try {
                        if (fpUploadMode === 'checkin') {
                            await submitFingerprintCheckinOnly({ file });
                        } else {
                            await submitFingerprintLogin({ file });
                        }
                    } catch (err) {
                        showFpStatus(err.message || 'Fingerprint scan failed.', false);
                    } finally {
                        fpFileInput.value = '';
                        btnFpLogin.disabled = false;
                        btnFpCheckin.disabled = false;
                    }
                });
            }
        })();

        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('{{ asset('service-worker.js') }}').catch((err) => {
                    console.warn('PWA service worker registration failed:', err);
                });
            });
        }
    </script>
</body>
</html>
