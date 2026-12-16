@if(Auth::check())
@php
    $tourUser = Auth::user();
    $tourRole = $tourUser->role ?? 'cashier';
    $tourCompleted = !is_null($tourUser->onboarding_completed_at);

    $allRoleSteps = [
        'admin' => [
            ['selector' => null, 'title' => 'Welcome, Store Administrator', 'body' => 'Let us take a quick 1-minute tour of your workspace so you know where to configure settings, add staff, manage stock, and open the POS.'],
            ['selector' => '[data-tour="sales"]', 'title' => 'Store Dashboard', 'body' => "Monitor today's revenue, active orders, low-stock alerts, and daily staff clock-ins from your central dashboard."],
            ['selector' => '[data-tour="pos"]', 'title' => 'POS Checkout', 'body' => 'Ring up customer sales, apply discounts, print receipts, and process cash or mobile money payments.'],
            ['selector' => '[data-tour="restaurant-tables"]', 'title' => 'Floor & Table POS', 'body' => 'Manage dine-in tables, assign servers ("Served By"), send tickets to the kitchen, and settle bills.'],
            ['selector' => '[data-tour="hotel-rooms"]', 'title' => 'Rooms & Guest Folios', 'body' => 'Handle guest check-ins, room charges, folios, and housekeeping statuses.'],
            ['selector' => '[data-tour="branch-switcher"]', 'title' => 'Branch Switcher', 'body' => 'Switch between individual branches or view combined totals across all locations from the top bar.'],
            ['selector' => '[data-tour="branches"]', 'title' => 'Branch Management', 'body' => 'Create new branches, assign branch codes, and manage active store locations.'],
            ['selector' => '[data-tour="users"]', 'title' => 'Add Staff & Roles', 'body' => 'Add cashiers, managers, accountants, receptionists, or kitchen staff, and configure role permissions.'],
            ['selector' => '[data-tour="biometrics"]', 'title' => 'Biometrics & QR Attendance', 'body' => 'Enroll staff fingerprints, download attendance QR codes, and review daily clock-in/out logs.'],
            ['selector' => '[data-tour="products"]', 'title' => 'Products & Inventory', 'body' => 'Add sellable items, set prices, track stock quantities, and manage categories.'],
            ['selector' => '[data-tour="reports"]', 'title' => 'Reports & Exports', 'body' => 'Export sales reports, balance sheets, TPLA, and attendance sheets in PDF or Excel.'],
            ['selector' => '[data-tour="settings"]', 'title' => 'Business Settings', 'body' => 'Upload your logo, set receipt letterhead details, brand colors, office hours, off days, and paywall billing.'],
        ],
        'manager' => [
            ['selector' => null, 'title' => 'Welcome, Manager', 'body' => 'Here is a quick walkthrough of your daily management tools: sales monitoring, POS, staff, and inventory.'],
            ['selector' => '[data-tour="sales"]', 'title' => 'Store Dashboard', 'body' => 'Track daily sales performance, low-stock alerts, and staff attendance at a glance.'],
            ['selector' => '[data-tour="pos"]', 'title' => 'POS Checkout', 'body' => 'Open the point of sale to process sales or assist cashiers during busy hours.'],
            ['selector' => '[data-tour="restaurant-tables"]', 'title' => 'Floor & Table POS', 'body' => 'Oversee active tables, assign waiters/waitresses, and settle table tickets.'],
            ['selector' => '[data-tour="hotel-rooms"]', 'title' => 'Rooms & Guest Folios', 'body' => 'Manage room bookings, check-ins, and guest folio payments.'],
            ['selector' => '[data-tour="branch-switcher"]', 'title' => 'Branch Switcher', 'body' => 'Switch between branches or view combined branch figures here.'],
            ['selector' => '[data-tour="users"]', 'title' => 'Staff Management', 'body' => 'Add team members, view staff profile cards, and check their sales tickets and attendance.'],
            ['selector' => '[data-tour="products"]', 'title' => 'Products & Inventory', 'body' => 'Update product stock, prices, and non-sellable supplies.'],
            ['selector' => '[data-tour="kds"]', 'title' => 'Kitchen Display (KDS)', 'body' => 'Audit live and previous-day Kitchen Order Tickets (KOTs).'],
            ['selector' => '[data-tour="reports"]', 'title' => 'Reports & Exports', 'body' => 'Generate and export PDF/Excel sales and financial reports.'],
            ['selector' => '[data-tour="attendance-checkin"]', 'title' => 'Daily Shift Check-In', 'body' => 'Use this button to clock in at the start of your shift and clock out when closing.'],
        ],
        'cashier' => [
            ['selector' => null, 'title' => 'Welcome to Your Cashier Workspace', 'body' => 'Let us show you where to process sales, manage quotations, check in for your shift, and view your payslips.'],
            ['selector' => '[data-tour="cashier-dashboard"]', 'title' => 'Cashier Dashboard', 'body' => 'Review your daily sales summary and recent transactions.'],
            ['selector' => '[data-tour="pos"]', 'title' => 'POS Checkout', 'body' => 'Scan or search items, select the customer or server, accept cash or mobile money, and print receipts.'],
            ['selector' => '[data-tour="restaurant-tables"]', 'title' => 'Floor & Table POS', 'body' => 'Select tables, add items, send kitchen tickets, and charge guests with automatic change calculation.'],
            ['selector' => '[data-tour="quotations"]', 'title' => 'Quotations', 'body' => 'Create and manage customer price quotes before converting them into sales.'],
            ['selector' => '[data-tour="attendance-checkin"]', 'title' => 'Clock In & Out', 'body' => 'Remember to check in when your shift starts and check out when you finish.'],
            ['selector' => '[data-tour="my-payslips"]', 'title' => 'My Payslips', 'body' => 'View and download your approved payslips and year-to-date tax summary.'],
        ],
        'receptionist' => [
            ['selector' => null, 'title' => 'Welcome, Front Desk', 'body' => 'Here is where to manage room bookings, availability calendars, restaurant tables, and your shift attendance.'],
            ['selector' => '[data-tour="hotel-rooms"]', 'title' => 'Rooms & Guest Folios', 'body' => 'Check guests in and out, post room charges, and record folio payments.'],
            ['selector' => '[data-tour="hotel-availability"]', 'title' => 'Availability & Rate Calendar', 'body' => 'Check room availability by date and manage daily rate plans.'],
            ['selector' => '[data-tour="restaurant-tables"]', 'title' => 'Floor & Table POS', 'body' => 'Take dine-in or room-service orders and charge them to tables or rooms.'],
            ['selector' => '[data-tour="attendance-checkin"]', 'title' => 'Daily Check-In', 'body' => 'Record your shift start and end times right here.'],
            ['selector' => '[data-tour="my-payslips"]', 'title' => 'My Payslips', 'body' => 'Access your approved payslips anytime.'],
        ],
        'kitchen' => [
            ['selector' => null, 'title' => 'Welcome to the Kitchen Display', 'body' => 'Let us show you where incoming orders appear and how to log your shift attendance.'],
            ['selector' => '[data-tour="kds"]', 'title' => 'Kitchen Display (KDS)', 'body' => 'View incoming Kitchen Order Tickets (KOTs), mark items preparing/ready, and review previous-day KOTs.'],
            ['selector' => '[data-tour="attendance-checkin"]', 'title' => 'Daily Check-In', 'body' => 'Clock in when your kitchen shift begins and clock out at close.'],
            ['selector' => '[data-tour="my-payslips"]', 'title' => 'My Payslips', 'body' => 'View your approved payslips and earnings history.'],
        ],
        'accountant' => [
            ['selector' => null, 'title' => 'Welcome, Accountant', 'body' => 'Here is a quick guide to financial reports, expenses, purchase orders, and payroll.'],
            ['selector' => '[data-tour="reports"]', 'title' => 'Reports & Exports', 'body' => 'Access TPLA, Balance Sheet, Sales Reports, and export clean PDF/Excel documents.'],
            ['selector' => '[data-tour="expenses"]', 'title' => 'Daily Expenses', 'body' => 'Record and categorize operational expenses so net profit stays accurate.'],
            ['selector' => '[data-tour="purchase-orders"]', 'title' => 'Purchase Orders (XPOs)', 'body' => 'Track supplier orders, stock deliveries, and payables.'],
            ['selector' => '[data-tour="payroll"]', 'title' => 'Payroll & Journals', 'body' => 'Run monthly payroll, track salary advances, and mark runs disbursed.'],
            ['selector' => '[data-tour="my-payslips"]', 'title' => 'My Payslips', 'body' => 'View your own approved pay stubs.'],
        ],
        'superadmin' => [
            ['selector' => null, 'title' => 'Welcome, SaaS Superadmin', 'body' => 'Manage client subscriptions, module pricing, USD/UGX exchange rates, and platform-wide analytics.'],
            ['selector' => '[data-tour="saas"]', 'title' => 'SaaS Dashboard', 'body' => 'Configure USD module prices, manage client packages & modules, and monitor platform revenue.'],
            ['selector' => '[data-tour="users"]', 'title' => 'User & Staff Management', 'body' => 'Inspect and manage user accounts across the platform.'],
            ['selector' => '[data-tour="biometrics"]', 'title' => 'Biometrics & QR Attendance', 'body' => 'Manage biometric scanner templates and attendance records.'],
        ],
    ];

    $roleSteps = $allRoleSteps[$tourRole] ?? $allRoleSteps['cashier'];
@endphp

<style>
    .tour-trigger-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.42rem 0.8rem;
        border-radius: 999px;
        border: 1px solid var(--card-border);
        background: rgba(139, 92, 246, 0.12);
        color: var(--text-main);
        font-size: 0.8rem;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.2s ease;
        white-space: nowrap;
    }
    .tour-trigger-btn:hover {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px var(--primary-glow);
        transform: translateY(-1px);
    }
    #tour-backdrop {
        position: fixed;
        inset: 0;
        z-index: 9997;
        display: none;
        background: transparent;
    }
    #tour-backdrop.no-target {
        background: rgba(2, 6, 23, 0.72);
        backdrop-filter: blur(3px);
    }
    #tour-spotlight {
        position: fixed;
        z-index: 9998;
        border-radius: 10px;
        pointer-events: none;
        display: none;
        box-shadow: 0 0 0 9999px rgba(2, 6, 23, 0.72), 0 0 0 3px var(--primary), 0 0 24px var(--primary-glow);
        transition: top 0.25s ease, left 0.25s ease, width 0.25s ease, height 0.25s ease;
    }
    #tour-card {
        position: fixed;
        z-index: 10000;
        width: min(390px, calc(100vw - 24px));
        background: var(--card-bg, #0f172a);
        color: var(--text-main, #f8fafc);
        border: 1px solid var(--card-border, rgba(255,255,255,0.12));
        border-top: 3px solid var(--primary, #8b5cf6);
        border-radius: 16px;
        padding: 1.15rem 1.25rem;
        box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55);
        display: none;
        backdrop-filter: blur(20px);
    }
    .tour-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        margin-bottom: 0.55rem;
    }
    .tour-role-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.7rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        padding: 0.22rem 0.65rem;
        border-radius: 999px;
        background: color-mix(in srgb, var(--primary) 18%, transparent);
        color: var(--primary);
        border: 1px solid color-mix(in srgb, var(--primary) 35%, transparent);
    }
    .tour-step-count {
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--text-muted);
    }
    .tour-progress-track {
        height: 4px;
        width: 100%;
        background: rgba(148, 163, 184, 0.2);
        border-radius: 999px;
        overflow: hidden;
        margin-bottom: 0.85rem;
    }
    .tour-progress-fill {
        height: 100%;
        background: var(--primary);
        border-radius: 999px;
        transition: width 0.25s ease;
    }
    #tour-title {
        font-size: 1.05rem;
        font-weight: 800;
        margin: 0 0 0.4rem 0;
        line-height: 1.3;
    }
    #tour-body {
        font-size: 0.86rem;
        line-height: 1.55;
        color: var(--text-muted);
        margin: 0 0 1rem 0;
    }
    .tour-actions {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        flex-wrap: wrap;
    }
    .tour-btn {
        border: 1px solid var(--card-border);
        background: rgba(255, 255, 255, 0.05);
        color: var(--text-main);
        font-size: 0.8rem;
        font-weight: 600;
        padding: 0.45rem 0.8rem;
        border-radius: 8px;
        cursor: pointer;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }
    .tour-btn-primary {
        background: var(--primary);
        border-color: var(--primary);
        color: #fff;
        font-weight: 700;
    }
    .tour-btn-ghost {
        border-color: transparent;
        background: transparent;
        color: var(--text-muted);
        padding-left: 0.35rem;
        padding-right: 0.35rem;
    }
</style>

<div id="tour-backdrop"></div>
<div id="tour-spotlight"></div>
<div id="tour-card" role="dialog" aria-modal="true" aria-labelledby="tour-title">
    <div class="tour-header">
        <span class="tour-role-pill" id="tour-role-label">{{ ucfirst($tourRole) }} Guide</span>
        <span class="tour-step-count" id="tour-step-count">Step 1 of 1</span>
    </div>
    <div class="tour-progress-track">
        <div class="tour-progress-fill" id="tour-progress-fill" style="width: 0%;"></div>
    </div>
    <h3 id="tour-title">Welcome</h3>
    <p id="tour-body"></p>
    <div class="tour-actions">
        <button type="button" class="tour-btn tour-btn-ghost" id="tour-skip-btn">Skip Guide</button>
        <div style="display: flex; align-items: center; gap: 0.45rem;">
            <a href="#" id="tour-goto-link" class="tour-btn" style="display: none;">Open</a>
            <button type="button" class="tour-btn" id="tour-prev-btn">Back</button>
            <button type="button" class="tour-btn tour-btn-primary" id="tour-next-btn">Next</button>
        </div>
    </div>
</div>

<script>
(() => {
    const userRole = @json($tourRole);
    const userId = @json($tourUser->id);
    const onboardingCompleted = @json($tourCompleted);
    const completeUrl = @json(route('onboarding.complete'));
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const roleSteps = @json($roleSteps);

    const backdrop = document.getElementById('tour-backdrop');
    const spotlight = document.getElementById('tour-spotlight');
    const card = document.getElementById('tour-card');
    const roleLabel = document.getElementById('tour-role-label');
    const stepCountEl = document.getElementById('tour-step-count');
    const progressFill = document.getElementById('tour-progress-fill');
    const titleEl = document.getElementById('tour-title');
    const bodyEl = document.getElementById('tour-body');
    const prevBtn = document.getElementById('tour-prev-btn');
    const nextBtn = document.getElementById('tour-next-btn');
    const skipBtn = document.getElementById('tour-skip-btn');
    const gotoLink = document.getElementById('tour-goto-link');

    let activeSteps = [];
    let currentIdx = 0;

    function buildStepsForCurrentDom() {
        return (Array.isArray(roleSteps) ? roleSteps : []).filter(step => {
            if (!step.selector) return true;
            return Boolean(document.querySelector(step.selector));
        });
    }

    function positionSpotlightAndCard(targetEl) {
        if (!targetEl) {
            spotlight.style.display = 'none';
            backdrop.classList.add('no-target');
            card.style.top = '50%';
            card.style.left = '50%';
            card.style.transform = 'translate(-50%, -50%)';
            return;
        }

        backdrop.classList.remove('no-target');
        const inSidebar = Boolean(targetEl.closest('#sidebarNav'));
        if (inSidebar && window.innerWidth <= 960 && typeof window.openSidebar === 'function') {
            window.openSidebar();
        }
        targetEl.scrollIntoView({ block: 'nearest', behavior: 'smooth' });

        setTimeout(() => {
            const rect = targetEl.getBoundingClientRect();
            const pad = 6;
            spotlight.style.display = 'block';
            spotlight.style.top = `${Math.max(4, rect.top - pad)}px`;
            spotlight.style.left = `${Math.max(4, rect.left - pad)}px`;
            spotlight.style.width = `${Math.min(window.innerWidth - 8, rect.width + pad * 2)}px`;
            spotlight.style.height = `${rect.height + pad * 2}px`;

            card.style.transform = 'none';
            const cardW = Math.min(390, window.innerWidth - 24);
            const cardH = card.offsetHeight || 220;

            let left = rect.right + 16;
            let top = rect.top;

            if (left + cardW > window.innerWidth - 12) {
                left = Math.max(12, Math.min(rect.left, window.innerWidth - cardW - 12));
                top = rect.bottom + 14;
            }
            if (top + cardH > window.innerHeight - 12) {
                top = Math.max(12, rect.top - cardH - 14);
            }
            if (top < 12) top = 12;

            card.style.left = `${left}px`;
            card.style.top = `${top}px`;
        }, 60);
    }

    function renderStep() {
        const step = activeSteps[currentIdx];
        if (!step) return;

        const total = activeSteps.length;
        roleLabel.textContent = `${userRole.charAt(0).toUpperCase() + userRole.slice(1)} Guide`;
        stepCountEl.textContent = `Step ${currentIdx + 1} of ${total}`;
        progressFill.style.width = `${Math.round(((currentIdx + 1) / total) * 100)}%`;
        titleEl.textContent = step.title;
        bodyEl.textContent = step.body;

        prevBtn.style.display = currentIdx === 0 ? 'none' : 'inline-flex';
        nextBtn.textContent = currentIdx === total - 1 ? 'Finish Guide' : 'Next';

        const targetEl = step.selector ? document.querySelector(step.selector) : null;
        if (targetEl && targetEl.tagName === 'A' && targetEl.getAttribute('href')) {
            gotoLink.href = targetEl.getAttribute('href');
            gotoLink.style.display = 'inline-flex';
        } else {
            gotoLink.style.display = 'none';
        }

        positionSpotlightAndCard(targetEl);
    }

    function markCompleted() {
        try {
            localStorage.setItem(`luxeshop_tour_done_${userId}`, '1');
        } catch (e) {}

        fetch(completeUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
            },
            body: JSON.stringify({}),
        }).catch(() => {});
    }

    function closeTour(persist = true) {
        backdrop.style.display = 'none';
        spotlight.style.display = 'none';
        card.style.display = 'none';
        if (persist) {
            markCompleted();
        }
    }

    window.startOnboardingTour = (force = true) => {
        activeSteps = buildStepsForCurrentDom();
        if (!activeSteps.length) return;
        currentIdx = 0;
        backdrop.style.display = 'block';
        card.style.display = 'block';
        renderStep();
    };

    prevBtn?.addEventListener('click', () => {
        if (currentIdx > 0) {
            currentIdx--;
            renderStep();
        }
    });

    nextBtn?.addEventListener('click', () => {
        if (currentIdx < activeSteps.length - 1) {
            currentIdx++;
            renderStep();
        } else {
            closeTour(true);
        }
    });

    skipBtn?.addEventListener('click', () => closeTour(true));
    backdrop?.addEventListener('click', () => closeTour(true));

    document.addEventListener('keydown', (e) => {
        if (card.style.display !== 'block') return;
        if (e.key === 'Escape') closeTour(true);
        if (e.key === 'ArrowRight') nextBtn?.click();
        if (e.key === 'ArrowLeft' && currentIdx > 0) prevBtn?.click();
    });

    window.addEventListener('resize', () => {
        if (card.style.display === 'block') {
            renderStep();
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        const localDone = (() => {
            try { return localStorage.getItem(`luxeshop_tour_done_${userId}`) === '1'; } catch (e) { return false; }
        })();

        if (!onboardingCompleted && !localDone) {
            setTimeout(() => window.startOnboardingTour(false), 350);
        }
    });
})();
</script>
@endif
