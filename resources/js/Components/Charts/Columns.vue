<script setup>
/** Upright bars, one per item: [{ label, value }]. Plain HTML, so it stays light and follows the theme. */
import { computed } from 'vue'

const props = defineProps({
    items: { type: Array, required: true },
    format: { type: Function, default: (v) => v.toLocaleString('en-US') },
    short: { type: Function, default: (v) => Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(v) },
    from: { type: String, default: '#6366f1' },
    to: { type: String, default: '#a78bfa' },
    slotWidth: { type: Number, default: 2.75 },   // rem each bar needs before the chart starts to scroll
})
const max = computed(() => Math.max(1, ...props.items.map((i) => Number(i.value || 0))))
</script>

<template>
    <div class="overflow-x-auto">
        <div class="flex h-56 items-stretch" :class="slotWidth < 2.75 ? 'gap-1' : 'gap-2 sm:gap-3'" :style="{ minWidth: `${items.length * slotWidth}rem` }">
            <div v-for="i in items" :key="i.label" class="group flex min-w-0 flex-1 flex-col items-center" :title="`${i.label}: ${format(Number(i.value || 0))}`">
                <div class="flex w-full flex-1 flex-col items-center justify-end border-b border-slate-200 dark:border-slate-700">
                    <span class="mb-1 text-[10px] font-semibold text-slate-500 dark:text-slate-400">{{ short(Number(i.value || 0)) }}</span>
                    <span class="w-full max-w-[2.5rem] rounded-t-lg transition-[filter] group-hover:brightness-110" :style="{ height: `${(Number(i.value || 0) / max) * 85}%`, background: `linear-gradient(180deg, ${from}, ${to})` }" />
                </div>
                <span class="mt-1.5 w-full truncate text-center text-[10px] text-slate-500 dark:text-slate-400">{{ i.label }}</span>
            </div>
        </div>
    </div>
</template>
