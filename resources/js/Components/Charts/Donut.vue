<script setup>
/** A doughnut drawn with plain SVG (no chart library). The legend carries the numbers, so colour is never the only clue. */
import { computed, ref } from 'vue'

const props = defineProps({
    title: { type: String, required: true },
    note: { type: String, default: '' },
    items: { type: Array, required: true },          // [{ label, value, color }]
    format: { type: Function, default: (v) => v.toLocaleString('en-US') },
    centre: { type: String, default: 'Total' },
    empty: { type: String, default: 'Nothing to show yet' },
})

const total = computed(() => props.items.reduce((sum, i) => sum + Number(i.value || 0), 0))
const slices = computed(() => {
    let before = 0
    return props.items.map((i) => {
        const share = total.value ? (Number(i.value || 0) / total.value) * 100 : 0
        const slice = { ...i, share, offset: 25 - before }
        before += share
        return slice
    })
})
const over = ref(null)
const focus = computed(() => (over.value === null ? null : slices.value[over.value]))
</script>

<template>
    <section class="panel flex flex-col p-4 sm:p-5">
        <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ title }}</h3>
        <p class="text-xs text-slate-500 dark:text-slate-400">{{ note }}</p>

        <div class="relative mx-auto my-4 h-40 w-40">
            <svg viewBox="0 0 42 42" class="h-full w-full" role="img" :aria-label="title">
                <circle cx="21" cy="21" r="15.915" fill="none" class="stroke-slate-100 dark:stroke-slate-800" stroke-width="5" />
                <template v-for="(s, i) in slices" :key="s.label">
                    <circle v-if="s.share > 0" cx="21" cy="21" r="15.915" fill="none" :stroke="s.color" :stroke-width="over === i ? 6.2 : 5" :stroke-dasharray="`${Math.max(s.share - (s.share < 100 ? 0.6 : 0), 0.4)} 100`" :stroke-dashoffset="s.offset" class="transition-all" @mouseenter="over = i" @mouseleave="over = null" />
                </template>
            </svg>
            <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center px-5 text-center">
                <span class="max-w-full truncate text-lg font-bold text-slate-900 dark:text-white">{{ format(focus ? Number(focus.value) : total) }}</span>
                <span class="max-w-full truncate text-[11px] text-slate-500 dark:text-slate-400">{{ focus ? focus.label : total ? centre : empty }}</span>
            </div>
        </div>

        <ul class="mt-auto space-y-1.5">
            <li v-for="(s, i) in slices" :key="s.label" class="flex items-center gap-2 text-xs" @mouseenter="over = i" @mouseleave="over = null">
                <span class="h-2.5 w-2.5 shrink-0 rounded-full" :style="{ background: s.color }" />
                <span class="min-w-0 flex-1 truncate text-slate-600 dark:text-slate-300">{{ s.label }}</span>
                <span class="font-semibold text-slate-900 dark:text-white">{{ format(Number(s.value || 0)) }}</span>
                <span class="w-10 text-right text-slate-400">{{ Math.round(s.share) }}%</span>
            </li>
        </ul>
    </section>
</template>
