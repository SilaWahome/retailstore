<template>
    <div
        class="min-h-screen flex bg-slate-50 text-slate-900"
        @touchstart.passive="onTouchStart"
        @touchend.passive="onTouchEnd"
    >
        <!-- Mobile Backdrop -->
        <div
            v-if="mobileOpen"
            class="fixed inset-0 bg-slate-900/50 backdrop-blur-[1px] z-40 lg:hidden print:hidden"
            @click="mobileOpen = false"
        ></div>

        <!-- Independent Hotel & Hospitality Sidebar -->
        <aside
            class="print:hidden fixed lg:sticky top-0 left-0 z-50 h-screen h-[100dvh] overflow-hidden w-72 lg:w-64 shrink-0 bg-slate-900 text-slate-100 flex flex-col border-r border-slate-800 transition-transform duration-200 lg:translate-x-0 overscroll-contain"
            :class="mobileOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <!-- Brand Header -->
            <div class="h-16 px-4 flex items-center justify-between border-b border-slate-800">
                <div class="flex items-center gap-2.5 min-w-0">
                    <img
                        v-if="tenant?.logo"
                        :src="appUrl('/storage/' + tenant.logo)"
                        :alt="tenant?.name || 'Logo'"
                        class="w-9 h-9 rounded-xl object-cover bg-white shadow-sm shrink-0"
                    />
                    <div
                        v-else
                        class="w-9 h-9 rounded-xl bg-emerald-500 text-white font-extrabold flex items-center justify-center text-lg shadow-sm shrink-0"
                    >
                        {{ (tenant?.name || 'H').charAt(0).toUpperCase() }}
                    </div>
                    <div class="min-w-0">
                        <div class="font-bold text-sm leading-tight text-white truncate">
                            {{ tenant?.name || 'Hospitality' }}
                        </div>
                        <div class="text-[11px] font-medium text-slate-400 truncate">
                            {{ tenant?.plan_name || 'Plan' }} • <span class="uppercase">{{ user?.role }}</span>
                        </div>
                    </div>
                </div>
                <button
                    type="button"
                    class="lg:hidden text-slate-400 hover:text-white p-1"
                    @click="mobileOpen = false"
                >
                    ✕
                </button>
            </div>

            <!-- Grouped Submenu Navigation -->
            <nav
                class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-3 py-4 space-y-4"
                style="scrollbar-width: thin; scrollbar-color: rgba(148, 163, 184, 0.45) transparent;"
                @click="handleNavClick"
            >
                <!-- Hotel & Front Desk -->
                <div v-if="canSeeRoomsNav">
                    <button
                        type="button"
                        @click.stop="openGroups.hotel = !openGroups.hotel"
                        class="w-full min-h-[40px] flex items-center justify-between px-2.5 py-2 text-[11px] font-bold uppercase tracking-wider text-slate-400 hover:text-slate-200 active:scale-[0.98] touch-manipulation"
                    >
                        <span>Hotel & Front Desk</span>
                        <span>{{ openGroups.hotel ? '▾' : '▸' }}</span>
                    </button>
                    <div v-show="openGroups.hotel" class="mt-1 space-y-1">
                        <Link
                            v-if="hasFeature('room_booking')"
                            :href="appUrl('/hotel/rooms')"
                            class="min-h-[44px] flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-sm font-semibold transition active:scale-[0.98] touch-manipulation"
                            :class="isActive('/hotel/rooms') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white'"
                        >
                            <span>🛏️</span>
                            <span>Rooms & Folios</span>
                        </Link>
                        <a
                            v-if="hasFeature('room_booking')"
                            :href="appUrl('/hotel/availability')"
                            class="min-h-[44px] flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-sm font-semibold transition active:scale-[0.98] touch-manipulation"
                            :class="isActive('/hotel/availability') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white'"
                        >
                            <span>📅</span>
                            <span>Availability & Rates</span>
                        </a>
                        <a
                            v-if="!hasFeature('room_booking')"
                            :href="appUrl('/support')"
                            class="min-h-[44px] flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-medium text-slate-400 hover:bg-slate-800 active:scale-[0.98] touch-manipulation"
                            title="Upgrade to Hotel Starter (UGX 170k) to unlock Room Bookings"
                        >
                            <span>🛏️ Rooms</span>
                            <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300">Pro</span>
                        </a>
                    </div>
                </div>

                <!-- Restaurant & Kitchen (POS / KOT) -->
                <div v-if="canSeeTables || canSeeKds || isAdminOrManager">
                    <button
                        type="button"
                        @click.stop="openGroups.restaurant = !openGroups.restaurant"
                        class="w-full min-h-[40px] flex items-center justify-between px-2.5 py-2 text-[11px] font-bold uppercase tracking-wider text-slate-400 hover:text-slate-200 active:scale-[0.98] touch-manipulation"
                    >
                        <span>Restaurant & KOT</span>
                        <span>{{ openGroups.restaurant ? '▾' : '▸' }}</span>
                    </button>
                    <div v-show="openGroups.restaurant" class="mt-1 space-y-1">
                        <Link
                            v-if="canSeeTables"
                            :href="appUrl('/restaurant/tables')"
                            class="min-h-[44px] flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-sm font-semibold transition active:scale-[0.98] touch-manipulation"
                            :class="isActive('/restaurant/tables') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white'"
                        >
                            <span>🍽️</span>
                            <span>Floor & Table POS</span>
                        </Link>

                        <Link
                            v-if="canSeeKds"
                            :href="appUrl('/restaurant/kds')"
                            class="min-h-[44px] flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-sm font-semibold transition active:scale-[0.98] touch-manipulation"
                            :class="isActive('/restaurant/kds') ? 'bg-amber-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white'"
                        >
                            <span>🍳</span>
                            <span>Kitchen (KDS / KOT)</span>
                        </Link>

                        <Link
                            v-if="isAdminOrManager"
                            :href="appUrl('/restaurant/menu-setup')"
                            class="min-h-[44px] flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-sm font-semibold transition active:scale-[0.98] touch-manipulation"
                            :class="isActive('/restaurant/menu-setup') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white'"
                        >
                            <span>📋</span>
                            <span>Menu & BOM Setup</span>
                        </Link>

                        <a
                            v-if="isAdminOrManager"
                            :href="appUrl('/restaurant/perishable')"
                            class="min-h-[44px] flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-sm font-semibold transition active:scale-[0.98] touch-manipulation"
                            :class="isActive('/restaurant/perishable') ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white'"
                        >
                            <span>🥩</span>
                            <span>Perishables, Par & 86</span>
                        </a>
                    </div>
                </div>

                <!-- Back Office & Reports (Owner / Manager / Accountant) -->
                <div v-if="canViewReports || isAdminOrManager">
                    <button
                        type="button"
                        @click.stop="openGroups.backoffice = !openGroups.backoffice"
                        class="w-full min-h-[40px] flex items-center justify-between px-2.5 py-2 rounded-lg text-[11px] font-bold uppercase tracking-wider text-slate-400 hover:text-slate-100 hover:bg-slate-800/60 active:scale-[0.98] touch-manipulation transition"
                    >
                        <span>Back Office & Reports</span>
                        <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="openGroups.backoffice ? 'rotate-90' : ''" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z" clip-rule="evenodd" /></svg>
                    </button>
                    <div v-show="openGroups.backoffice" class="mt-1.5 ml-3 pl-2.5 border-l border-slate-700/80 space-y-0.5">
                        <a v-if="isAdminOrManager" :href="appUrl('/sales')" class="min-h-[38px] flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] font-medium text-slate-300 hover:bg-slate-800 hover:text-white active:scale-[0.98] touch-manipulation transition">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3 13h4v8H3v-8zm7-5h4v13h-4V8zm7-5h4v18h-4V3z"/></svg>
                            <span>Sales Overview</span>
                        </a>
                        <a v-if="canViewReports" :href="appUrl('/reports')" class="min-h-[38px] flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] font-medium text-slate-300 hover:bg-slate-800 hover:text-white active:scale-[0.98] touch-manipulation transition">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6m4 6V7m4 10v-3M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                            <span>TPLA & Reports</span>
                        </a>
                        <a v-if="isAdminOrManager" :href="appUrl('/products')" class="min-h-[38px] flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] font-medium text-slate-300 hover:bg-slate-800 hover:text-white active:scale-[0.98] touch-manipulation transition">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10"/></svg>
                            <span>Stock & Products</span>
                        </a>
                        <a v-if="isAdminOrManager" :href="appUrl('/non-sellable-inventory')" class="min-h-[38px] flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] font-medium text-slate-300 hover:bg-slate-800 hover:text-white active:scale-[0.98] touch-manipulation transition">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/></svg>
                            <span>Non-Sellable Inventory</span>
                        </a>
                        <a v-if="canViewReports" :href="appUrl('/purchase-orders')" class="min-h-[38px] flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] font-medium text-slate-300 hover:bg-slate-800 hover:text-white active:scale-[0.98] touch-manipulation transition">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            <span>Purchase Orders</span>
                        </a>
                        <a v-if="canViewReports" :href="appUrl('/expenses')" class="min-h-[38px] flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] font-medium text-slate-300 hover:bg-slate-800 hover:text-white active:scale-[0.98] touch-manipulation transition">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V6m0 12v-2"/></svg>
                            <span>Daily Expenses</span>
                        </a>
                        <a v-if="canViewReports" :href="appUrl('/payroll')" class="min-h-[38px] flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] font-medium text-slate-300 hover:bg-slate-800 hover:text-white active:scale-[0.98] touch-manipulation transition">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                            <span>Payroll & Journals</span>
                        </a>
                        <a :href="appUrl('/payroll/my-payslips')" class="min-h-[38px] flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] font-medium text-slate-300 hover:bg-slate-800 hover:text-white active:scale-[0.98] touch-manipulation transition">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            <span>My Payslips</span>
                        </a>
                        <a v-if="isAdminOrManager" :href="appUrl('/users')" class="min-h-[38px] flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] font-medium text-slate-300 hover:bg-slate-800 hover:text-white active:scale-[0.98] touch-manipulation transition">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            <span>Staff & Users</span>
                        </a>
                        <a v-if="isAdminOrManager" :href="appUrl('/attendance/biometrics')" class="min-h-[38px] flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] font-medium text-slate-300 hover:bg-slate-800 hover:text-white active:scale-[0.98] touch-manipulation transition">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 11c0 1.657-1.343 3-3 3m6-3a3 3 0 10-6 0v3m9-3a6 6 0 10-12 0v3m15-3a9 9 0 10-18 0v3m7 5h4"/></svg>
                            <span>Biometrics & QR</span>
                        </a>
                        <a v-if="isAdmin" :href="appUrl('/branches')" class="min-h-[38px] flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] font-medium text-slate-300 hover:bg-slate-800 hover:text-white active:scale-[0.98] touch-manipulation transition">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                            <span>Branches</span>
                        </a>
                        <a v-if="isAdmin" :href="appUrl('/settings')" class="min-h-[38px] flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] font-medium text-slate-300 hover:bg-slate-800 hover:text-white active:scale-[0.98] touch-manipulation transition">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            <span>Settings</span>
                        </a>
                        <a :href="appUrl('/support')" class="min-h-[38px] flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] font-medium text-slate-300 hover:bg-slate-800 hover:text-white active:scale-[0.98] touch-manipulation transition">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
                            <span>Support & Billing</span>
                        </a>
                    </div>
                </div>
            </nav>

            <!-- Sidebar Footer -->
            <div class="p-3 border-t border-slate-800 space-y-2">
                <button
                    v-if="canInstallPwa"
                    type="button"
                    @click="installPwa"
                    class="w-full min-h-[40px] px-3 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white flex items-center justify-center gap-2 active:scale-[0.98] touch-manipulation transition"
                >
                    <span>📲</span>
                    <span>Install App</span>
                </button>
                <button
                    type="button"
                    @click="toggleTheme"
                    class="w-full min-h-[40px] px-3 py-2 rounded-xl text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-200 flex items-center justify-center gap-2 active:scale-[0.98] touch-manipulation transition"
                >
                    <span>{{ isDark ? '☀️' : '🌙' }}</span>
                    <span>{{ isDark ? 'Switch to Light Mode' : 'Switch to Dark Mode' }}</span>
                </button>
                <div class="flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-xs font-semibold text-white truncate">{{ user?.name }}</div>
                        <div class="text-[11px] text-slate-400 uppercase">{{ user?.role }}</div>
                    </div>
                    <a
                        :href="appUrl('/logout')"
                        class="min-h-[36px] inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-semibold bg-rose-500/15 hover:bg-rose-500/25 text-rose-300 transition shrink-0"
                    >
                        Sign Out
                    </a>
                </div>
            </div>
        </aside>

        <!-- Main Workspace -->
        <div class="flex-1 min-w-0 flex flex-col">
            <!-- Slim Mobile / Context Topbar -->
            <header class="print:hidden bg-white border-b border-slate-200 px-4 lg:px-6 h-14 flex items-center justify-between sticky top-0 z-30 lg:hidden">
                <button
                    type="button"
                    class="px-2.5 py-1.5 rounded-lg border border-slate-200 text-slate-700 text-sm font-semibold"
                    @click="mobileOpen = true"
                >
                    ☰ Menu
                </button>
                <div class="font-bold text-sm text-slate-900 truncate">{{ tenant?.name || 'Hospitality' }}</div>
                <a :href="appUrl('/logout')" class="text-xs font-semibold text-slate-600">Sign Out</a>
            </header>

            <!-- Impersonation Return Banner -->
            <div
                v-if="page.props.auth?.impersonating"
                class="print:hidden bg-indigo-600 text-white px-4 lg:px-6 py-2.5 flex flex-wrap items-center justify-between gap-2 text-sm"
            >
                <span class="font-medium">
                    Impersonating client: <strong>{{ page.props.auth?.impersonated_tenant_name || tenant?.name }}</strong>
                </span>
                <a
                    :href="appUrl('/saas/stop-impersonation')"
                    class="min-h-[36px] inline-flex items-center px-3.5 py-1.5 rounded-lg bg-white text-indigo-700 font-bold text-xs shadow-sm hover:bg-indigo-50 active:scale-[0.98] touch-manipulation transition"
                >
                    ← Return to Superadmin
                </a>
            </div>

            <!-- Flash Banners -->
            <div v-if="flash?.success || flash?.error" class="print:hidden px-4 lg:px-6 pt-3">
                <div v-if="flash.success" class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-2.5 rounded-xl text-sm font-medium">
                    {{ flash.success }}
                </div>
                <div v-if="flash.error" class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-2.5 rounded-xl text-sm font-medium">
                    {{ flash.error }}
                </div>
            </div>

            <!-- Main Content -->
            <main class="flex-1">
                <slot />
            </main>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { appUrl } from '../utils/url';

const page = usePage();
const user = computed(() => page.props.auth?.user);
const tenant = computed(() => page.props.auth?.tenant);
const flash = computed(() => page.props.flash);

const mobileOpen = ref(false);
const isDark = ref((typeof localStorage !== 'undefined' ? localStorage.getItem('theme') : 'dark') !== 'light');
const canInstallPwa = ref(typeof window !== 'undefined' && Boolean(window.__deferredPwaPrompt));

const onPwaInstallable = () => {
    canInstallPwa.value = Boolean(window.__deferredPwaPrompt);
};

const onPwaInstalled = () => {
    canInstallPwa.value = false;
};

const installPwa = async () => {
    const promptEvent = typeof window !== 'undefined' ? window.__deferredPwaPrompt : null;
    if (!promptEvent) return;
    canInstallPwa.value = false;
    await promptEvent.prompt();
    await promptEvent.userChoice.catch(() => null);
    window.__deferredPwaPrompt = null;
};

onMounted(() => {
    window.addEventListener('pwa:installable', onPwaInstallable);
    window.addEventListener('pwa:installed', onPwaInstalled);
    onPwaInstallable();
});

onUnmounted(() => {
    window.removeEventListener('pwa:installable', onPwaInstallable);
    window.removeEventListener('pwa:installed', onPwaInstalled);
});

const applyThemeClass = (dark) => {
    if (typeof document === 'undefined') return;
    if (dark) {
        document.documentElement.classList.add('dark');
        document.documentElement.classList.remove('light-theme', 'light');
        document.body.classList.add('dark');
        document.body.classList.remove('light-theme', 'light');
    } else {
        document.documentElement.classList.add('light-theme', 'light');
        document.documentElement.classList.remove('dark');
        document.body.classList.add('light-theme', 'light');
        document.body.classList.remove('dark');
    }
};

const toggleTheme = () => {
    isDark.value = !isDark.value;
    localStorage.setItem('theme', isDark.value ? 'dark' : 'light');
    applyThemeClass(isDark.value);
};

applyThemeClass(isDark.value);
const openGroups = reactive({
    hotel: true,
    restaurant: true,
    backoffice: false,
});

let touchStartX = 0;
let touchStartY = 0;

const onTouchStart = (e) => {
    const t = e.changedTouches?.[0];
    if (!t) return;
    touchStartX = t.clientX;
    touchStartY = t.clientY;
};

const onTouchEnd = (e) => {
    const t = e.changedTouches?.[0];
    if (!t) return;
    const dx = t.clientX - touchStartX;
    const dy = Math.abs(t.clientY - touchStartY);
    if (dy > 50) return; // ignore vertical scroll
    // Swipe right from left edge opens drawer
    if (!mobileOpen.value && touchStartX < 36 && dx > 55) {
        mobileOpen.value = true;
    } else if (mobileOpen.value && dx < -55) {
        // Swipe left closes drawer
        mobileOpen.value = false;
    }
};

const handleNavClick = (e) => {
    if (e.target.closest('a')) {
        mobileOpen.value = false;
    }
};

const hasFeature = (key) => (tenant.value?.features || []).includes(key);

const isAdmin = computed(() => ['admin', 'superadmin'].includes(user.value?.role));
const isAdminOrManager = computed(() => ['admin', 'manager', 'superadmin'].includes(user.value?.role));
const canViewReports = computed(() => ['admin', 'manager', 'accountant', 'superadmin'].includes(user.value?.role));
const canSeeTables = computed(() => ['admin', 'manager', 'cashier', 'receptionist', 'superadmin'].includes(user.value?.role) && hasFeature('table_management'));
const canSeeKds = computed(() => ['admin', 'manager', 'kitchen', 'superadmin'].includes(user.value?.role) && hasFeature('kds_display'));
const canSeeRoomsNav = computed(() => ['admin', 'manager', 'receptionist', 'superadmin'].includes(user.value?.role));

const isActive = (prefix) => page.url.includes(prefix);
</script>
