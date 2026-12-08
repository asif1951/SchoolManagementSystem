<script setup>
/** One figure with its name: used above every attendance list. */
defineProps({
    label: { type: String, required: true }, value: { type: [String, Number], required: true }, hint: { type: String, default: '' },
    tone: { type: String, default: 'brand' }, icon: { type: [Object, Function], default: null },
})
const TONES = {
    brand: 'bg-brand-50 text-brand-700 dark:bg-brand-500/15 dark:text-brand-300',
    green: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300',
    red: 'bg-rose-50 text-rose-600 dark:bg-rose-500/15 dark:text-rose-300',
    amber: 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-amber-300',
    slate: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
}
</script>

<template>
    <div class="panel flex items-center gap-3 !rounded-xl px-3 py-3">
        <span v-if="icon" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg" :class="TONES[tone]"><component :is="icon" class="h-5 w-5" aria-hidden="true" /></span>
        <div class="min-w-0">
            <p class="truncate text-xs font-medium text-slate-500 dark:text-slate-400">{{ label }}</p>
            <p class="text-xl font-bold leading-tight tabular-nums text-slate-900 dark:text-white">{{ value }}</p>
            <p v-if="hint" class="truncate text-[0.6875rem] text-slate-500 dark:text-slate-400">{{ hint }}</p>
        </div>
    </div>
</template>
