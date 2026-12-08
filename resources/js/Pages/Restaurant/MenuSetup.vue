<template>
    <HospitalityLayout>
        <div class="p-4 lg:p-6 max-w-7xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-extrabold text-slate-900">Menu, Modifiers, Recipe BOM & Printers</h1>
                <p class="text-sm text-slate-500">Configure dishes, kitchen stations, ingredient recipes, and ESC/POS printers.</p>
            </div>

            <!-- Tabs -->
            <div class="flex gap-2 border-b border-slate-200 pb-2 overflow-x-auto">
                <button
                    v-for="t in tabs"
                    :key="t.key"
                    @click="activeTab = t.key"
                    class="px-4 py-2 rounded-xl text-sm font-bold whitespace-nowrap"
                    :class="activeTab === t.key ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 border border-slate-200'"
                >
                    {{ t.label }}
                </button>
            </div>

            <!-- TAB 1: MENU ITEMS -->
            <div v-if="activeTab === 'menu'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <form @submit.prevent="submitMenuItem" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3 h-fit">
                    <h2 class="font-extrabold text-base">Add Menu Item</h2>
                    <input v-model="itemForm.name" type="text" required placeholder="Dish / Drink Name" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
                    <select v-model="itemForm.category_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
                        <option value="">-- Category --</option>
                        <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                    <input v-model.number="itemForm.price_ugx" type="number" min="0" step="0.01" required :placeholder="`Price (${currencyCode})`" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
                    <select v-model="itemForm.station" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
                        <option value="kitchen">Kitchen Station (Food — Prints KOT)</option>
                        <option value="bar">Bar / Drinks (Direct Receipt — No Kitchen Ticket)</option>
                        <option value="pastry" :disabled="!canMultiStation">Pastry Station {{ !canMultiStation ? '(Pro)' : '' }}</option>
                    </select>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Product Photo (Optional)</label>
                        <input
                            type="file"
                            accept="image/*"
                            @change="itemForm.image = $event.target.files?.[0] || null"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs bg-white"
                        />
                    </div>
                    <div v-if="modifierGroups.length" class="space-y-1">
                        <div class="text-xs font-bold text-slate-600">Modifier Groups</div>
                        <label v-for="g in modifierGroups" :key="g.id" class="flex items-center gap-2 text-xs">
                            <input type="checkbox" :value="g.id" v-model="itemForm.modifier_group_ids" />
                            <span>{{ g.name }}</span>
                        </label>
                    </div>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-600 text-white font-bold text-sm hover:bg-emerald-700">Save Dish</button>
                </form>

                <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <table class="w-full text-sm text-left">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Photo</th>
                                <th class="px-4 py-3">Item</th>
                                <th class="px-4 py-3">Station</th>
                                <th class="px-4 py-3">Price</th>
                                <th class="px-4 py-3">Modifiers</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="m in menuItems" :key="m.id">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        <label class="inline-flex items-center gap-2 cursor-pointer group" title="Click to choose a photo">
                                            <img
                                                v-if="pendingImages[m.id]?.previewUrl || m.image_path"
                                                :src="pendingImages[m.id]?.previewUrl || appUrl('/storage/' + m.image_path)"
                                                :alt="m.name"
                                                class="w-10 h-10 rounded-full object-cover border border-slate-200"
                                            />
                                            <span v-else class="w-10 h-10 rounded-full bg-slate-100 border border-dashed border-slate-300 flex items-center justify-center text-xs text-slate-500 group-hover:border-emerald-500">
                                                📷
                                            </span>
                                            <input type="file" accept="image/*" class="hidden" @change="selectItemImage(m, $event)" />
                                        </label>

                                        <template v-if="pendingImages[m.id]">
                                            <button
                                                type="button"
                                                @click="saveItemImage(m)"
                                                :disabled="pendingImages[m.id].saving"
                                                class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700 disabled:opacity-50"
                                            >
                                                {{ pendingImages[m.id].saving ? 'Saving...' : 'Save Photo' }}
                                            </button>
                                            <button
                                                type="button"
                                                @click="cancelItemImage(m.id)"
                                                :disabled="pendingImages[m.id].saving"
                                                class="px-2 py-1 rounded-lg border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50"
                                                title="Cancel"
                                            >
                                                ✕
                                            </button>
                                        </template>
                                        <span v-else-if="savedImageId === m.id" class="text-[11px] font-bold text-emerald-600">Saved</span>
                                    </div>
                                    <p v-if="imageErrors[m.id]" class="text-[11px] text-rose-600 mt-1">{{ imageErrors[m.id] }}</p>
                                </td>
                                <td class="px-4 py-3 font-bold">{{ m.name }}</td>
                                <td class="px-4 py-3">
                                    <select
                                        :value="m.station"
                                        @change="changeStation(m, $event.target.value)"
                                        class="px-2.5 py-1 rounded-lg border border-slate-200 text-xs font-bold uppercase bg-white"
                                    >
                                        <option value="kitchen">Kitchen (Food / KOT)</option>
                                        <option value="bar">Bar / Drinks (No KOT)</option>
                                        <option value="pastry">Pastry</option>
                                    </select>
                                </td>
                                <td class="px-4 py-3 font-semibold text-emerald-700">{{ currencyCode }} {{ Number(m.price_ugx).toLocaleString() }}</td>
                                <td class="px-4 py-3 text-xs">
                                    <div v-if="modifierGroups.length" class="flex flex-wrap gap-1.5 items-center">
                                        <button
                                            v-for="g in modifierGroups"
                                            :key="g.id"
                                            type="button"
                                            @click="toggleItemModifierGroup(m, g.id)"
                                            class="px-2 py-1 rounded-lg border text-[11px] font-bold transition cursor-pointer"
                                            :class="hasModifierGroup(m, g.id)
                                                ? 'bg-emerald-50 border-emerald-500 text-emerald-800'
                                                : 'bg-white border-slate-200 text-slate-500 hover:border-slate-300'"
                                        >
                                            {{ hasModifierGroup(m, g.id) ? '✓ ' : '+ ' }}{{ g.name }}
                                        </button>
                                        <span v-if="savedModifierItemId === m.id" class="text-[11px] font-bold text-emerald-600">Saved</span>
                                    </div>
                                    <span v-else class="text-slate-400">No add-on groups</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAB 2: MODIFIERS -->
            <div v-if="activeTab === 'modifiers'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <form @submit.prevent="submitModifierGroup" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3 h-fit">
                    <h2 class="font-extrabold text-base">New Add-on / Modifier Group</h2>
                    <input v-model="modForm.name" type="text" required placeholder="e.g. Pizza Toppings / Kitchen Add-ons" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 mb-1">Min Selections</label>
                            <input v-model.number="modForm.min_selections" type="number" min="0" required class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs" />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 mb-1">Max Selections</label>
                            <input v-model.number="modForm.max_selections" type="number" min="1" required class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs" />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <div class="text-xs font-bold text-slate-600">Priced Add-on Options</div>
                        <div v-for="(opt, i) in modForm.options" :key="i" class="flex gap-2 items-center">
                            <input v-model="opt.name" type="text" required placeholder="e.g. Extra Cheese" class="flex-1 px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs" />
                            <input v-model.number="opt.extra_price" type="number" min="0" step="0.01" :placeholder="`+${currencyCode}`" class="w-24 px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs" />
                            <button
                                v-if="modForm.options.length > 1"
                                type="button"
                                @click="modForm.options.splice(i, 1)"
                                class="text-slate-400 hover:text-rose-600 text-xs font-bold px-1"
                                title="Remove option"
                            >
                                ✕
                            </button>
                        </div>
                        <button type="button" @click="modForm.options.push({ name: '', extra_price: 0 })" class="text-xs font-bold text-emerald-700">+ Add Option</button>
                    </div>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-600 text-white font-bold text-sm hover:bg-emerald-700">Save Modifier Group</button>
                </form>

                <div class="lg:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-4 h-fit">
                    <div v-for="g in modifierGroups" :key="g.id" class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm space-y-3">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                            <h3 class="font-extrabold text-sm text-slate-900">{{ g.name }}</h3>
                            <span class="text-[11px] font-semibold text-slate-500">Select {{ g.min_selections }}–{{ g.max_selections }}</span>
                        </div>
                        <ul class="space-y-2 text-xs text-slate-700">
                            <li v-for="o in g.modifiers" :key="o.id" class="flex items-center justify-between gap-2 bg-slate-50 p-2 rounded-xl border border-slate-100">
                                <span class="font-bold truncate flex-1">{{ o.name }}</span>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        v-model.number="optionPriceEdits[o.id]"
                                        class="w-20 px-2 py-1 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-right"
                                        :aria-label="`Price for ${o.name}`"
                                    />
                                    <button
                                        type="button"
                                        @click="saveOptionPrice(o)"
                                        class="px-2 py-1 rounded-lg bg-slate-900 text-white font-bold text-[11px] hover:bg-slate-800 cursor-pointer"
                                    >
                                        Save
                                    </button>
                                    <button
                                        type="button"
                                        @click="deleteOption(g, o)"
                                        class="px-1.5 py-1 rounded-lg text-rose-600 hover:bg-rose-50 font-bold text-xs cursor-pointer"
                                        title="Remove add-on"
                                    >
                                        ✕
                                    </button>
                                </div>
                            </li>
                        </ul>

                        <!-- Inline Add Priced Add-on Option -->
                        <form @submit.prevent="addOptionToGroup(g)" class="pt-2 border-t border-slate-100 flex gap-1.5 items-center">
                            <input
                                v-model="newOptionForms[g.id].name"
                                type="text"
                                required
                                placeholder="New add-on (e.g. Extra Cheese)"
                                class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs"
                            />
                            <input
                                v-model.number="newOptionForms[g.id].extra_price"
                                type="number"
                                min="0"
                                step="0.01"
                                required
                                :placeholder="`Price (${currencyCode})`"
                                class="w-24 px-2 py-1.5 rounded-lg border border-slate-200 text-xs"
                            />
                            <button
                                type="submit"
                                class="px-2.5 py-1.5 rounded-lg bg-emerald-600 text-white font-bold text-xs hover:bg-emerald-700 whitespace-nowrap cursor-pointer"
                            >
                                + Add
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- TAB 3: RECIPE BOM -->
            <div v-if="activeTab === 'bom'">
                <div v-if="!canRecipeBom" class="bg-amber-50 border border-amber-200 p-6 rounded-2xl text-amber-900">
                    <div class="font-extrabold text-base">Pro Feature — Upgrade Required</div>
                    <p class="text-sm mt-1">Recipe & Ingredient BOM Inventory is included in Hotel Starter (UGX 170,000/mo) and Hotel & Resort Pro (UGX 250,000/mo).</p>
                </div>
                <div v-else class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <form @submit.prevent="submitIngredient" class="bg-white p-5 rounded-2xl border border-slate-200 space-y-3">
                        <h2 class="font-extrabold text-base">Add Raw Ingredient</h2>
                        <input v-model="ingForm.name" type="text" required placeholder="e.g. Ground Beef" class="w-full px-3 py-2 rounded-xl border text-sm" />
                        <div class="grid grid-cols-2 gap-2">
                            <input v-model="ingForm.unit" type="text" required placeholder="Unit (g, ml, pcs)" class="px-3 py-2 rounded-xl border text-sm" />
                            <input v-model.number="ingForm.stock_qty" type="number" step="0.01" required placeholder="Initial Stock" class="px-3 py-2 rounded-xl border text-sm" />
                        </div>
                        <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-600 text-white font-bold text-sm">Save Ingredient</button>
                    </form>

                    <form @submit.prevent="submitRecipe" class="bg-white p-5 rounded-2xl border border-slate-200 space-y-3">
                        <h2 class="font-extrabold text-base">Link Ingredient to Dish (BOM)</h2>
                        <select v-model="recipeForm.menu_item_id" required class="w-full px-3 py-2 rounded-xl border text-sm">
                            <option value="">-- Select Dish --</option>
                            <option v-for="m in menuItems" :key="m.id" :value="m.id">{{ m.name }}</option>
                        </select>
                        <select v-model="recipeForm.ingredient_id" required class="w-full px-3 py-2 rounded-xl border text-sm">
                            <option value="">-- Select Ingredient --</option>
                            <option v-for="ing in ingredients" :key="ing.id" :value="ing.id">{{ ing.name }} ({{ ing.stock_qty }} {{ ing.unit }})</option>
                        </select>
                        <input v-model.number="recipeForm.quantity_required" type="number" step="0.001" required placeholder="Qty deducted per dish" class="w-full px-3 py-2 rounded-xl border text-sm" />
                        <button type="submit" class="w-full py-2.5 rounded-xl bg-slate-900 text-white font-bold text-sm">Link to Recipe</button>
                    </form>
                </div>
            </div>

            <!-- TAB 4: STATION PRINTERS -->
            <div v-if="activeTab === 'printers'" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <form
                    v-for="st in ['kitchen', 'bar', 'pastry']"
                    :key="st"
                    @submit.prevent="savePrinter(st)"
                    class="bg-white p-5 rounded-2xl border border-slate-200 space-y-3"
                >
                    <h3 class="font-extrabold text-base uppercase">{{ st }} Printer</h3>
                    <input v-model="printerForms[st].printer_name" type="text" required placeholder="Printer Name" class="w-full px-3 py-2 rounded-xl border text-sm" />
                    <input v-model="printerForms[st].printer_ip" type="text" placeholder="LAN IP (e.g. 192.168.1.50)" class="w-full px-3 py-2 rounded-xl border text-sm" />
                    <input v-model.number="printerForms[st].printer_port" type="number" placeholder="Port (9100)" class="w-full px-3 py-2 rounded-xl border text-sm" />
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-slate-900 text-white font-bold text-xs">Save {{ st }} Printer</button>
                </form>
            </div>
        </div>
    </HospitalityLayout>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import HospitalityLayout from '../../Layouts/HospitalityLayout.vue';
import { appUrl } from '../../utils/url';

const props = defineProps({
    categories: Array,
    menuItems: Array,
    modifierGroups: Array,
    ingredients: Array,
    stationPrinters: Array,
    canRecipeBom: Boolean,
    canMultiStation: Boolean,
});

const page = usePage();
const currencyCode = computed(() => page.props.auth?.tenant?.currency_code || 'UGX');

const activeTab = ref('menu');
const tabs = [
    { key: 'menu', label: 'Menu Items' },
    { key: 'modifiers', label: 'Modifiers & Add-ons' },
    { key: 'bom', label: 'Ingredients & Recipe BOM' },
    { key: 'printers', label: 'KOT Network Printers' },
];

const itemForm = reactive({ name: '', category_id: '', price_ugx: '', station: 'kitchen', modifier_group_ids: [], image: null });
const modForm = reactive({ name: '', min_selections: 0, max_selections: 10, options: [{ name: '', extra_price: 0 }] });
const ingForm = reactive({ name: '', unit: 'g', stock_qty: 0 });
const recipeForm = reactive({ menu_item_id: '', ingredient_id: '', quantity_required: '' });
const optionPriceEdits = reactive({});
const newOptionForms = reactive({});
const savedModifierItemId = ref(null);

const syncGroupState = (groups) => {
    for (const g of groups || []) {
        if (!newOptionForms[g.id]) {
            newOptionForms[g.id] = { name: '', extra_price: 0 };
        }
        for (const o of g.modifiers || []) {
            optionPriceEdits[o.id] = Number(o.extra_price || 0);
        }
    }
};
watch(() => props.modifierGroups, (val) => syncGroupState(val), { immediate: true, deep: true });

const hasModifierGroup = (menuItem, groupId) => {
    return (menuItem.modifier_groups || []).some(g => g.id === groupId);
};

const toggleItemModifierGroup = async (menuItem, groupId) => {
    const currentIds = (menuItem.modifier_groups || []).map(g => g.id);
    const nextIds = currentIds.includes(groupId)
        ? currentIds.filter(id => id !== groupId)
        : [...currentIds, groupId];

    const { data } = await axios.patch(appUrl(`/restaurant/menu-items/${menuItem.id}/modifier-groups`), {
        modifier_group_ids: nextIds,
    });
    menuItem.modifier_groups = data.menu_item?.modifier_groups || [];
    savedModifierItemId.value = menuItem.id;
    setTimeout(() => {
        if (savedModifierItemId.value === menuItem.id) savedModifierItemId.value = null;
    }, 2000);
};

const addOptionToGroup = async (group) => {
    const draft = newOptionForms[group.id];
    if (!draft || !draft.name?.trim()) return;
    const { data } = await axios.post(appUrl(`/restaurant/modifier-groups/${group.id}/options`), {
        name: draft.name.trim(),
        extra_price: Number(draft.extra_price || 0),
    });
    if (data.modifier) {
        group.modifiers = group.modifiers || [];
        group.modifiers.push(data.modifier);
        optionPriceEdits[data.modifier.id] = Number(data.modifier.extra_price || 0);
    }
    draft.name = '';
    draft.extra_price = 0;
};

const saveOptionPrice = async (option) => {
    const { data } = await axios.patch(appUrl(`/restaurant/modifiers/${option.id}`), {
        extra_price: Number(optionPriceEdits[option.id] || 0),
    });
    if (data.modifier) {
        option.extra_price = data.modifier.extra_price;
    }
};

const deleteOption = async (group, option) => {
    await axios.delete(appUrl(`/restaurant/modifiers/${option.id}`));
    group.modifiers = (group.modifiers || []).filter(o => o.id !== option.id);
};

const printerForms = reactive({
    kitchen: { printer_name: 'Kitchen Thermal', printer_ip: '', printer_port: 9100, is_active: true },
    bar: { printer_name: 'Bar Thermal', printer_ip: '', printer_port: 9100, is_active: true },
    pastry: { printer_name: 'Pastry Thermal', printer_ip: '', printer_port: 9100, is_active: true },
});

(props.stationPrinters || []).forEach(p => {
    if (printerForms[p.station]) {
        printerForms[p.station] = { ...p };
    }
});

const pendingImages = reactive({});
const imageErrors = reactive({});
const savedImageId = ref(null);

const submitMenuItem = () => router.post(appUrl('/restaurant/menu-items'), itemForm, {
    forceFormData: true,
    onSuccess: () => { itemForm.name = ''; itemForm.price_ugx = ''; itemForm.image = null; }
});

const selectItemImage = (item, event) => {
    const file = event.target.files?.[0];
    if (!file) return;

    if (pendingImages[item.id]?.previewUrl) {
        URL.revokeObjectURL(pendingImages[item.id].previewUrl);
    }

    delete imageErrors[item.id];
    pendingImages[item.id] = {
        file,
        previewUrl: URL.createObjectURL(file),
        saving: false,
    };
    event.target.value = '';
};

const cancelItemImage = (itemId) => {
    if (pendingImages[itemId]?.previewUrl) {
        URL.revokeObjectURL(pendingImages[itemId].previewUrl);
    }
    delete pendingImages[itemId];
    delete imageErrors[itemId];
};

const saveItemImage = async (item) => {
    const pending = pendingImages[item.id];
    if (!pending?.file) return;

    pending.saving = true;
    delete imageErrors[item.id];

    try {
        const fd = new FormData();
        fd.append('image', pending.file);
        const { data } = await axios.post(appUrl(`/restaurant/menu-items/${item.id}/image`), fd, {
            headers: { 'Content-Type': 'multipart/form-data' }
        });
        item.image_path = data.image_path;
        cancelItemImage(item.id);
        savedImageId.value = item.id;
        setTimeout(() => {
            if (savedImageId.value === item.id) savedImageId.value = null;
        }, 2500);
    } catch (err) {
        pending.saving = false;
        imageErrors[item.id] = err.response?.data?.errors?.image?.[0] || err.response?.data?.message || 'Failed to save image.';
    }
};
const changeStation = async (item, station) => {
    await axios.patch(appUrl(`/restaurant/menu-items/${item.id}/station`), { station });
    item.station = station;
};
const submitModifierGroup = () => router.post(appUrl('/restaurant/modifier-groups'), modForm, { onSuccess: () => { modForm.name = ''; modForm.min_selections = 0; modForm.max_selections = 10; modForm.options = [{ name: '', extra_price: 0 }]; } });
const submitIngredient = () => router.post(appUrl('/restaurant/ingredients'), ingForm, { onSuccess: () => { ingForm.name = ''; ingForm.stock_qty = 0; } });
const submitRecipe = () => router.post(appUrl('/restaurant/recipes'), recipeForm, { onSuccess: () => { recipeForm.quantity_required = ''; } });
const savePrinter = (st) => router.post(appUrl('/restaurant/station-printers'), { station: st, ...printerForms[st] });
</script>

