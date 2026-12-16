<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account - Luxeshop Cloud</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo.svg') }}">
    <style>
        :root {
            --accent-1: #f59e0b;
            --accent-2: #ea580c;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: radial-gradient(circle at top right, color-mix(in srgb, var(--accent-1) 18%, #f8fafc), #f3f4f6 60%);
            color: #0f172a;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem 1rem;
        }
        .auth-card {
            position: relative;
            width: 100%;
            max-width: 680px;
            background: #ffffff;
            border-radius: 28px;
            padding: 2.25rem 2rem;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.10);
            overflow: hidden;
        }
        .top-accent-svg {
            position: absolute;
            top: -12px;
            right: -12px;
            width: 190px;
            height: 155px;
            pointer-events: none;
            z-index: 0;
        }
        .card-inner { position: relative; z-index: 1; }
        .brand-row { display: flex; align-items: center; gap: 0.75rem; margin-bottom: 1.25rem; }
        .brand-badge {
            width: 44px; height: 44px; border-radius: 14px;
            background: linear-gradient(135deg, var(--accent-1), var(--accent-2));
            color: #fff; font-weight: 800; font-size: 1.2rem;
            display: flex; align-items: center; justify-content: center;
            box-shadow: 0 8px 18px color-mix(in srgb, var(--accent-2) 28%, transparent);
        }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0.9rem; }
        @media (max-width: 600px) {
            .form-grid { grid-template-columns: 1fr; }
            .auth-card { padding: 1.75rem 1.25rem; border-radius: 22px; }
        }
        .field { display: flex; flex-direction: column; gap: 0.3rem; }
        .field label { font-size: 0.78rem; font-weight: 600; color: #64748b; }
        .input-wrap { position: relative; display: flex; align-items: center; }
        .field input, .field select {
            width: 100%; padding: 0.7rem 0.9rem; border-radius: 12px;
            border: 1.5px solid #e2e8f0; background: #fff; color: #0f172a;
            font-size: 0.9rem; outline: none; transition: border-color 0.2s, box-shadow 0.2s;
        }
        .field input:focus, .field select:focus {
            border-color: var(--accent-1);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent-1) 18%, transparent);
        }
        .modules-section {
            margin-top: 1.25rem;
            padding: 1rem;
            border-radius: 16px;
            background: #f8fafc;
            border: 1.5px solid #e2e8f0;
        }
        .modules-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 0.65rem;
            margin-top: 0.65rem;
        }
        .module-card {
            display: flex; align-items: flex-start; gap: 0.6rem;
            padding: 0.75rem; border-radius: 12px; background: #ffffff;
            border: 1.5px solid #e2e8f0; cursor: pointer; transition: all 0.15s ease;
        }
        .module-card.selected {
            border-color: var(--accent-1);
            background: color-mix(in srgb, var(--accent-1) 6%, #ffffff);
        }
        .module-card input { margin-top: 0.2rem; accent-color: var(--accent-2); width: 16px; height: 16px; }
        .paywall-bar {
            margin-top: 0.9rem; padding: 0.85rem 1rem; border-radius: 12px;
            background: #0f172a; color: #fff;
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;
        }
        .cta-btn {
            margin-top: 1.25rem; width: 100%; padding: 0.9rem; border: none; border-radius: 999px;
            background: linear-gradient(135deg, var(--accent-1), var(--accent-2));
            color: #ffffff; font-size: 1rem; font-weight: 700; cursor: pointer;
            box-shadow: 0 12px 24px color-mix(in srgb, var(--accent-2) 30%, transparent);
        }
        .alert-err {
            background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c;
            padding: 0.75rem 1rem; border-radius: 12px; font-size: 0.84rem; margin-bottom: 1rem;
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
</head>
<body>
<div class="auth-card">
    <svg class="top-accent-svg" viewBox="0 0 200 170" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <defs>
            <linearGradient id="regBlobGrad" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0%" stop-color="var(--accent-1)" />
                <stop offset="100%" stop-color="var(--accent-2)" />
            </linearGradient>
        </defs>
        <path d="M55 0H200V145C175 160 142 152 132 124C122 96 92 98 76 74C60 50 32 30 55 0Z" fill="url(#regBlobGrad)" />
    </svg>

    <div class="card-inner">
        <div class="brand-row">
            <div class="brand-badge">L</div>
            <div>
                <h1 style="margin: 0; font-size: 1.35rem; font-weight: 800;">Create Account</h1>
                <p style="margin: 0.15rem 0 0; font-size: 0.82rem; color: #64748b;">
                    Pick only the modules you need &bull; Same login works on desktop &amp; phone
                </p>
            </div>
        </div>

        @if($errors->any())
            <div class="alert-err">{{ $errors->first() }}</div>
        @endif

        <form action="{{ route('register') }}" method="POST">
            @csrf

            <div class="form-grid">
                <div class="field">
                    <label for="shop_name">Business / Shop Name *</label>
                    <input id="shop_name" type="text" name="shop_name" value="{{ old('shop_name') }}" required placeholder="e.g. VMAX Radar Seguku">
                </div>
                <div class="field">
                    <label for="country_code">Country &amp; Currency *</label>
                    <select id="country_code" name="country_code" required>
                        @foreach($countries as $c)
                            <option value="{{ $c['code'] }}" {{ old('country_code', 'UG') === $c['code'] ? 'selected' : '' }}>
                                {{ $c['name'] }} ({{ $c['currency_code'] }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="name">Your Full Name *</label>
                    <input id="name" type="text" name="name" value="{{ old('name') }}" required placeholder="e.g. Alex Owner">
                </div>
                <div class="field">
                    <label for="email">Email ID *</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required placeholder="you@business.com">
                </div>
                <div class="field">
                    <label for="phone">Phone Number</label>
                    <input id="phone" type="text" name="phone" value="{{ old('phone') }}" placeholder="+256 700...">
                </div>
                <div class="field">
                    <label for="location">Location</label>
                    <input id="location" type="text" name="location" value="{{ old('location') }}" placeholder="Kampala / Nairobi">
                </div>
                <div class="field">
                    <label for="password">Password *</label>
                    <input id="password" type="password" name="password" required placeholder="Min. 6 characters">
                </div>
                <div class="field">
                    <label for="password_confirmation">Confirm Password *</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" required placeholder="Repeat password">
                </div>
            </div>

            {{-- Modular Paywall Selector --}}
            <div class="modules-section">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
                    <strong style="font-size: 0.9rem;">Select Modules to Unlock (USD)</strong>
                    <div style="display: inline-flex; background: #e2e8f0; border-radius: 999px; padding: 3px; gap: 3px;">
                        @php $oldCycle = old('billing_cycle', 'monthly'); @endphp
                        <input type="hidden" name="billing_cycle" id="billing_cycle_input" value="{{ $oldCycle }}">
                        <button type="button" id="cycle-monthly-btn" onclick="setBillingCycle('monthly')" style="border: none; border-radius: 999px; padding: 0.3rem 0.75rem; font-size: 0.74rem; font-weight: 700; cursor: pointer; background: {{ $oldCycle === 'monthly' ? '#0f172a' : 'transparent' }}; color: {{ $oldCycle === 'monthly' ? '#fff' : '#475569' }};">
                            Monthly
                        </button>
                        <button type="button" id="cycle-annual-btn" onclick="setBillingCycle('annual')" style="border: none; border-radius: 999px; padding: 0.3rem 0.75rem; font-size: 0.74rem; font-weight: 700; cursor: pointer; background: {{ $oldCycle === 'annual' ? '#0f172a' : 'transparent' }}; color: {{ $oldCycle === 'annual' ? '#fff' : '#475569' }};">
                            Pay Whole Year (Save {{ number_format($annualDiscountPct ?? 20, 0) }}%)
                        </button>
                    </div>
                </div>

                <div class="modules-grid">
                    @php $oldMods = old('modules', ['core_pos']); @endphp
                    @foreach($modules as $mod)
                        @php $checked = in_array($mod['key'], (array) $oldMods, true); @endphp
                        <label class="module-card {{ $checked ? 'selected' : '' }}">
                            <input type="checkbox"
                                   class="mod-checkbox"
                                   name="modules[]"
                                   value="{{ $mod['key'] }}"
                                   data-price="{{ $mod['price_usd'] }}"
                                   {{ $checked ? 'checked' : '' }}>
                            <div style="flex: 1;">
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.35rem;">
                                    <span style="font-weight: 700; font-size: 0.84rem; color: #0f172a;">{{ $mod['name'] }}</span>
                                    <span style="font-weight: 800; font-size: 0.82rem; color: var(--accent-2);">${{ number_format($mod['price_usd'], 2) }}</span>
                                </div>
                                <div style="font-size: 0.73rem; color: #64748b; margin-top: 0.2rem; line-height: 1.35;">
                                    {{ $mod['description'] }}
                                </div>
                            </div>
                        </label>
                    @endforeach
                </div>

                <div class="paywall-bar">
                    <div>
                        <div style="font-size: 0.74rem; color: #94a3b8;" id="plan-cycle-label">Selected Monthly Plan</div>
                        <div style="display: flex; align-items: baseline; gap: 0.5rem; flex-wrap: wrap;">
                            <div style="font-size: 1.15rem; font-weight: 800;" id="total-usd-label">$10.00 / month</div>
                            <span id="annual-savings-badge" style="display: none; font-size: 0.72rem; font-weight: 700; background: #10b981; color: #fff; padding: 0.15rem 0.5rem; border-radius: 999px;"></span>
                        </div>
                    </div>
                    <div style="text-align: right;">
                        <div style="font-size: 0.72rem; color: #94a3b8;">Rate: 1 USD = {{ number_format($usdExchangeRate ?? 3700, 0) }} UGX</div>
                        <div style="font-size: 0.95rem; font-weight: 700; color: #34d399;" id="total-ugx-label">UGX 37,000 / mo</div>
                    </div>
                </div>
            </div>

            <button type="submit" class="cta-btn">Register Now</button>
        </form>

        <p style="text-align: center; margin-top: 1.1rem; font-size: 0.84rem; color: #64748b;">
            Already have an account?
            <a href="{{ route('login') }}" style="color: var(--accent-2); font-weight: 700; text-decoration: none;">Login</a>
        </p>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const rate = {{ (float) ($usdExchangeRate ?? 3700) }};
    const annualDiscountPct = {{ (float) ($annualDiscountPct ?? 20) }};
    const checkboxes = document.querySelectorAll('.mod-checkbox');
    const usdLabel = document.getElementById('total-usd-label');
    const ugxLabel = document.getElementById('total-ugx-label');
    const cycleLabel = document.getElementById('plan-cycle-label');
    const savingsBadge = document.getElementById('annual-savings-badge');
    const cycleInput = document.getElementById('billing_cycle_input');
    const btnMonthly = document.getElementById('cycle-monthly-btn');
    const btnAnnual = document.getElementById('cycle-annual-btn');

    const recalc = () => {
        let totalUsd = 0;
        checkboxes.forEach(cb => {
            const card = cb.closest('.module-card');
            if (cb.checked) {
                totalUsd += parseFloat(cb.dataset.price || '0');
                card?.classList.add('selected');
            } else {
                card?.classList.remove('selected');
            }
        });

        const cycle = cycleInput?.value === 'annual' ? 'annual' : 'monthly';
        if (cycle === 'annual') {
            const fullYear = totalUsd * 12;
            const discounted = fullYear * (1 - (annualDiscountPct / 100));
            const saved = fullYear - discounted;
            cycleLabel.textContent = `Whole-Year Deal (${annualDiscountPct}% Off 12 Months)`;
            usdLabel.innerHTML = `<span style="text-decoration:line-through;opacity:0.6;font-size:0.85rem;margin-right:0.35rem;">$${fullYear.toFixed(2)}</span> $${discounted.toFixed(2)} / year`;
            ugxLabel.textContent = `UGX ${Math.round(discounted * rate).toLocaleString()} / yr`;
            savingsBadge.style.display = 'inline-block';
            savingsBadge.textContent = `Save $${saved.toFixed(2)}!`;
        } else {
            cycleLabel.textContent = 'Selected Monthly Plan (14-day free trial)';
            usdLabel.textContent = `$${totalUsd.toFixed(2)} / month`;
            ugxLabel.textContent = `UGX ${Math.round(totalUsd * rate).toLocaleString()} / mo`;
            savingsBadge.style.display = 'none';
        }
    };

    window.setBillingCycle = (mode) => {
        if (cycleInput) cycleInput.value = mode;
        if (btnMonthly && btnAnnual) {
            btnMonthly.style.background = mode === 'monthly' ? '#0f172a' : 'transparent';
            btnMonthly.style.color = mode === 'monthly' ? '#fff' : '#475569';
            btnAnnual.style.background = mode === 'annual' ? '#0f172a' : 'transparent';
            btnAnnual.style.color = mode === 'annual' ? '#fff' : '#475569';
        }
        recalc();
    };

    checkboxes.forEach(cb => cb.addEventListener('change', recalc));
    recalc();
});
</script>
</body>
</html>
