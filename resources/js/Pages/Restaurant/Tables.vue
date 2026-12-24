<template>
    <HospitalityLayout>
        <!-- VIEW 1: FLOOR PLAN -->
        <div v-if="!activeTable" class="p-4 lg:p-6 max-w-7xl mx-auto print:hidden">
            <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
                <div>
                    <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Floor Plan & Tables</h1>
                    <p class="text-sm text-slate-500">Tap any table to open or manage an order.</p>
                </div>

                <div class="flex items-center gap-2">
                    <div class="bg-white border border-slate-200 rounded-xl p-1 flex items-center">
                        <button
                            @click="viewMode = '3d'"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition"
                            :class="viewMode === '3d' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                        >
                            3D Floor
                        </button>
                        <button
                            @click="viewMode = 'grid'"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition"
                            :class="viewMode === 'grid' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                        >
                            Grid View
                        </button>
                    </div>
                    <button
                        v-if="isAdminOrManager"
                        @click="showAreaModal = true"
                        class="px-3.5 py-2.5 rounded-xl bg-white border border-slate-200 text-sm font-semibold text-slate-700 hover:bg-slate-50 shadow-sm"
                    >
                        + Area
                    </button>
                    <button
                        v-if="isAdminOrManager && areas.length > 0"
                        @click="showTableModal = true"
                        class="px-3.5 py-2.5 rounded-xl bg-emerald-600 text-white text-sm font-semibold hover:bg-emerald-700 shadow-sm"
                    >
                        + Add Table
                    </button>
                </div>
            </div>

            <!-- Legend -->
            <div class="flex flex-wrap items-center gap-4 text-xs font-semibold text-slate-600 mb-5">
                <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-emerald-500"></span> Available</span>
                <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-amber-500"></span> Occupied (In Prep)</span>
                <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-sky-600"></span> Bill Printed</span>
                <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-yellow-400"></span> Cleaning</span>
                <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-purple-500"></span> Reserved</span>
            </div>

            <!-- Area Tabs -->
            <div v-if="areas.length > 0" class="flex gap-2 overflow-x-auto pb-2 mb-6">
                <button
                    v-for="area in areas"
                    :key="area.id"
                    @click="selectedAreaId = area.id"
                    class="px-4 py-2.5 rounded-xl text-sm font-bold whitespace-nowrap transition"
                    :class="selectedAreaId === area.id ? 'bg-slate-900 text-white shadow-sm' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-100'"
                >
                    {{ area.name }} ({{ area.tables.length }})
                </button>
            </div>

            <div v-else class="bg-white rounded-2xl border border-dashed border-slate-300 p-12 text-center">
                <p class="text-slate-600 font-semibold mb-2">No dining areas configured yet.</p>
                <p class="text-sm text-slate-400 mb-4">Create your first dining area (e.g. Main Dining, Terrace, Bar) to add tables.</p>
                <button
                    v-if="isAdminOrManager"
                    @click="showAreaModal = true"
                    class="px-5 py-2.5 rounded-xl bg-emerald-600 text-white font-semibold text-sm hover:bg-emerald-700"
                >
                    Create First Dining Area
                </button>
            </div>

            <!-- 3D Floor Plan View -->
            <FloorPlan3D
                v-if="currentArea && viewMode === '3d'"
                :area="currentArea"
                :areas="areas"
                :can-edit="isAdminOrManager"
                @select-table="openTable"
                @layout-saved="router.reload({ only: ['areas'] })"
            />

            <!-- Table Grid View -->
            <div v-if="currentArea && viewMode === 'grid'" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-4">
                <button
                    v-for="table in currentArea.tables"
                    :key="table.id"
                    @click="openTable(table)"
                    class="text-left p-5 rounded-2xl border-2 transition active:scale-95 shadow-sm flex flex-col justify-between min-h-[140px]"
                    :class="tableCardClass(table)"
                >
                    <div class="flex items-start justify-between">
                        <span class="text-xl font-extrabold">{{ table.table_number }}</span>
                        <span class="text-[11px] font-bold uppercase px-2 py-0.5 rounded-full bg-white/80">
                            {{ tableDisplayStatus(table) }}
                        </span>
                    </div>

                    <div class="mt-4">
                        <div class="text-xs opacity-80 font-medium">
                            Seats: {{ table.seating_capacity }}
                            <span v-if="table.current_order"> • Guests: {{ table.current_order.guest_count }}</span>
                        </div>
                        <div v-if="table.current_order?.served_by_name" class="mt-1 inline-block text-[11px] font-bold px-2 py-0.5 rounded-full bg-white/85 text-slate-800">
                            Served by: {{ table.current_order.served_by_name }}
                        </div>
                        <div v-if="table.current_order" class="text-base font-extrabold mt-1">
                            {{ formatUgx(table.current_order.total_amount_ugx) }}
                        </div>
                        <div v-else class="text-xs font-semibold mt-1 opacity-75">
                            Tap to start order
                        </div>
                    </div>
                </button>
            </div>
        </div>

        <!-- VIEW 2: MODERN 2-PANE RESTAURANT POS (Matches Brand Theme Combo) -->
        <div v-else class="flex flex-col lg:flex-row h-[calc(100vh-3.5rem)] lg:h-screen overflow-hidden print:hidden bg-slate-50">
            <!-- Center: Top Bar + Category Icon Cards + Menu Grid -->
            <section class="flex-1 flex flex-col min-w-0 overflow-hidden">
                <!-- Search & Back Header -->
                <div class="bg-white border-b border-slate-200 px-4 lg:px-6 py-3 flex flex-wrap items-center justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-3 flex-1 min-w-[220px]">
                        <button
                            @click="activeTable = null"
                            class="min-h-[40px] px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs shrink-0 active:scale-95 touch-manipulation"
                        >
                            ← Floor Plan
                        </button>
                        <div class="relative flex-1 max-w-md">
                            <input
                                v-model="searchQuery"
                                type="text"
                                placeholder="Search product, dish, or drink..."
                                class="w-full pl-4 pr-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500"
                            />
                        </div>
                    </div>
                    <div class="flex items-center gap-2 text-xs font-semibold text-slate-500">
                        <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700 font-bold">{{ filteredMenuItems.length }} items</span>
                    </div>
                </div>

                <!-- Scrollable Menu Body -->
                <div class="flex-1 overflow-y-auto p-4 lg:p-6 space-y-5">
                    <!-- Category Icon Cards -->
                    <div>
                        <div class="text-xs font-extrabold uppercase tracking-wider text-slate-400 mb-2.5">Category</div>
                        <div class="flex gap-2.5 overflow-x-auto pb-1">
                            <button
                                @click="selectedCategoryId = null"
                                class="min-w-[92px] px-3.5 py-3 rounded-2xl border text-center transition shrink-0 active:scale-95 touch-manipulation flex flex-col items-center gap-1.5"
                                :class="selectedCategoryId === null ? 'border-brand-primary bg-brand-primary-soft text-brand-primary shadow-sm' : 'bg-white border-slate-200 text-slate-600 hover:border-slate-300'"
                            >
                                <span class="text-lg">🍽️</span>
                                <span class="text-xs font-bold whitespace-nowrap">All Menu</span>
                            </button>
                            <button
                                v-for="cat in categories"
                                :key="cat.id"
                                @click="selectedCategoryId = cat.id"
                                class="min-w-[92px] px-3.5 py-3 rounded-2xl border text-center transition shrink-0 active:scale-95 touch-manipulation flex flex-col items-center gap-1.5"
                                :class="selectedCategoryId === cat.id ? 'border-brand-primary bg-brand-primary-soft text-brand-primary shadow-sm' : 'bg-white border-slate-200 text-slate-600 hover:border-slate-300'"
                            >
                                <span class="text-lg">{{ categoryIcon(cat.name) }}</span>
                                <span class="text-xs font-bold whitespace-nowrap">{{ cat.name }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Special Menu Grid -->
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <h2 class="text-sm font-extrabold text-slate-800">Menu Items</h2>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-3.5">
                            <div
                                v-for="item in filteredMenuItems"
                                :key="item.id"
                                class="p-3.5 bg-white rounded-2xl border border-slate-200/90 shadow-sm hover:border-brand-primary hover:shadow-md transition flex flex-col justify-between text-center"
                            >
                                <div class="flex flex-col items-center">
                                    <img
                                        v-if="item.image_path"
                                        :src="appUrl('/storage/' + item.image_path)"
                                        :alt="item.name"
                                        class="w-full max-w-[300px] max-h-[300px] aspect-square object-contain mx-auto rounded-xl mb-2.5 border border-slate-100 bg-slate-50"
                                        loading="lazy"
                                    />
                                    <div
                                        v-else
                                        class="w-16 h-16 rounded-full mb-2.5 flex items-center justify-center text-xl font-extrabold bg-slate-100 text-slate-600"
                                    >
                                        {{ item.station === 'bar' ? '🥤' : '🍲' }}
                                    </div>
                                    <div class="font-bold text-slate-900 text-sm leading-snug line-clamp-2">{{ item.name }}</div>
                                    <div class="mt-1 flex items-center justify-center gap-1.5">
                                        <span
                                            class="text-[10px] font-bold uppercase px-1.5 py-0.5 rounded-full"
                                            :class="item.station === 'bar' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600'"
                                        >
                                            {{ item.station === 'bar' ? 'Direct' : item.station }}
                                        </span>
                                        <span v-if="item.modifier_groups?.length" class="text-[10px] font-semibold text-amber-600">
                                            +Opts
                                        </span>
                                    </div>
                                </div>
                                <div class="mt-3 space-y-2">
                                    <div class="font-extrabold text-slate-900 text-sm">{{ formatUgx(item.price_ugx) }}</div>
                                    <div class="flex gap-1.5">
                                        <button
                                            type="button"
                                            @click="handleMenuItemClick(item)"
                                            class="flex-1 min-h-[38px] py-1.5 px-3 rounded-full bg-brand-primary text-white font-extrabold text-xs tracking-wide shadow-sm hover:opacity-90 active:scale-95 touch-manipulation transition"
                                        >
                                            + ADD
                                        </button>
                                        <button
                                            type="button"
                                            @click="openAddonModal(item)"
                                            class="min-h-[38px] py-1.5 px-2.5 rounded-full bg-amber-50 border border-amber-300 text-amber-800 font-bold text-[11px] hover:bg-amber-100 active:scale-95 touch-manipulation transition whitespace-nowrap"
                                            title="Add priced kitchen add-ons (e.g. Extra Cheese) & quantity"
                                        >
                                            + Add-ons
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Right: Order Details Panel -->
            <aside class="w-full lg:w-[390px] bg-white border-t lg:border-t-0 lg:border-l border-slate-200 flex flex-col shrink-0">
                <div class="p-4 border-b border-slate-200 flex items-center justify-between">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Order Details</div>
                        <h2 class="font-extrabold text-lg text-slate-900">Table {{ activeTable.table_number }}</h2>
                        <p class="text-xs text-slate-500">
                            {{ activeOrder ? `Order #${activeOrder.id} • ${activeOrder.status.toUpperCase()}` : 'New Open Ticket' }}
                            <span v-if="activeOrder?.served_by_name" class="font-bold text-emerald-700"> • Ticket: {{ activeOrder.served_by_name }}</span>
                        </p>
                    </div>
                    <button
                        v-if="activeTable.status === 'cleaning'"
                        @click="markTableAvailable(activeTable)"
                        class="px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-800 text-xs font-bold"
                    >
                        Mark Clean
                    </button>
                </div>

                <!-- Waitress / Served By Allocation (Single-Manager / Cashier Control) -->
                <div class="px-4 py-3 border-b border-slate-200 bg-slate-50/70 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <label for="served-by-waitress" class="text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                            Waitress / Served By *
                        </label>
                        <span v-if="activeOrder?.served_by_name" class="text-[11px] font-bold text-emerald-700">
                            Active: {{ activeOrder.served_by_name }}
                        </span>
                    </div>
                    <select
                        id="served-by-waitress"
                        ref="servedByInputRef"
                        v-model="selectedServerName"
                        @change="serverValidationError = ''"
                        class="w-full px-3 py-2 rounded-xl border text-xs font-semibold bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-500"
                        :class="serverValidationError ? 'border-rose-500 ring-1 ring-rose-400' : 'border-slate-300'"
                    >
                        <option value="">-- Select Registered Staff --</option>
                        <option v-for="srv in (servers || [])" :key="srv" :value="srv">{{ srv }}</option>
                    </select>
                    <div v-if="servers && servers.length" class="flex flex-wrap gap-1.5">
                        <button
                            v-for="srv in servers.slice(0, 8)"
                            :key="srv"
                            type="button"
                            @click="selectedServerName = srv; serverValidationError = ''"
                            class="px-2 py-1 rounded-full text-[11px] font-bold border transition cursor-pointer"
                            :class="selectedServerName === srv ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-200 hover:border-slate-400'"
                        >
                            {{ srv }}
                        </button>
                    </div>
                    <p v-if="serverValidationError" class="text-[11px] font-bold text-rose-600">
                        {{ serverValidationError }}
                    </p>
                </div>

                <!-- Ticket Lines -->
                <div class="flex-1 overflow-y-auto p-4 space-y-4">
                    <!-- Fired / Running Order Items -->
                    <div v-if="activeOrder?.items?.length">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2">Running Table Orders</div>
                        <div class="space-y-2">
                            <div
                                v-for="(line, idx) in activeOrder.items"
                                :key="'fired-' + line.id"
                                class="flex justify-between items-start text-sm bg-slate-50 p-2.5 rounded-xl border border-slate-100"
                            >
                                <div class="flex-1 pr-2">
                                    <div class="font-semibold text-slate-800">
                                        <span class="text-xs font-extrabold text-slate-400 mr-1">{{ idx + 1 }}.</span>
                                        {{ line.quantity }}x {{ line.item_name }}
                                        <span
                                            class="text-[10px] font-bold px-1.5 py-0.5 rounded ml-1"
                                            :class="line.status === 'served' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800'"
                                        >
                                            {{ line.status }}
                                        </span>
                                    </div>
                                    <div v-if="line.modifiers?.length" class="text-xs text-slate-600 mt-0.5 space-y-0.5">
                                        <div v-for="(m, mi) in line.modifiers" :key="mi">
                                            + {{ Number(m.quantity || 1) }}x {{ m.name }}
                                            <span v-if="Number(m.total_price ?? (Number(m.extra_price || 0) * Number(m.quantity || 1))) > 0" class="text-emerald-700 font-semibold">
                                                (+{{ formatUgx(m.total_price ?? (Number(m.extra_price || 0) * Number(m.quantity || 1))) }})
                                            </span>
                                        </div>
                                    </div>
                                    <div v-if="line.special_notes" class="text-xs text-rose-600 font-semibold">
                                        Note: {{ line.special_notes }}
                                    </div>
                                    <div v-if="canModifyActiveOrder" class="flex items-center gap-1.5 mt-2 flex-wrap">
                                        <button type="button" @click="adjustFiredItemQty(line, -1)" :disabled="isSubmitting" class="w-7 h-7 rounded-lg bg-white border border-slate-300 text-xs font-extrabold hover:bg-slate-100 disabled:opacity-50">-</button>
                                        <span class="text-xs font-bold px-1">{{ line.quantity }}</span>
                                        <button type="button" @click="adjustFiredItemQty(line, 1)" :disabled="isSubmitting" class="w-7 h-7 rounded-lg bg-white border border-slate-300 text-xs font-extrabold hover:bg-slate-100 disabled:opacity-50">+</button>
                                        <button type="button" @click="openSwapItemModal('fired', line)" :disabled="isSubmitting" class="px-2 h-7 rounded-lg bg-sky-50 border border-sky-200 text-sky-800 text-[11px] font-bold hover:bg-sky-100 disabled:opacity-50">
                                            Change Item
                                        </button>
                                        <button type="button" @click="removeFiredItem(line)" :disabled="isSubmitting" class="px-2 h-7 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-[11px] font-bold hover:bg-rose-100 disabled:opacity-50">
                                            Remove
                                        </button>
                                    </div>
                                </div>
                                <div class="font-bold text-slate-900 whitespace-nowrap">
                                    {{ formatUgx((Number(line.unit_price) + Number(line.modifiers_total)) * line.quantity) }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Pending Items (Not Yet Fired) -->
                    <div v-if="pendingCart.length">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-brand-primary mb-2">New Items (Ready)</div>
                        <div class="space-y-2">
                            <div
                                v-for="(line, idx) in pendingCart"
                                :key="'pend-' + idx"
                                class="flex justify-between items-start text-sm bg-brand-primary-soft border border-brand-primary/30 p-2.5 rounded-xl"
                            >
                                <div class="flex-1 pr-2">
                                    <div class="font-bold text-slate-900">{{ line.quantity }}x {{ line.name }}</div>
                                    <div v-if="line.modifiers?.length" class="text-xs text-slate-600 mt-0.5 space-y-0.5">
                                        <div v-for="(m, mi) in line.modifiers" :key="mi">
                                            + {{ Number(m.quantity || 1) }}x {{ m.name }}
                                            <span v-if="Number(m.total_price ?? (Number(m.extra_price || 0) * Number(m.quantity || 1))) > 0" class="text-emerald-700 font-semibold">
                                                (+{{ formatUgx(m.total_price ?? (Number(m.extra_price || 0) * Number(m.quantity || 1))) }})
                                            </span>
                                        </div>
                                    </div>
                                    <div v-if="line.special_notes" class="text-xs text-rose-600 font-semibold">
                                        Note: {{ line.special_notes }}
                                    </div>
                                    <div class="flex items-center gap-1.5 mt-2 flex-wrap">
                                        <button @click="decrementPending(idx)" class="w-8 h-8 rounded-lg bg-white border border-slate-300 text-sm font-extrabold active:scale-95 touch-manipulation">-</button>
                                        <span class="text-xs font-bold">Seat {{ line.seat_number }}</span>
                                        <button @click="line.quantity++" class="w-8 h-8 rounded-lg bg-white border border-slate-300 text-sm font-extrabold active:scale-95 touch-manipulation">+</button>
                                        <button @click="editPendingItem(idx)" type="button" class="px-2.5 h-8 rounded-lg bg-amber-50 border border-amber-300 text-amber-800 text-[11px] font-bold hover:bg-amber-100">
                                            Add-ons
                                        </button>
                                        <button @click="openSwapItemModal('pending', idx)" type="button" class="px-2.5 h-8 rounded-lg bg-sky-50 border border-sky-200 text-sky-800 text-[11px] font-bold hover:bg-sky-100">
                                            Change Item
                                        </button>
                                        <button @click="removePendingItem(idx)" type="button" class="px-2.5 h-8 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-[11px] font-bold hover:bg-rose-100">
                                            Remove
                                        </button>
                                    </div>
                                </div>
                                <div class="font-bold text-slate-900 whitespace-nowrap">
                                    {{ formatUgx(lineTotal(line)) }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-if="!activeOrder?.items?.length && !pendingCart.length" class="text-center py-10 text-slate-400 text-sm">
                        Tap <strong>+ ADD</strong> on any item to build this table's order.
                    </div>
                </div>

                <!-- Totals & Action Tray -->
                <div class="p-4 border-t border-slate-200 bg-slate-50 space-y-3">
                    <div class="space-y-1 text-sm">
                        <div class="flex justify-between text-slate-600">
                            <span>Subtotal</span>
                            <span class="font-semibold">{{ formatUgx(combinedSubtotal) }}</span>
                        </div>
                        <div v-if="taxRate > 0" class="flex justify-between text-slate-600">
                            <span>Tax ({{ taxRate }}%)</span>
                            <span class="font-semibold">{{ formatUgx(combinedTax) }}</span>
                        </div>
                        <div class="flex justify-between text-lg font-extrabold text-slate-900 pt-1.5 border-t border-slate-200">
                            <span>Total</span>
                            <span>{{ formatUgx(combinedTotal) }}</span>
                        </div>
                    </div>

                    <div v-if="pendingCart.length > 0" class="grid grid-cols-1 gap-2">
                        <button
                            @click="fireOrder(false)"
                            :disabled="isSubmitting"
                            class="w-full py-3 rounded-full bg-brand-secondary hover:opacity-90 active:scale-[0.99] touch-manipulation text-white font-extrabold text-xs tracking-wide shadow-sm disabled:opacity-50"
                        >
                            {{ isSubmitting ? 'Sending...' : 'SEND TO KITCHEN (KOT)' }}
                        </button>
                        <button
                            @click="fireOrder(true)"
                            :disabled="isSubmitting"
                            class="w-full py-2.5 rounded-full bg-slate-800 hover:bg-slate-900 active:scale-[0.99] touch-manipulation text-white font-extrabold text-xs shadow-sm disabled:opacity-50"
                        >
                            {{ isSubmitting ? 'Adding...' : 'ADD DIRECT / NO KITCHEN (DRINKS)' }}
                        </button>
                    </div>

                    <div v-if="activeOrder" class="space-y-2">
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                @click="printCustomerBill"
                                class="py-2.5 rounded-full bg-white border border-slate-300 text-slate-700 font-bold text-xs hover:bg-slate-100 active:scale-95 touch-manipulation"
                            >
                                🖨️ Print Bill
                            </button>
                            <button
                                @click="showSplitModal = true"
                                class="py-2.5 rounded-full bg-white border border-slate-300 text-slate-700 font-bold text-xs hover:bg-slate-100 active:scale-95 touch-manipulation"
                            >
                                Split Bill
                            </button>
                        </div>
                        <button
                            @click="openChargeModal"
                            class="w-full py-3 rounded-full bg-brand-primary text-white font-extrabold text-sm shadow-sm hover:opacity-90 active:scale-[0.99] touch-manipulation"
                        >
                            Charge {{ formatUgx(combinedTotal) }}
                        </button>
                    </div>
                </div>
            </aside>
        </div>

        <!-- PRINTABLE THERMAL SLIP (KOT or Customer Bill) -->
        <div v-if="printSlipText" class="hidden print:block p-4 font-mono text-xs whitespace-pre-wrap">
            {{ printSlipText }}
        </div>

        <!-- KITCHEN ADD-ONS & MODIFIERS NATIVE DIALOG -->
        <dialog
            ref="addonDialogRef"
            aria-labelledby="addon-modal-title"
            class="addon-modal-dialog bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 p-0 text-slate-900"
            @close="onAddonDialogClose"
        >
            <div v-if="modifierItem" class="flex flex-col max-h-[90vh]">
                <div class="p-5 border-b border-slate-200 flex justify-between items-start gap-3">
                    <div>
                        <h1 id="addon-modal-title" class="font-extrabold text-lg text-slate-900 leading-tight">{{ modifierItem.name }}</h1>
                        <p class="text-xs text-emerald-700 font-bold mt-0.5">Base Price: {{ formatUgx(modifierItem.price_ugx) }}</p>
                    </div>
                    <form method="dialog" class="m-0">
                        <button type="submit" value="cancel" class="px-2.5 py-1 rounded-lg text-slate-500 hover:bg-slate-100 font-bold text-sm cursor-pointer">✕</button>
                    </form>
                </div>

                <div class="p-5 overflow-y-auto space-y-4">
                    <!-- Menu-configured Priced Add-ons -->
                    <div v-for="group in modalAvailableGroups" :key="group.id" class="space-y-2">
                        <div class="text-xs font-extrabold uppercase tracking-wide text-slate-500 flex justify-between">
                            <span>{{ group.name }}</span>
                            <span v-if="!isGroupAttachedToModalItem(group.id)" class="text-[10px] font-semibold text-slate-400">Available Add-ons</span>
                        </div>
                        <div class="space-y-2">
                            <div
                                v-for="mod in group.modifiers"
                                :key="mod.id"
                                class="flex items-center justify-between gap-2 p-2.5 rounded-xl border transition"
                                :class="modifierQty(mod.id) > 0 ? 'border-emerald-500 bg-emerald-50/70' : 'border-slate-200 bg-white'"
                            >
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-900 truncate">{{ mod.name }}</div>
                                    <div class="text-[11px] font-semibold text-emerald-700">
                                        +{{ formatUgx(mod.extra_price) }} each
                                        <span v-if="modifierQty(mod.id) > 0" class="text-slate-600">
                                            (Subtotal: {{ formatUgx(Number(mod.extra_price) * modifierQty(mod.id)) }})
                                        </span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button
                                        type="button"
                                        @click="stepModifierQty(mod, -1)"
                                        class="w-7 h-7 rounded-lg bg-white border border-slate-300 text-xs font-extrabold hover:bg-slate-100 cursor-pointer"
                                    >-</button>
                                    <span class="w-6 text-center text-xs font-extrabold">{{ modifierQty(mod.id) }}</span>
                                    <button
                                        type="button"
                                        @click="stepModifierQty(mod, 1)"
                                        class="w-7 h-7 rounded-lg bg-emerald-600 text-white text-xs font-extrabold hover:bg-emerald-700 cursor-pointer"
                                    >+</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Custom Kitchen Add-on Allocation -->
                    <div class="p-3.5 rounded-xl bg-amber-50/60 border border-amber-200 space-y-2.5">
                        <div class="text-xs font-extrabold uppercase tracking-wide text-amber-900">
                            Allocate Custom Kitchen Add-on (e.g. Extra Cheese)
                        </div>
                        <div class="grid grid-cols-12 gap-2 items-end">
                            <div class="col-span-5">
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">Add-on Name</label>
                                <input
                                    v-model="customAddon.name"
                                    type="text"
                                    autofocus
                                    placeholder="e.g. Extra Cheese"
                                    class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-xs"
                                    @keydown.enter.prevent="addCustomAddon"
                                />
                            </div>
                            <div class="col-span-3">
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">Price</label>
                                <input
                                    v-model.number="customAddon.extra_price"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    class="w-full px-2 py-1.5 rounded-lg border border-slate-200 bg-white text-xs"
                                    @keydown.enter.prevent="addCustomAddon"
                                />
                            </div>
                            <div class="col-span-2">
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">Qty</label>
                                <input
                                    v-model.number="customAddon.quantity"
                                    type="number"
                                    min="1"
                                    max="50"
                                    class="w-full px-2 py-1.5 rounded-lg border border-slate-200 bg-white text-xs"
                                    @keydown.enter.prevent="addCustomAddon"
                                />
                            </div>
                            <div class="col-span-2">
                                <button
                                    type="button"
                                    @click="addCustomAddon"
                                    class="w-full py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs cursor-pointer"
                                >+ Add</button>
                            </div>
                        </div>

                        <div v-if="customAddonsList.length" class="space-y-1.5 pt-1">
                            <div
                                v-for="(ca, ci) in customAddonsList"
                                :key="ci"
                                class="flex items-center justify-between gap-2 bg-white px-2.5 py-1.5 rounded-lg border border-amber-200 text-xs"
                            >
                                <span class="font-bold text-slate-900 truncate flex-1">{{ ca.name }}</span>
                                <input
                                    v-model.number="ca.extra_price"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    class="w-20 px-1.5 py-0.5 rounded border border-slate-200 text-right text-xs font-semibold"
                                />
                                <div class="flex items-center gap-1">
                                    <button type="button" @click="stepCustomAddonQty(ci, -1)" class="w-6 h-6 rounded border border-slate-300 font-bold">-</button>
                                    <span class="w-5 text-center font-bold">{{ ca.quantity }}</span>
                                    <button type="button" @click="stepCustomAddonQty(ci, 1)" class="w-6 h-6 rounded border border-slate-300 font-bold">+</button>
                                </div>
                                <span class="font-bold text-emerald-700 whitespace-nowrap">{{ formatUgx(Number(ca.extra_price || 0) * Number(ca.quantity || 1)) }}</span>
                                <button type="button" @click="customAddonsList.splice(ci, 1)" class="text-rose-600 font-bold px-1">✕</button>
                            </div>
                        </div>
                    </div>

                    <!-- Dish Quantity, Seat & Kitchen Note -->
                    <div class="grid grid-cols-3 gap-2.5">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Dish Qty</label>
                            <div class="flex items-center gap-1.5">
                                <button type="button" @click="modalItemQty = Math.max(1, modalItemQty - 1)" class="w-8 h-9 rounded-lg border border-slate-200 font-extrabold">-</button>
                                <input v-model.number="modalItemQty" type="number" min="1" max="100" class="w-full px-2 py-1.5 rounded-lg border border-slate-200 text-sm text-center font-bold" />
                                <button type="button" @click="modalItemQty++" class="w-8 h-9 rounded-lg border border-slate-200 font-extrabold">+</button>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Seat #</label>
                            <input v-model.number="itemSeatNumber" type="number" min="1" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Kitchen Note</label>
                            <input v-model="itemNotes" type="text" placeholder="e.g. No onions" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
                        </div>
                    </div>
                </div>

                <div class="p-4 border-t border-slate-200 bg-slate-50 flex items-center justify-between gap-3">
                    <div class="text-xs text-slate-600">
                        <div>Add-ons per dish: <strong>+{{ formatUgx(modalAddonsTotal) }}</strong></div>
                        <div class="text-sm font-extrabold text-slate-900">
                            Line Total: {{ formatUgx((Number(modifierItem.price_ugx) + modalAddonsTotal) * Math.max(1, Number(modalItemQty || 1))) }}
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="confirmModifierItem"
                        class="px-5 py-3 rounded-xl bg-emerald-600 text-white font-bold text-sm hover:bg-emerald-700 cursor-pointer whitespace-nowrap"
                    >
                        {{ editingPendingIndex !== null ? 'Save Item Changes' : 'Add to Ticket' }}
                    </button>
                </div>
            </div>
        </dialog>

        <!-- CHARGE & ITEMIZED RECEIPT MODAL -->
        <div v-if="showSettleModal && receiptPreviewOrder" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto">
            <div class="bg-white rounded-2xl max-w-3xl w-full shadow-2xl overflow-hidden border border-slate-200 my-auto">
                <div class="px-5 py-4 border-b border-slate-200 flex justify-between items-center bg-slate-900 text-white">
                    <div>
                        <h3 class="font-extrabold text-base">
                            {{ settledReceiptOrder ? `Paid Receipt — Order #${settledReceiptOrder.id}` : `Charge & Receipt — Table ${activeTable?.table_number || ''} (Order #${receiptPreviewOrder.id})` }}
                        </h3>
                        <p class="text-xs text-slate-300">
                            {{ settledReceiptOrder ? 'Payment recorded. Print or close this receipt.' : 'Review itemized order receipt and record customer payment.' }}
                        </p>
                    </div>
                    <button type="button" @click="closeChargeModal" class="px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-white text-xs font-bold">✕ Close</button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:divide-x divide-slate-200 max-h-[82vh] overflow-y-auto">
                    <!-- LEFT: LIVE ITEMIZED RECEIPT PREVIEW -->
                    <div class="p-5 bg-slate-50">
                        <div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm font-mono text-xs text-slate-900 space-y-3">
                            <div
                                class="text-center py-1.5 px-2 rounded font-extrabold text-[11px] border"
                                :class="settledReceiptOrder ? 'bg-emerald-50 text-emerald-700 border-emerald-400' : 'bg-amber-50 text-amber-800 border-amber-400'"
                            >
                                {{ settledReceiptOrder ? 'PAID' : 'PAYMENT PENDING' }}
                            </div>

                            <div class="text-center border-b border-dashed border-slate-300 pb-2">
                                <div class="font-extrabold text-sm uppercase">{{ page.props.auth?.tenant?.name || 'Luxeshop' }}</div>
                                <div class="text-[11px] text-slate-500">{{ receiptPreviewOrder.receipt_number || ('Order #' + receiptPreviewOrder.id) }} • Table {{ receiptPreviewOrder.table?.table_number || activeTable?.table_number }}</div>
                                <div class="text-[11px] font-bold text-slate-800 uppercase">
                                    Type: {{ (settledReceiptOrder?.order_type || orderType) === 'takeaway' ? 'Takeaway' : 'Dine In' }}
                                </div>
                                <div class="text-[11px] text-slate-600 font-semibold">
                                    Served By: {{ receiptPreviewOrder.served_by_name || receiptPreviewOrder.server?.name || selectedServerName || user?.name || 'Staff' }}
                                </div>
                                <div v-if="(settledReceiptOrder?.customer_name || mmCustomerName).trim()" class="text-[11px] text-slate-700 font-semibold">
                                    Customer: {{ (settledReceiptOrder?.customer_name || mmCustomerName).trim() }}
                                </div>
                            </div>

                            <table class="w-full text-[11px] border-collapse">
                                <thead>
                                    <tr class="border-y border-slate-900 text-slate-700">
                                        <th class="text-left py-1">Item</th>
                                        <th class="text-center py-1">Qty</th>
                                        <th class="text-right py-1">Total</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="item in (receiptPreviewOrder.items || [])" :key="item.id">
                                        <td class="py-1.5 pr-1">
                                            <div class="font-bold">{{ item.item_name }}</div>
                                            <div v-for="m in (item.modifiers || [])" :key="m.name" class="text-[10px] text-slate-500">
                                                + {{ m.quantity || 1 }}x {{ m.name }}
                                            </div>
                                        </td>
                                        <td class="text-center py-1.5">{{ item.quantity }}</td>
                                        <td class="text-right py-1.5 font-semibold">{{ formatUgx((Number(item.unit_price) + Number(item.modifiers_total || 0)) * Number(item.quantity)) }}</td>
                                    </tr>
                                </tbody>
                            </table>

                            <div class="border-t border-dashed border-slate-300 pt-2 space-y-1 text-[11px]">
                                <div class="flex justify-between">
                                    <span>Subtotal</span>
                                    <span>{{ formatUgx(receiptPreviewOrder.subtotal_ugx) }}</span>
                                </div>
                                <div v-if="Number(receiptPreviewOrder.tax_ugx) > 0" class="flex justify-between">
                                    <span>Tax</span>
                                    <span>{{ formatUgx(receiptPreviewOrder.tax_ugx) }}</span>
                                </div>
                                <div class="flex justify-between font-extrabold text-sm border-t border-slate-900 pt-1.5 mt-1">
                                    <span>TOTAL DUE</span>
                                    <span>{{ formatUgx(chargeTotalDue) }}</span>
                                </div>
                                <div class="flex justify-between text-slate-600 pt-1">
                                    <span>Method</span>
                                    <strong class="uppercase">{{ (settledReceiptOrder?.payment_method || settleMethod).replace('_', ' ') }}{{ (settledReceiptOrder?.mobile_money_provider || (settleMethod === 'mobile_money' ? mobileMoneyProvider : '')) ? ` (${settledReceiptOrder?.mobile_money_provider || mobileMoneyProvider})` : '' }}</strong>
                                </div>
                                <div v-if="(settledReceiptOrder?.payment_reference || paymentReference).trim()" class="flex justify-between text-slate-700">
                                    <span>Transaction ID</span>
                                    <strong class="break-all">{{ (settledReceiptOrder?.payment_reference || paymentReference).trim() }}</strong>
                                </div>
                                <div v-if="(settledReceiptOrder?.payment_method || settleMethod) === 'cash'" class="flex justify-between text-slate-700">
                                    <span>Amount Offered</span>
                                    <strong>{{ formatUgx(settledReceiptOrder ? settledReceiptOrder.paid_amount_ugx : cashOfferedUgx) }}</strong>
                                </div>
                                <div
                                    v-if="(settledReceiptOrder?.payment_method || settleMethod) === 'cash' && (settledReceiptOrder ? Number(settledReceiptOrder.change_amount_ugx || 0) : cashChangeUgx) > 0"
                                    class="flex justify-between font-extrabold text-emerald-700"
                                >
                                    <span>Change</span>
                                    <span>{{ formatUgx(settledReceiptOrder ? settledReceiptOrder.change_amount_ugx : cashChangeUgx) }}</span>
                                </div>
                            </div>

                            <div class="border-t border-dashed border-slate-400 pt-2 mt-2 text-center text-[10.5px] text-slate-800 space-y-0.5">
                                <div class="font-extrabold">Airtel Merchant ID: 4432754</div>
                                <div>How to pay: <strong>*185*9#</strong></div>
                                <div class="pt-1 font-bold text-slate-700">POS System by Luxenetworks</div>
                            </div>
                        </div>
                    </div>

                    <!-- RIGHT: CHARGING & PAYMENT CONTROLS -->
                    <div class="p-5 flex flex-col justify-between gap-4">
                        <div v-if="!settledReceiptOrder" class="space-y-4">
                            <div class="bg-slate-900 text-white p-3.5 rounded-xl flex justify-between items-center">
                                <span class="text-xs font-bold uppercase tracking-wide text-slate-300">Amount Due</span>
                                <span class="text-xl font-extrabold">{{ formatUgx(chargeTotalDue) }}</span>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1.5">Order Type</label>
                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        @click="orderType = 'dine_in'; settleError = ''"
                                        class="py-2 rounded-xl border font-bold text-xs transition"
                                        :class="orderType === 'dine_in' ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                                    >
                                        Dine In
                                    </button>
                                    <button
                                        type="button"
                                        @click="orderType = 'takeaway'; settleError = ''"
                                        class="py-2 rounded-xl border font-bold text-xs transition"
                                        :class="orderType === 'takeaway' ? 'border-amber-500 bg-amber-500 text-white' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                                    >
                                        Takeaway
                                    </button>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1.5">Payment Method</label>
                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        v-for="method in ['cash', 'mobile_money', 'card']"
                                        :key="method"
                                        type="button"
                                        @click="settleMethod = method; settleError = ''"
                                        class="py-2.5 rounded-xl border font-bold text-xs capitalize transition"
                                        :class="settleMethod === method ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                                    >
                                        {{ method.replace('_', ' ') }}
                                    </button>
                                    <button
                                        v-if="checkedInRooms.length > 0"
                                        type="button"
                                        @click="settleMethod = 'room_folio'; settleError = ''"
                                        class="py-2.5 rounded-xl border font-bold text-xs transition"
                                        :class="settleMethod === 'room_folio' ? 'border-blue-600 bg-blue-600 text-white' : 'border-blue-200 bg-blue-50 text-blue-700'"
                                    >
                                        Charge to Room
                                    </button>
                                </div>
                            </div>

                            <!-- CASH: AMOUNT OFFERED + AUTO CHANGE -->
                            <div v-if="settleMethod === 'cash'" class="space-y-2.5">
                                <label class="block text-xs font-bold text-slate-700">Amount Offered (Cash Received)</label>
                                <input
                                    v-model.number="cashOfferedUgx"
                                    type="number"
                                    min="0"
                                    step="100"
                                    class="w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-300 focus:border-slate-900 focus:outline-none text-base font-extrabold"
                                />
                                <div class="flex flex-wrap gap-1.5">
                                    <button type="button" @click="cashOfferedUgx = Math.round(chargeTotalDue)" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-bold">
                                        Exact
                                    </button>
                                    <button
                                        v-for="bump in [5000, 10000, 20000, 50000]"
                                        :key="bump"
                                        type="button"
                                        @click="cashOfferedUgx = Math.round(chargeTotalDue + bump)"
                                        class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-bold"
                                    >
                                        +{{ bump / 1000 }}k
                                    </button>
                                </div>
                                <div
                                    v-if="cashShortfallUgx > 0"
                                    class="p-3 rounded-xl bg-rose-50 border border-rose-200 flex justify-between items-center text-rose-700"
                                >
                                    <span class="text-xs font-bold">Amount Short</span>
                                    <span class="text-base font-extrabold">{{ formatUgx(cashShortfallUgx) }}</span>
                                </div>
                                <div
                                    v-else
                                    class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 flex justify-between items-center text-emerald-800"
                                >
                                    <span class="text-xs font-bold">Change to Give Customer</span>
                                    <span class="text-lg font-extrabold">{{ formatUgx(cashChangeUgx) }}</span>
                                </div>
                            </div>

                            <!-- MOBILE MONEY: PROVIDER + CUSTOMER NAME + TRANSACTION ID -->
                            <div v-if="settleMethod === 'mobile_money'" class="space-y-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Mobile Money Network *</label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <button
                                            type="button"
                                            @click="mobileMoneyProvider = 'MTN'; settleError = ''"
                                            class="py-2.5 rounded-xl border-2 font-extrabold text-xs transition"
                                            :class="mobileMoneyProvider === 'MTN' ? 'border-yellow-500 bg-yellow-400 text-slate-900' : 'border-yellow-200 bg-yellow-50 text-yellow-800 hover:bg-yellow-100'"
                                        >
                                            MTN MoMo
                                        </button>
                                        <button
                                            type="button"
                                            @click="mobileMoneyProvider = 'Airtel'; settleError = ''"
                                            class="py-2.5 rounded-xl border-2 font-extrabold text-xs transition"
                                            :class="mobileMoneyProvider === 'Airtel' ? 'border-red-600 bg-red-600 text-white' : 'border-red-200 bg-red-50 text-red-700 hover:bg-red-100'"
                                        >
                                            Airtel Money
                                        </button>
                                    </div>
                                </div>
                                <div v-if="mobileMoneyProvider === 'Airtel'" class="p-2.5 rounded-lg bg-red-50 border border-red-200 text-[11px] text-red-900">
                                    <strong>Airtel Merchant ID: 4432754</strong> &bull; How to pay: <strong>*185*9#</strong>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Customer Name(s) *</label>
                                    <input
                                        v-model="mmCustomerName"
                                        type="text"
                                        placeholder="e.g. John Mukasa"
                                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-slate-900 focus:outline-none text-sm font-semibold bg-white"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 mb-1">Transaction Number *</label>
                                    <input
                                        v-model="paymentReference"
                                        type="text"
                                        placeholder="e.g. MP261224.1124.A12345"
                                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-slate-900 focus:outline-none text-sm font-semibold bg-white"
                                    />
                                </div>
                                <p class="text-[11px] text-slate-500">Provider, customer name, and transaction number are saved on the receipt.</p>
                            </div>

                            <!-- CARD REFERENCE -->
                            <div v-if="settleMethod === 'card'" class="space-y-1.5">
                                <label class="block text-xs font-bold text-slate-700">Card Reference / Approval Code (Optional)</label>
                                <input
                                    v-model="paymentReference"
                                    type="text"
                                    placeholder="e.g. AUTH-98214"
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-slate-900 focus:outline-none text-sm font-semibold"
                                />
                                <p class="text-[11px] text-slate-500">Saved on the receipt and sales record.</p>
                            </div>

                            <!-- ROOM FOLIO -->
                            <div v-if="settleMethod === 'room_folio'" class="space-y-2">
                                <label class="block text-xs font-bold text-slate-600">Select Checked-In Room</label>
                                <select v-model="selectedRoomId" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm">
                                    <option value="">-- Choose Room --</option>
                                    <option v-for="r in checkedInRooms" :key="r.room_id" :value="r.room_id">
                                        Room {{ r.room_number }} — {{ r.guest_name }}
                                    </option>
                                </select>
                            </div>

                            <div v-if="pendingCart.length > 0" class="p-2.5 rounded-lg bg-amber-50 border border-amber-200 text-[11px] font-semibold text-amber-800">
                                Note: You have {{ pendingCart.length }} unsent cart line(s). Only fired items in Order #{{ receiptPreviewOrder.id }} are included below.
                            </div>

                            <div v-if="settleError" class="p-2.5 rounded-lg bg-rose-50 border border-rose-200 text-xs font-bold text-rose-700">
                                {{ settleError }}
                            </div>
                        </div>

                        <!-- POST-SETTLEMENT PAID CONFIRMATION -->
                        <div v-else class="space-y-3">
                            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 space-y-1.5">
                                <div class="text-xs font-extrabold uppercase text-emerald-700">Payment Completed</div>
                                <div class="text-lg font-extrabold text-slate-900">{{ formatUgx(settledReceiptOrder.total_amount_ugx) }}</div>
                                <div class="text-xs text-slate-700">
                                    Method: <strong class="uppercase">{{ (settledReceiptOrder.payment_method || '').replace('_', ' ') }}</strong>
                                    <span v-if="settledReceiptOrder.payment_reference"> • ID: <strong>{{ settledReceiptOrder.payment_reference }}</strong></span>
                                </div>
                                <div v-if="settledReceiptOrder.payment_method === 'cash'" class="text-xs text-slate-700">
                                    Offered: <strong>{{ formatUgx(settledReceiptOrder.paid_amount_ugx) }}</strong>
                                    • Change: <strong class="text-emerald-700">{{ formatUgx(settledReceiptOrder.change_amount_ugx) }}</strong>
                                </div>
                            </div>
                        </div>

                        <!-- MODAL ACTIONS -->
                        <div class="space-y-2 pt-2 border-t border-slate-200">
                            <template v-if="!settledReceiptOrder">
                                <button
                                    type="button"
                                    @click="submitSettle"
                                    :disabled="isSubmitting || (settleMethod === 'room_folio' && !selectedRoomId) || (settleMethod === 'cash' && cashShortfallUgx > 0) || (settleMethod === 'mobile_money' && (!mobileMoneyProvider || !mmCustomerName.trim() || !paymentReference.trim()))"
                                    class="w-full py-3.5 rounded-xl bg-emerald-600 text-white font-extrabold text-sm hover:bg-emerald-700 disabled:opacity-50"
                                >
                                    {{ isSubmitting ? 'Processing...' : (settleMethod === 'room_folio' ? 'Post Charge to Room Folio' : 'Confirm Payment & Issue Receipt') }}
                                </button>
                                <button
                                    type="button"
                                    @click="printReceiptIframe(receiptPreviewOrder)"
                                    class="w-full py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-xs"
                                >
                                    🖨️ Print Bill Preview Only
                                </button>
                            </template>
                            <template v-else>
                                <button
                                    type="button"
                                    @click="printReceiptIframe(settledReceiptOrder)"
                                    class="w-full py-3.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-extrabold text-sm"
                                >
                                    🖨️ Print Paid Receipt
                                </button>
                                <button
                                    type="button"
                                    @click="closeChargeModal"
                                    class="w-full py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-xs"
                                >
                                    Done & Close Table
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- SPLIT BILL MODAL -->
        <div v-if="showSplitModal && activeOrder" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl max-w-sm w-full p-5 shadow-xl space-y-4">
                <div class="flex justify-between items-center">
                    <h3 class="font-extrabold text-lg">Split Bill</h3>
                    <button @click="showSplitModal = false" class="text-slate-400 font-bold">✕</button>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Split Equally Across Guests</label>
                    <input v-model.number="splitGuests" type="number" min="2" max="20" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
                </div>
                <div class="bg-slate-50 p-4 rounded-xl text-center">
                    <div class="text-xs text-slate-500">Per Guest ({{ splitGuests }} guests)</div>
                    <div class="text-2xl font-extrabold text-emerald-700 mt-1">
                        {{ formatUgx(Number(activeOrder.total_amount_ugx) / Math.max(1, splitGuests)) }}
                    </div>
                </div>
            </div>
        </div>

        <!-- CHANGE / SWAP ITEM MODAL -->
        <div v-if="showSwapItemModal" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
            <form @submit.prevent="confirmSwapItem" class="bg-white rounded-2xl max-w-md w-full p-5 shadow-xl space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="font-extrabold text-lg text-slate-900">Change Order Item</h3>
                    <button type="button" @click="showSwapItemModal = false" class="text-slate-400 hover:text-slate-700 font-bold text-lg">&times;</button>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Select Replacement Product / Menu Item *</label>
                    <input v-model="swapSearchQuery" type="text" placeholder="Filter items by name..." class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs mb-2" />
                    <select v-model="swapTargetMenuItemId" required class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm bg-white">
                        <option v-for="mi in filteredSwapMenuItems" :key="mi.id" :value="mi.id">
                            {{ mi.name }} — {{ formatUgx(mi.price_ugx) }}
                        </option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Quantity *</label>
                        <input v-model.number="swapQuantity" type="number" min="1" max="100" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Notes</label>
                        <input v-model="swapNotes" type="text" maxlength="255" placeholder="Optional..." class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
                    </div>
                </div>
                <p v-if="swapError" class="text-xs font-bold text-rose-600">{{ swapError }}</p>
                <div class="flex justify-end gap-2 pt-1">
                    <button type="button" @click="showSwapItemModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-sm font-semibold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="isSubmitting" class="px-5 py-2 rounded-xl bg-slate-900 text-white text-sm font-bold hover:bg-slate-800 disabled:opacity-50">
                        {{ isSubmitting ? 'Saving...' : 'Save Item Change' }}
                    </button>
                </div>
            </form>
        </div>

        <!-- ADD AREA MODAL -->
        <div v-if="showAreaModal" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
            <form @submit.prevent="createArea" class="bg-white rounded-2xl max-w-md w-full p-5 shadow-xl space-y-4">
                <h3 class="font-extrabold text-lg">New Dining Area</h3>
                <input v-model="newArea.name" type="text" required placeholder="e.g. Main Dining, Terrace, Bar" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm" />
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Floor Width (m)</label>
                        <input v-model.number="newArea.width_m" type="number" step="0.5" min="4" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Floor Length (m)</label>
                        <input v-model.number="newArea.length_m" type="number" step="0.5" min="4" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
                    </div>
                </div>

                <label class="flex items-center gap-2.5 p-3 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                    <input type="checkbox" v-model="newArea.is_main_area" class="w-4 h-4 rounded text-emerald-600" />
                    <div>
                        <div class="text-sm font-bold text-slate-900">Is this the Main Area?</div>
                        <div class="text-xs text-slate-500">Automatically places a Cashier / Service Counter on this floor.</div>
                    </div>
                </label>

                <div v-if="newArea.is_main_area" class="grid grid-cols-2 gap-2 p-3 rounded-xl bg-indigo-50/60 border border-indigo-200">
                    <div>
                        <label class="block text-xs font-bold text-indigo-900 mb-1">Counter Width (m)</label>
                        <input v-model.number="newArea.counter_width_m" type="number" step="0.2" min="0.5" required class="w-full px-3 py-2 rounded-xl border border-indigo-200 bg-white text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-indigo-900 mb-1">Counter Depth (m)</label>
                        <input v-model.number="newArea.counter_depth_m" type="number" step="0.2" min="0.5" required class="w-full px-3 py-2 rounded-xl border border-indigo-200 bg-white text-sm" />
                    </div>
                    <div class="col-span-2 text-xs font-semibold text-indigo-800">
                        Counter Footprint: <strong>{{ (newArea.counter_width_m * newArea.counter_depth_m).toFixed(1) }} m²</strong>
                        • Remaining for Dining: <strong>{{ Math.max(0, (newArea.width_m * newArea.length_m) - (newArea.counter_width_m * newArea.counter_depth_m)).toFixed(1) }} m²</strong>
                    </div>
                </div>

                <div class="text-xs font-semibold text-slate-500">
                    Total Floor Space: <strong>{{ (newArea.width_m * newArea.length_m).toFixed(1) }} m²</strong>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="showAreaModal = false" class="px-4 py-2 rounded-xl text-sm font-semibold text-slate-600">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 text-white text-sm font-bold">Save Area</button>
                </div>
            </form>
        </div>

        <!-- ADD TABLE MODAL -->
        <div v-if="showTableModal" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
            <form @submit.prevent="createTable" class="bg-white rounded-2xl max-w-sm w-full p-5 shadow-xl space-y-4">
                <h3 class="font-extrabold text-lg">Add Table</h3>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Area</label>
                    <select v-model="newTable.area_id" required class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm">
                        <option v-for="a in areas" :key="a.id" :value="a.id">{{ a.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Table Number / Name</label>
                    <input v-model="newTable.table_number" type="text" required placeholder="e.g. T-01" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Table Type / Style</label>
                    <select v-model="newTable.shape" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm font-semibold">
                        <option value="square">Square / Rectangular Table</option>
                        <option value="rounded">Rounded-Corner Table</option>
                        <option value="round">Round Table</option>
                        <option value="high_table">High Table (Always Decorated)</option>
                    </select>
                </div>
                <label class="flex items-center gap-2 text-xs font-semibold text-slate-700">
                    <input type="checkbox" :checked="newTable.shape === 'high_table' || newTable.has_floral" :disabled="newTable.shape === 'high_table'" @change="newTable.has_floral = $event.target.checked" />
                    <span>Decorate with Floral Centerpiece</span>
                </label>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Seating Capacity</label>
                    <input v-model.number="newTable.seating_capacity" type="number" min="1" required class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm" />
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="showTableModal = false" class="px-4 py-2 rounded-xl text-sm font-semibold text-slate-600">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 text-white text-sm font-bold">Save Table</button>
                </div>
            </form>
        </div>

        <!-- ANIMATED RECEIPT PRINTER MODAL -->
        <div v-if="receiptModalOrder" class="fixed inset-0 z-50 bg-black/75 backdrop-blur-sm flex items-center justify-center p-4 print:hidden">
            <div class="w-full max-w-md">
                <ReceiptPrinter :stage="printerStage" feed-motion="stepped">
                    <template #header>
                        <span class="text-xs font-extrabold tracking-wide text-slate-200 truncate">
                            {{ page.props.auth?.tenant?.name || 'Luxeshop' }} POS
                        </span>
                        <button
                            type="button"
                            @click="receiptModalOrder = null"
                            class="px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-white text-xs font-bold"
                        >
                            ✕ Close
                        </button>
                    </template>
                    <template #status>
                        <div class="flex items-center justify-between gap-4 w-full">
                            <span>
                                {{ printerStage === 'printing' ? 'Printing your receipt...' : 'Receipt ready' }}
                            </span>
                            <strong class="text-emerald-400">{{ formatUgx(receiptModalOrder.total_amount_ugx) }}</strong>
                        </div>
                    </template>

                    <!-- Paper Content -->
                    <div class="text-xs text-slate-900 space-y-2">
                        <div class="text-center border border-amber-500 bg-amber-50 text-amber-800 font-extrabold py-1 rounded text-[11px]">
                            {{ receiptModalOrder.status === 'paid' ? 'PAID' : 'PENDING' }}
                        </div>
                        <div class="text-center border-b border-dashed border-slate-300 pb-2">
                            <div class="font-extrabold text-sm uppercase">{{ page.props.auth?.tenant?.name || 'Luxeshop' }}</div>
                            <div v-if="page.props.auth?.tenant?.location" class="text-[11px] text-slate-600">{{ page.props.auth.tenant.location }}</div>
                            <div v-if="page.props.auth?.tenant?.phone" class="text-[11px] text-slate-600">Tel: {{ page.props.auth.tenant.phone }}</div>
                        </div>
                        <div class="text-[11px] space-y-0.5">
                            <div class="flex justify-between"><span>Receipt No:</span><strong>#{{ receiptModalOrder.id }}</strong></div>
                            <div class="flex justify-between"><span>Table:</span><strong>T-{{ activeTable?.table_number }}</strong></div>
                            <div class="flex justify-between"><span>Served By:</span><strong>{{ receiptModalOrder.served_by_name || receiptModalOrder.server?.name || user?.name || 'Staff' }}</strong></div>
                        </div>
                        <table class="w-full text-[11px] border-t border-b border-slate-900 my-2">
                            <thead>
                                <tr class="border-b border-slate-300">
                                    <th class="text-left py-1">Item</th>
                                    <th class="text-center py-1">Qty</th>
                                    <th class="text-right py-1">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="i in (receiptModalOrder.items || [])" :key="i.id" class="border-b border-slate-100">
                                    <td class="py-1 font-semibold">
                                        <div>{{ i.item_name }}</div>
                                        <div v-if="i.modifiers?.length" class="text-[10px] font-normal text-slate-600">
                                            <span v-for="(m, mi) in i.modifiers" :key="mi" class="block">
                                                + {{ Number(m.quantity || 1) }}x {{ m.name }}
                                                <template v-if="Number(m.total_price ?? (Number(m.extra_price || 0) * Number(m.quantity || 1))) > 0">
                                                    (+{{ formatUgx(m.total_price ?? (Number(m.extra_price || 0) * Number(m.quantity || 1))) }})
                                                </template>
                                            </span>
                                        </div>
                                    </td>
                                    <td class="text-center py-1">{{ i.quantity }}</td>
                                    <td class="text-right py-1">{{ formatUgx((Number(i.unit_price) + Number(i.modifiers_total || 0)) * Number(i.quantity)) }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="flex justify-between font-extrabold text-sm pt-1 border-t border-slate-900">
                            <span>TOTAL DUE:</span>
                            <span>{{ formatUgx(receiptModalOrder.total_amount_ugx) }}</span>
                        </div>
                        <div class="pt-3 flex gap-2">
                            <button
                                type="button"
                                @click="printReceiptIframe(receiptModalOrder)"
                                class="flex-1 py-2.5 rounded-lg bg-slate-900 text-white font-bold text-xs cursor-pointer"
                            >
                                🖨️ Print Receipt
                            </button>
                            <button
                                type="button"
                                @click="receiptModalOrder = null"
                                class="px-3 py-2.5 rounded-lg bg-slate-100 text-slate-700 font-bold text-xs"
                            >
                                Close
                            </button>
                        </div>
                    </div>
                </ReceiptPrinter>
            </div>
        </div>
    </HospitalityLayout>
</template>

<script setup>
import { ref, computed, nextTick } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import HospitalityLayout from '../../Layouts/HospitalityLayout.vue';
import FloorPlan3D from '../../Components/FloorPlan3D.vue';
import ReceiptPrinter from '../../Components/ReceiptPrinter.vue';
import { appUrl } from '../../utils/url';

const props = defineProps({
    areas: Array,
    categories: Array,
    menuItems: Array,
    modifierGroups: Array,
    checkedInRooms: Array,
    servers: Array,
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const currencyCode = computed(() => page.props.auth?.tenant?.currency_code || 'UGX');
const taxRate = computed(() => Number(page.props.auth?.tenant?.tax_rate || 0));
const isAdminOrManager = computed(() => ['admin', 'manager', 'superadmin'].includes(user.value?.role));

const selectedAreaId = ref(props.areas?.[0]?.id || null);
const currentArea = computed(() => props.areas.find(a => a.id === selectedAreaId.value) || props.areas?.[0] || null);
const viewMode = ref('3d');

const activeTable = ref(null);
const activeOrder = ref(null);
const pendingCart = ref([]);
const servedByInputRef = ref(null);
const selectedServerName = ref('');
const serverValidationError = ref('');
const selectedCategoryId = ref(null);
const searchQuery = ref('');
const isSubmitting = ref(false);
const printSlipText = ref('');
const receiptModalOrder = ref(null);
const printerStage = ref('complete');

// Add-on / Modifier Dialog State
const addonDialogRef = ref(null);
const modifierItem = ref(null);
const editingPendingIndex = ref(null);
const selectedModifiers = ref([]);
const customAddonsList = ref([]);
const customAddon = ref({ name: '', extra_price: 0, quantity: 1 });
const modalItemQty = ref(1);
const itemSeatNumber = ref(1);
const itemNotes = ref('');

const showSettleModal = ref(false);
const settleMethod = ref('cash');
const orderType = ref('dine_in');
const mobileMoneyProvider = ref('');
const mmCustomerName = ref('');
const selectedRoomId = ref('');
const cashOfferedUgx = ref(0);
const paymentReference = ref('');
const settledReceiptOrder = ref(null);
const settleError = ref('');

const receiptPreviewOrder = computed(() => settledReceiptOrder.value || activeOrder.value);
const chargeTotalDue = computed(() => Number(receiptPreviewOrder.value?.total_amount_ugx || 0));
const cashChangeUgx = computed(() => Math.max(0, Number(cashOfferedUgx.value || 0) - chargeTotalDue.value));
const cashShortfallUgx = computed(() => Math.max(0, chargeTotalDue.value - Number(cashOfferedUgx.value || 0)));

const openChargeModal = () => {
    if (!activeOrder.value) return;
    settleMethod.value = 'cash';
    orderType.value = activeOrder.value.order_type || 'dine_in';
    mobileMoneyProvider.value = activeOrder.value.mobile_money_provider || '';
    mmCustomerName.value = activeOrder.value.customer_name || '';
    cashOfferedUgx.value = Math.round(Number(activeOrder.value.total_amount_ugx || 0));
    paymentReference.value = '';
    settledReceiptOrder.value = null;
    settleError.value = '';
    showSettleModal.value = true;
};

const closeChargeModal = () => {
    const wasSettled = Boolean(settledReceiptOrder.value);
    showSettleModal.value = false;
    settledReceiptOrder.value = null;
    settleError.value = '';
    if (wasSettled) {
        activeTable.value = null;
        activeOrder.value = null;
        router.reload({ only: ['areas'] });
    }
};

const showSplitModal = ref(false);
const splitGuests = ref(2);

const showAreaModal = ref(false);
const newArea = ref({
    name: '',
    width_m: 15,
    length_m: 12.33,
    is_main_area: true,
    counter_width_m: 4.0,
    counter_depth_m: 1.2,
});
const showTableModal = ref(false);
const newTable = ref({ area_id: props.areas?.[0]?.id || '', table_number: '', seating_capacity: 4, shape: 'square', has_floral: false });

const formatUgx = (val) => `${currencyCode.value} ${Math.round(Number(val || 0)).toLocaleString()}`;

const categoryIcon = (name) => {
    const n = (name || '').toLowerCase();
    if (n.includes('food') || n.includes('meal') || n.includes('lunch') || n.includes('dinner')) return '🍛';
    if (n.includes('drink') || n.includes('beverage') || n.includes('soda') || n.includes('juice')) return '🥤';
    if (n.includes('alcohol') || n.includes('bar') || n.includes('wine') || n.includes('beer')) return '🍷';
    if (n.includes('snack') || n.includes('pastry') || n.includes('cake') || n.includes('pizza')) return '🍕';
    return '🍴';
};

const filteredMenuItems = computed(() => {
    return props.menuItems.filter(item => {
        const catOk = !selectedCategoryId.value || item.category_id === selectedCategoryId.value;
        const qOk = !searchQuery.value || item.name.toLowerCase().includes(searchQuery.value.toLowerCase());
        return catOk && qOk;
    });
});

const tableDisplayStatus = (table) => {
    if (table.current_order?.status === 'bill_printed') return 'Bill Printed';
    return table.status;
};

const tableCardClass = (table) => {
    if (table.current_order?.status === 'bill_printed') {
        return 'bg-sky-50 border-sky-400 text-sky-900';
    }
    switch (table.status) {
        case 'occupied': return 'bg-amber-50 border-amber-400 text-amber-900';
        case 'cleaning': return 'bg-yellow-50 border-yellow-400 text-yellow-900';
        case 'reserved': return 'bg-purple-50 border-purple-400 text-purple-900';
        default: return 'bg-emerald-50 border-emerald-400 text-emerald-900';
    }
};

const openTable = (table) => {
    activeTable.value = table;
    activeOrder.value = table.current_order || null;
    selectedServerName.value = table.current_order?.served_by_name || '';
    serverValidationError.value = '';
    pendingCart.value = [];
};

const attachedGroupIds = computed(() => (modifierItem.value?.modifier_groups || []).map(g => g.id));
const isGroupAttachedToModalItem = (groupId) => attachedGroupIds.value.includes(groupId);
const modalAvailableGroups = computed(() => {
    const attached = modifierItem.value?.modifier_groups || [];
    const others = (props.modifierGroups || []).filter(g => !attachedGroupIds.value.includes(g.id));
    return [...attached, ...others];
});

const modalAddonsTotal = computed(() => {
    const std = selectedModifiers.value.reduce((s, m) => s + Number(m.extra_price || 0) * Math.max(1, Number(m.quantity || 1)), 0);
    const cst = customAddonsList.value.reduce((s, m) => s + Number(m.extra_price || 0) * Math.max(1, Number(m.quantity || 1)), 0);
    return Math.round((std + cst) * 100) / 100;
});

const openAddonModal = async (item, existingLine = null, pendingIdx = null) => {
    modifierItem.value = item;
    editingPendingIndex.value = pendingIdx;

    if (existingLine) {
        const std = [];
        const cst = [];
        for (const m of existingLine.modifiers || []) {
            const normalized = {
                id: m.id ?? null,
                name: m.name,
                extra_price: Number(m.extra_price || 0),
                quantity: Math.max(1, Number(m.quantity || 1)),
            };
            if (normalized.id) std.push(normalized);
            else cst.push(normalized);
        }
        selectedModifiers.value = std;
        customAddonsList.value = cst;
        modalItemQty.value = Math.max(1, Number(existingLine.quantity || 1));
        itemSeatNumber.value = existingLine.seat_number || 1;
        itemNotes.value = existingLine.special_notes || '';
    } else {
        selectedModifiers.value = [];
        customAddonsList.value = [];
        modalItemQty.value = 1;
        itemSeatNumber.value = 1;
        itemNotes.value = '';
    }

    customAddon.value = { name: '', extra_price: 0, quantity: 1 };
    await nextTick();
    if (addonDialogRef.value && !addonDialogRef.value.open) {
        addonDialogRef.value.showModal();
    }
};

const onAddonDialogClose = () => {
    if (addonDialogRef.value) {
        addonDialogRef.value.returnValue = '';
    }
    modifierItem.value = null;
    editingPendingIndex.value = null;
};

const handleMenuItemClick = (item) => {
    if (item.modifier_groups && item.modifier_groups.length > 0) {
        openAddonModal(item);
    } else {
        addPendingItem(item, [], 1, '', 1);
    }
};

const editPendingItem = (idx) => {
    const line = pendingCart.value[idx];
    if (!line) return;
    const found = (props.menuItems || []).find(m => m.id === line.menu_item_id) || {
        id: line.menu_item_id,
        name: line.name,
        price_ugx: line.unit_price,
        modifier_groups: [],
    };
    openAddonModal(found, line, idx);
};

const modifierQty = (modId) => {
    const found = selectedModifiers.value.find(m => m.id === modId);
    return found ? Number(found.quantity || 1) : 0;
};

const stepModifierQty = (mod, delta) => {
    const idx = selectedModifiers.value.findIndex(m => m.id === mod.id);
    if (idx === -1) {
        if (delta > 0) {
            selectedModifiers.value.push({
                id: mod.id,
                name: mod.name,
                extra_price: Number(mod.extra_price || 0),
                quantity: delta,
            });
        }
        return;
    }
    const nextQty = Number(selectedModifiers.value[idx].quantity || 1) + delta;
    if (nextQty <= 0) {
        selectedModifiers.value.splice(idx, 1);
    } else {
        selectedModifiers.value[idx].quantity = nextQty;
    }
};

const addCustomAddon = () => {
    const name = customAddon.value.name?.trim();
    if (!name) return;
    customAddonsList.value.push({
        id: null,
        name,
        extra_price: Math.max(0, Number(customAddon.value.extra_price || 0)),
        quantity: Math.max(1, parseInt(customAddon.value.quantity || 1, 10)),
    });
    customAddon.value = { name: '', extra_price: 0, quantity: 1 };
};

const stepCustomAddonQty = (idx, delta) => {
    const item = customAddonsList.value[idx];
    if (!item) return;
    const nextQty = Number(item.quantity || 1) + delta;
    if (nextQty <= 0) customAddonsList.value.splice(idx, 1);
    else item.quantity = nextQty;
};

const normalizeModifiersPayload = (list) => {
    return (list || []).map(m => {
        const qty = Math.max(1, parseInt(m.quantity || 1, 10));
        const unitPrice = Math.max(0, Number(m.extra_price || 0));
        return {
            id: m.id ?? null,
            name: m.name,
            extra_price: unitPrice,
            quantity: qty,
            total_price: Math.round(unitPrice * qty * 100) / 100,
        };
    });
};

const confirmModifierItem = () => {
    if (customAddon.value.name?.trim()) {
        addCustomAddon();
    }
    const merged = normalizeModifiersPayload([
        ...selectedModifiers.value,
        ...customAddonsList.value,
    ]);
    const modTotal = merged.reduce((s, m) => s + Number(m.total_price || 0), 0);
    const qty = Math.max(1, parseInt(modalItemQty.value || 1, 10));

    if (editingPendingIndex.value !== null && pendingCart.value[editingPendingIndex.value]) {
        pendingCart.value[editingPendingIndex.value] = {
            ...pendingCart.value[editingPendingIndex.value],
            modifiers: merged,
            modifiers_total: modTotal,
            quantity: qty,
            seat_number: itemSeatNumber.value || 1,
            special_notes: itemNotes.value || '',
        };
    } else {
        addPendingItem(modifierItem.value, merged, itemSeatNumber.value, itemNotes.value, qty);
    }

    addonDialogRef.value?.close('confirm');
};

const addPendingItem = (item, modifiers, seatNumber, notes, qty = 1) => {
    const normalized = normalizeModifiersPayload(modifiers);
    const modTotal = normalized.reduce((s, m) => s + Number(m.total_price || 0), 0);
    pendingCart.value.push({
        menu_item_id: item.id,
        name: item.name,
        unit_price: Number(item.price_ugx),
        modifiers_total: modTotal,
        modifiers: normalized,
        quantity: Math.max(1, parseInt(qty || 1, 10)),
        seat_number: seatNumber || 1,
        special_notes: notes || '',
    });
};

const decrementPending = (idx) => {
    if (pendingCart.value[idx].quantity > 1) pendingCart.value[idx].quantity--;
    else pendingCart.value.splice(idx, 1);
};

const removePendingItem = (idx) => {
    pendingCart.value.splice(idx, 1);
};

const canModifyActiveOrder = computed(() => {
    if (!activeOrder.value) return false;
    return !['paid', 'posted_to_room', 'cancelled'].includes(activeOrder.value.status)
        && !['paid', 'posted_to_room'].includes(activeOrder.value.payment_status);
});

const showSwapItemModal = ref(false);
const swapMode = ref('pending');
const swapTargetRef = ref(null);
const swapTargetMenuItemId = ref('');
const swapQuantity = ref(1);
const swapNotes = ref('');
const swapSearchQuery = ref('');
const swapError = ref('');

const filteredSwapMenuItems = computed(() => {
    const q = (swapSearchQuery.value || '').trim().toLowerCase();
    const list = props.menuItems || [];
    if (!q) return list;
    return list.filter(m => (m.name || '').toLowerCase().includes(q));
});

const openSwapItemModal = (mode, target) => {
    swapMode.value = mode;
    swapTargetRef.value = target;
    swapSearchQuery.value = '';
    swapError.value = '';

    if (mode === 'pending') {
        const line = pendingCart.value[target];
        if (!line) return;
        swapTargetMenuItemId.value = line.menu_item_id;
        swapQuantity.value = line.quantity;
        swapNotes.value = line.special_notes || '';
    } else {
        swapTargetMenuItemId.value = target.menu_item_id || '';
        swapQuantity.value = Number(target.quantity || 1);
        swapNotes.value = target.special_notes || '';
    }
    showSwapItemModal.value = true;
};

const confirmSwapItem = async () => {
    const picked = (props.menuItems || []).find(m => Number(m.id) === Number(swapTargetMenuItemId.value));
    if (!picked) {
        swapError.value = 'Please choose a valid product.';
        return;
    }

    const qty = Math.max(1, parseInt(swapQuantity.value || 1, 10));
    if (swapMode.value === 'pending') {
        const idx = swapTargetRef.value;
        const line = pendingCart.value[idx];
        if (line) {
            const changedProduct = Number(line.menu_item_id) !== Number(picked.id);
            pendingCart.value[idx] = {
                ...line,
                menu_item_id: picked.id,
                name: picked.name,
                unit_price: Number(picked.price_ugx),
                modifiers: changedProduct ? [] : line.modifiers,
                modifiers_total: changedProduct ? 0 : line.modifiers_total,
                quantity: qty,
                special_notes: swapNotes.value || '',
            };
        }
        showSwapItemModal.value = false;
        return;
    }

    const firedLine = swapTargetRef.value;
    if (!activeOrder.value || !firedLine) return;

    isSubmitting.value = true;
    swapError.value = '';
    try {
        const { data } = await axios.patch(`/restaurant/orders/${activeOrder.value.id}/items/${firedLine.id}`, {
            menu_item_id: picked.id,
            quantity: qty,
            special_notes: swapNotes.value || null,
        });
        activeOrder.value = data.order;
        showSwapItemModal.value = false;
        router.reload({ only: ['areas'] });
    } catch (err) {
        swapError.value = err.response?.data?.message || 'Unable to change item.';
    } finally {
        isSubmitting.value = false;
    }
};

const adjustFiredItemQty = async (line, delta) => {
    if (!activeOrder.value || isSubmitting.value) return;
    const nextQty = Number(line.quantity || 1) + delta;
    if (nextQty <= 0) {
        await removeFiredItem(line);
        return;
    }

    isSubmitting.value = true;
    try {
        const { data } = await axios.patch(`/restaurant/orders/${activeOrder.value.id}/items/${line.id}`, {
            menu_item_id: line.menu_item_id,
            quantity: nextQty,
            special_notes: line.special_notes || null,
        });
        activeOrder.value = data.order;
        router.reload({ only: ['areas'] });
    } finally {
        isSubmitting.value = false;
    }
};

const removeFiredItem = async (line) => {
    if (!activeOrder.value || isSubmitting.value) return;
    isSubmitting.value = true;
    try {
        const { data } = await axios.delete(`/restaurant/orders/${activeOrder.value.id}/items/${line.id}`);
        activeOrder.value = data.order || null;
        if (data.order_closed && activeTable.value) {
            activeTable.value.status = 'available';
            activeTable.value.current_order_id = null;
        }
        router.reload({ only: ['areas'] });
    } finally {
        isSubmitting.value = false;
    }
};

const lineTotal = (line) => (line.unit_price + line.modifiers_total) * line.quantity;

const pendingSubtotal = computed(() => pendingCart.value.reduce((s, l) => s + lineTotal(l), 0));
const combinedSubtotal = computed(() => Number(activeOrder.value?.subtotal_ugx || 0) + pendingSubtotal.value);
const combinedTax = computed(() => Math.round(combinedSubtotal.value * (taxRate.value / 100)));
const combinedTotal = computed(() => combinedSubtotal.value + combinedTax.value);

const fireOrder = async (directOnly = false) => {
    const serverName = (selectedServerName.value || '').trim();
    if (!serverName) {
        serverValidationError.value = 'Please select or enter the waitress handling this order.';
        servedByInputRef.value?.focus();
        return;
    }

    serverValidationError.value = '';
    isSubmitting.value = true;
    try {
        const { data } = await axios.post('/restaurant/orders/fire', {
            table_id: activeTable.value.id,
            order_id: activeOrder.value?.id || null,
            served_by_name: serverName,
            direct_only: directOnly,
            items: pendingCart.value,
        });
        activeOrder.value = data.order;
        selectedServerName.value = data.order?.served_by_name || serverName;
        pendingCart.value = [];

        if (!directOnly && data.print_results?.length && !data.print_results[0].sent && data.print_results[0].slip) {
            const combinedSlip = data.print_results.map(r => r.slip).join('\n\n');
            printSlipText.value = combinedSlip;
            const escapedSlip = combinedSlip
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
            printIsolatedThermalHtml(
                'Kitchen Ticket',
                `<pre style="margin:0;white-space:pre-wrap;word-break:break-word;font-family:'Consolas','Courier New',monospace;font-size:9pt;font-weight:700;line-height:1.25;color:#000;">${escapedSlip}</pre>`,
                () => {
                    printSlipText.value = '';
                },
            );
        }
        router.reload({ only: ['areas'] });
    } finally {
        isSubmitting.value = false;
    }
};

const printCustomerBill = async () => {
    if (!activeOrder.value) return;
    const { data } = await axios.post(`/restaurant/orders/${activeOrder.value.id}/print-bill`);
    activeOrder.value = data.order;
    receiptModalOrder.value = data.order;
    printerStage.value = 'printing';
    setTimeout(() => {
        printerStage.value = 'complete';
    }, 1750);
    router.reload({ only: ['areas'] });
};

const escapeReceiptHtml = (value) => String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

const printIsolatedThermalHtml = (title, bodyHtml, onAfterPrint = null) => {
    const html = `<!DOCTYPE html><html><head><title>${escapeReceiptHtml(title)}</title><style>
        * { box-sizing: border-box; color: #000000 !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        html, body { width: 58mm; margin: 0; padding: 0; background: #fff; color: #000000; font-family: 'Arial', 'Helvetica', 'Segoe UI', sans-serif; font-size: 9pt; font-weight: 700; line-height: 1.25; }
        .wrap { width: 54mm; margin: 0 auto; padding: 2mm; break-inside: avoid; page-break-inside: avoid; }
        div, span, p, td, tr { color: #000000 !important; font-weight: 700 !important; border-color: #000000 !important; }
        h2, strong, b, th { color: #000000 !important; font-weight: 900 !important; }
        pre { font-family: 'Consolas', 'Courier New', monospace !important; font-size: 9pt !important; font-weight: 700 !important; color: #000000 !important; }
        h2 { font-size: 11.5pt; font-weight: 900; text-transform: uppercase; margin: 0; text-align: center; }
        p { font-size: 8.5pt; margin: 1px 0; text-align: center; }
        table { width: 100%; border-collapse: collapse; font-size: 8.5pt; margin: 6px 0; }
        th, td { padding: 2px 0; word-break: break-word; }
    </style></head><body><div class="wrap">${bodyHtml}</div></body></html>`;

    const oldFrame = document.getElementById('pos-print-frame');
    if (oldFrame) oldFrame.remove();

    const iframe = document.createElement('iframe');
    iframe.id = 'pos-print-frame';
    iframe.style.cssText = 'position:fixed;left:-10000px;top:0;width:58mm;height:auto;border:0;opacity:0;pointer-events:none;';
    document.body.appendChild(iframe);

    const doc = iframe.contentWindow.document;
    doc.open();
    doc.write(html);
    doc.close();

    iframe.contentWindow.addEventListener('afterprint', () => {
        if (onAfterPrint) onAfterPrint();
        setTimeout(() => iframe.remove(), 300);
    }, { once: true });

    setTimeout(() => {
        const wrapEl = doc.querySelector('.wrap') || doc.body;
        const contentPx = Math.ceil(Math.max(wrapEl.scrollHeight, doc.body.scrollHeight, doc.documentElement.scrollHeight));
        const pageHeightMm = Math.max(65, Math.ceil((contentPx * 25.4) / 96) + 6);
        const pageStyle = doc.createElement('style');
        pageStyle.textContent = `
            @page { size: 58mm ${pageHeightMm}mm; margin: 0 !important; }
            html, body {
                width: 58mm !important;
                height: ${pageHeightMm}mm !important;
                max-height: ${pageHeightMm}mm !important;
                overflow: hidden !important;
                margin: 0 !important;
                padding: 0 !important;
            }
        `;
        doc.head.appendChild(pageStyle);
        iframe.contentWindow.focus();
        iframe.contentWindow.print();
    }, 60);
};

const printReceiptIframe = (order) => {
    const t = page.props.auth?.tenant || {};
    const u = page.props.auth?.user || {};
    const dateStr = escapeReceiptHtml(new Date().toLocaleString());
    const tableNum = escapeReceiptHtml(order.table?.table_number || activeTable.value?.table_number || '');
    const paidDisplay = Number(order.paid_amount_ugx || 0) > 0 ? order.paid_amount_ugx : order.total_amount_ugx;
    const changeDisplay = Number(order.change_amount_ugx || 0);

    const itemsRows = (order.items || []).map(i => {
        const unit = Number(i.unit_price) + Number(i.modifiers_total || 0);
        const lineTotal = unit * Number(i.quantity);
        const addonsHtml = (i.modifiers || []).map(m => {
            const mQty = Number(m.quantity || 1);
            const mTot = Number(m.total_price ?? (Number(m.extra_price || 0) * mQty));
            return `<div style="font-size:7.5pt;color:#000;font-weight:700;">+ ${escapeReceiptHtml(mQty)}x ${escapeReceiptHtml(m.name)}${mTot > 0 ? ` (+${escapeReceiptHtml(formatUgx(mTot))})` : ''}</div>`;
        }).join('');
        return `<tr style="border-bottom:1px solid #000;">
            <td style="padding:3px 0;"><strong>${escapeReceiptHtml(i.item_name)}</strong>${addonsHtml}</td>
            <td style="text-align:center;padding:3px 0;">${escapeReceiptHtml(i.quantity)}</td>
            <td style="text-align:right;padding:3px 0;">${escapeReceiptHtml(formatUgx(unit))}</td>
            <td style="text-align:right;padding:3px 0;">${escapeReceiptHtml(formatUgx(lineTotal))}</td>
        </tr>`;
    }).join('');

    const receiptBodyHtml = `
        <div style="text-align:center;border:2px solid #000;color:#000;background:#fff;padding:4px;border-radius:4px;font-weight:900;font-size:9pt;margin-bottom:6px;">
            ${order.status === 'paid' ? 'PAID' : 'PENDING'}
        </div>
        <div style="border-bottom:1.5px dashed #000;padding-bottom:6px;margin-bottom:6px;">
            <h2>${escapeReceiptHtml(t.name || 'Luxeshop')}</h2>
            ${t.business_name ? `<p>${escapeReceiptHtml(t.business_name)}</p>` : ''}
            <p>${escapeReceiptHtml(t.location || 'Main Store Location')}</p>
            <p>Tel: ${escapeReceiptHtml(t.phone || '')}</p>
        </div>
        <div style="font-size:8.5pt;margin-bottom:6px;">
            <div style="display:flex;justify-content:space-between;"><span>Receipt No:</span><strong>${escapeReceiptHtml(order.receipt_number || ('#' + order.id))}</strong></div>
            <div style="display:flex;justify-content:space-between;"><span>Table:</span><strong>T-${tableNum}</strong></div>
            <div style="display:flex;justify-content:space-between;"><span>Order Type:</span><strong style="text-transform:uppercase;">${escapeReceiptHtml((order.order_type || orderType.value) === 'takeaway' ? 'TAKEAWAY' : 'DINE IN')}</strong></div>
            <div style="display:flex;justify-content:space-between;"><span>Date & Time:</span><span>${dateStr}</span></div>
            <div style="display:flex;justify-content:space-between;"><span>Served By:</span><strong>${escapeReceiptHtml(order.served_by_name || order.server?.name || u.name || 'Staff')}</strong></div>
            ${order.customer_name ? `<div style="display:flex;justify-content:space-between;"><span>Customer:</span><strong>${escapeReceiptHtml(order.customer_name)}</strong></div>` : ''}
            ${order.payment_method ? `<div style="display:flex;justify-content:space-between;"><span>Method:</span><strong style="text-transform:uppercase;">${escapeReceiptHtml(String(order.payment_method).replace('_', ' '))}${order.mobile_money_provider ? ' (' + escapeReceiptHtml(order.mobile_money_provider) + ')' : ''}</strong></div>` : ''}
            ${order.payment_reference ? `<div style="display:flex;justify-content:space-between;"><span>Transaction ID:</span><strong>${escapeReceiptHtml(order.payment_reference)}</strong></div>` : ''}
        </div>
        <table>
            <thead>
                <tr style="border-top:1.5px solid #000;border-bottom:1.5px solid #000;">
                    <th style="text-align:left;">Item</th>
                    <th style="text-align:center;">Qty</th>
                    <th style="text-align:right;">Price</th>
                    <th style="text-align:right;">Total</th>
                </tr>
            </thead>
            <tbody>${itemsRows}</tbody>
        </table>
        <div style="border-top:1.5px dashed #000;padding-top:5px;font-size:8.5pt;">
            <div style="display:flex;justify-content:space-between;"><span>Subtotal:</span><span>${escapeReceiptHtml(formatUgx(order.subtotal_ugx))}</span></div>
            ${Number(order.tax_ugx) > 0 ? `<div style="display:flex;justify-content:space-between;"><span>Tax:</span><span>${escapeReceiptHtml(formatUgx(order.tax_ugx))}</span></div>` : ''}
            <div style="display:flex;justify-content:space-between;font-weight:900;font-size:10.5pt;border-top:1.5px solid #000;padding-top:3px;margin-top:3px;">
                <span>TOTAL DUE:</span><span>${escapeReceiptHtml(formatUgx(order.total_amount_ugx))}</span>
            </div>
            <div style="display:flex;justify-content:space-between;font-weight:800;padding-top:2px;">
                <span>${order.status === 'paid' ? 'Paid' : 'Pending'}:</span><span>${escapeReceiptHtml(formatUgx(paidDisplay))}</span>
            </div>
            ${changeDisplay > 0 ? `<div style="display:flex;justify-content:space-between;font-weight:800;padding-top:2px;"><span>Change:</span><span>${escapeReceiptHtml(formatUgx(changeDisplay))}</span></div>` : ''}
        </div>
        <div style="text-align:center;margin-top:8px;border-top:1.5px dashed #000;padding-top:5px;font-size:8pt;color:#000;">
            <p style="font-weight:900;margin:0;">Airtel Merchant ID: 4432754</p>
            <p style="font-weight:700;margin:2px 0 0 0;">How to pay: *185*9#</p>
        </div>
        <div style="text-align:center;margin-top:6px;border-top:1.5px solid #000;padding-top:5px;font-size:8pt;color:#000;">
            <p style="font-weight:900;margin:0;">Thank you for your business!</p>
            <p style="margin:2px 0 0 0;">Please keep this receipt for records.</p>
            <p style="font-weight:800;margin:4px 0 0 0;">POS System by Luxenetworks</p>
        </div>`;

    printIsolatedThermalHtml(`Receipt #${order.id}`, receiptBodyHtml, () => {
        receiptModalOrder.value = null;
    });
};

const submitSettle = async () => {
    settleError.value = '';
    if (settleMethod.value === 'cash' && cashShortfallUgx.value > 0) {
        settleError.value = 'Amount offered must be at least the total due.';
        return;
    }
    if (settleMethod.value === 'mobile_money') {
        if (!mobileMoneyProvider.value) {
            settleError.value = 'Please click MTN or Airtel.';
            return;
        }
        if (!mmCustomerName.value.trim()) {
            settleError.value = 'Please enter the Customer Name(s).';
            return;
        }
        if (!paymentReference.value.trim()) {
            settleError.value = 'Please enter the Mobile Money Transaction Number.';
            return;
        }
    }

    isSubmitting.value = true;
    try {
        if (settleMethod.value === 'room_folio') {
            const { data } = await axios.post('/hotel/charge-to-room', {
                order_id: activeOrder.value.id,
                room_id: selectedRoomId.value,
            });
            alert(data.message);
            showSettleModal.value = false;
            settledReceiptOrder.value = null;
            activeTable.value = null;
            activeOrder.value = null;
            router.reload({ only: ['areas'] });
        } else {
            const offered = settleMethod.value === 'cash'
                ? Number(cashOfferedUgx.value || 0)
                : Number(chargeTotalDue.value || 0);
            const { data } = await axios.post(`/restaurant/orders/${activeOrder.value.id}/settle`, {
                payment_method: settleMethod.value,
                order_type: orderType.value,
                mobile_money_provider: settleMethod.value === 'mobile_money' ? mobileMoneyProvider.value : null,
                customer_name: settleMethod.value === 'mobile_money' ? mmCustomerName.value.trim() : (mmCustomerName.value.trim() || null),
                paid_amount_ugx: offered,
                payment_reference: paymentReference.value.trim() || null,
                release_table: true,
            });
            settledReceiptOrder.value = data.order;
            activeOrder.value = data.order;
            router.reload({ only: ['areas'] });
        }
    } catch (err) {
        settleError.value = err.response?.data?.message || 'Failed to complete payment.';
    } finally {
        isSubmitting.value = false;
    }
};

const markTableAvailable = async (table) => {
    await axios.patch(`/restaurant/tables/${table.id}/status`, { status: 'available' });
    activeTable.value = null;
    router.reload({ only: ['areas'] });
};

const createArea = () => {
    router.post(appUrl('/restaurant/areas'), newArea.value, {
        onSuccess: () => { showAreaModal.value = false; newArea.value.name = ''; },
    });
};

const createTable = () => {
    router.post(appUrl('/restaurant/tables'), newTable.value, {
        onSuccess: () => { showTableModal.value = false; newTable.value.table_number = ''; },
    });
};
</script>

<style scoped>
dialog.addon-modal-dialog {
    margin: auto;
}

dialog.addon-modal-dialog:modal {
    overscroll-behavior: contain;
}

dialog.addon-modal-dialog::backdrop {
    overflow: hidden;
    overscroll-behavior: contain;
    background-color: rgba(15, 23, 42, 0.62);
    backdrop-filter: blur(4px);
}
</style>

