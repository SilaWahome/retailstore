<template>
    <section
        aria-label="Receipt printer"
        class="relative isolate flex w-full max-w-sm flex-col items-center mx-auto"
        :data-stage="stage"
    >
        <!-- Printer Machine Chassis -->
        <div
            class="rp-machine relative isolate w-full overflow-hidden rounded-[1.5rem] border border-slate-700 bg-slate-800 p-3 pb-8 shadow-2xl dark:border-slate-600 dark:bg-slate-900"
        >
            <!-- Top Header Slot -->
            <div v-if="$slots.header" class="relative z-10 flex h-11 items-start justify-between">
                <slot name="header" />
            </div>

            <!-- LCD Screen -->
            <div
                class="relative z-10 isolate overflow-hidden rounded-[0.75rem] border border-slate-950 bg-slate-950 p-4 text-slate-100 shadow-inner"
            >
                <div class="relative z-10 flex min-w-0 items-center gap-2.5">
                    <span aria-hidden="true" class="grid size-5 shrink-0 place-items-center">
                        <svg
                            v-if="stage === 'complete'"
                            class="size-5 text-emerald-400 transition-transform duration-200 scale-100"
                            viewBox="0 0 256 256"
                            fill="currentColor"
                        >
                            <path d="M128,24A104,104,0,1,0,232,128,104.11,104.11,0,0,0,128,24Zm45.66,85.66-56,56a8,8,0,0,1-11.32,0l-24-24a8,8,0,0,1,11.32-11.32L112,148.69l50.34-50.35a8,8,0,0,1,11.32,11.32Z" />
                        </svg>
                        <svg
                            v-else
                            class="size-5 text-slate-300"
                            :class="animate ? 'animate-spin' : ''"
                            viewBox="0 0 256 256"
                            fill="currentColor"
                        >
                            <path d="M232,128a104,104,0,0,1-208,0c0-41,23.81-78.36,60.66-95.27a8,8,0,0,1,6.68,14.54C60.15,61.59,40,93.27,40,128a88,88,0,0,0,176,0c0-34.73-20.15-66.41-51.34-80.73a8,8,0,0,1,6.68-14.54C208.19,49.64,232,87,232,128Z" />
                        </svg>
                    </span>

                    <div aria-live="polite" role="status" class="truncate text-xs font-semibold text-slate-200">
                        <slot name="status">{{ statusLabel }}</slot>
                    </div>
                </div>
            </div>

            <!-- Paper Exit Slot -->
            <div
                aria-hidden="true"
                class="absolute inset-x-6 bottom-3 z-40 h-2 rounded border border-slate-950 bg-slate-950 shadow-inner"
            />
        </div>

        <!-- Animated Receipt Paper Output -->
        <div class="relative z-50 -mt-4 max-h-[65vh] w-[calc(86%+1.5rem)] max-w-full overflow-y-auto overflow-x-hidden px-4 pb-4">
            <div
                v-if="stage !== 'processing'"
                aria-hidden="true"
                class="pointer-events-none sticky top-0 z-20 h-2 bg-slate-950/60 blur-[5px]"
            />

            <div
                class="transition-opacity duration-200"
                :class="[
                    stage === 'processing' ? 'opacity-0 -translate-y-full' : 'opacity-100 translate-y-0',
                    stage === 'printing' && animate && feedMotion === 'stepped' ? 'rp-stepped-feed' : '',
                    stage === 'printing' && animate && feedMotion === 'smooth' ? 'rp-smooth-feed' : '',
                ]"
            >
                <article
                    class="relative z-10 bg-white px-5 pt-6 pb-8 font-mono text-slate-900 shadow-xl"
                    :style="{ clipPath: receiptClipPath }"
                >
                    <slot />
                </article>
            </div>
        </div>
    </section>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    stage: {
        type: String,
        default: 'complete',
        validator: (v) => ['processing', 'printing', 'complete'].includes(v),
    },
    feedMotion: {
        type: String,
        default: 'stepped',
        validator: (v) => ['smooth', 'stepped'].includes(v),
    },
    animate: {
        type: Boolean,
        default: true,
    },
});

const statusLabels = {
    processing: 'Processing your order',
    printing: 'Printing your receipt',
    complete: 'Order complete',
};

const statusLabel = computed(() => statusLabels[props.stage] || 'Order complete');

const receiptToothCount = 40;
const receiptToothDepth = 4;
const receiptToothPoints = Array.from({ length: receiptToothCount * 2 }, (_, index) => {
    const x = 100 - ((index + 1) * 100) / (receiptToothCount * 2);
    const y = index % 2 === 0 ? '100%' : `calc(100% - ${receiptToothDepth}px)`;
    return `${x}% ${y}`;
}).join(', ');
const receiptClipPath = `polygon(0 0, 100% 0, 100% calc(100% - ${receiptToothDepth}px), ${receiptToothPoints})`;
</script>

<style scoped>
@keyframes rpSteppedFeed {
    0% { transform: translateY(calc(-100% + 2px)); }
    7.5%, 10.5% { transform: translateY(-91%); }
    18%, 21% { transform: translateY(-81%); }
    28.5%, 31.5% { transform: translateY(-70%); }
    39%, 42% { transform: translateY(-58%); }
    49.5%, 52.5% { transform: translateY(-45%); }
    60%, 63% { transform: translateY(-32%); }
    70.5%, 73.5% { transform: translateY(-20%); }
    81%, 84% { transform: translateY(-10%); }
    91.5%, 94.5% { transform: translateY(-3%); }
    100% { transform: translateY(0%); }
}

@keyframes rpSmoothFeed {
    0% { transform: translateY(calc(-100% + 2px)); }
    100% { transform: translateY(0%); }
}

.rp-stepped-feed {
    animation: rpSteppedFeed 1.75s linear forwards;
}

.rp-smooth-feed {
    animation: rpSmoothFeed 1.2s cubic-bezier(0.77, 0, 0.175, 1) forwards;
}

@media (prefers-reduced-motion: reduce) {
    .rp-stepped-feed,
    .rp-smooth-feed {
        animation: none !important;
        transform: translateY(0%) !important;
    }
}
</style>
