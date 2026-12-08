<script setup>
/**
 * Daily, weekly, monthly, half-yearly, yearly or any two dates. It only says what changed; the page asks the server.
 * A date of another year carries that year with it, so the classes shown belong to it.
 */
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useT } from '@/composables/useT'
import { num } from '@/lib/attendance'

const props = defineProps({
    period: { type: String, required: true }, date: { type: String, default: '' }, from: { type: String, default: '' }, to: { type: String, default: '' },
    year: { type: String, required: true }, years: { type: Array, required: true }, parts: { type: Array, default: () => [] },
    periods: { type: Array, default: () => ['day', 'week', 'month', 'half', 'year', 'custom'] },
})
const emit = defineEmits(['change'])
const t = useT('attendance')
const page = usePage()
const n = (v) => num(v, page.props.locale)

const kind = computed(() => (/^(term|part|half)/.test(props.period) ? 'half' : props.period))
const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Dhaka' })
// the date the day, week and month boxes show: the chosen one, else today or the end of a past year
const shown = computed(() => props.date || (today.startsWith(props.year) ? today : `${props.year}-12-31`))

const pick = (p) => {
    if (p === 'half') return emit('change', { period: props.parts[0]?.key ?? 'half' })
    if (p === 'custom') return emit('change', { period: p, from: props.from || `${shown.value.slice(0, 7)}-01`, to: props.to || shown.value })
    emit('change', { period: p })
}
const setDate = (d) => d && emit('change', { date: d, year: d.slice(0, 4) })
const setRange = (key, v) => v && emit('change', { [key]: v, year: v.slice(0, 4) })
const setYear = (y) => emit('change', { year: y, date: '', from: '', to: '', ...(kind.value === 'half' ? { period: 'half' } : {}) })
</script>

<template>
    <div class="flex flex-wrap items-end gap-3">
        <div>
            <span class="field-label">{{ t('reporting_period') }}</span>
            <div class="flex flex-wrap gap-0.5 rounded-lg bg-slate-100 p-0.5 dark:bg-slate-800" role="group">
                <button v-for="p in periods" :key="p" type="button" class="h-8 rounded-md px-3 text-sm font-medium transition-colors" :aria-pressed="kind === p"
                        :class="kind === p ? 'bg-white text-brand-800 shadow-sm dark:bg-slate-950 dark:text-brand-300' : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'" @click="pick(p)">{{ t(`period.${p}`) }}</button>
            </div>
        </div>
        <label v-if="kind === 'day' || kind === 'week'"><span class="field-label">{{ t('date') }}</span><input type="date" class="field !w-auto" :value="shown" @change="setDate($event.target.value)"></label>
        <label v-if="kind === 'month'"><span class="field-label">{{ t('month') }}</span><input type="month" class="field !w-auto" :value="shown.slice(0, 7)" @change="$event.target.value && setDate(`${$event.target.value}-01`)"></label>
        <label v-if="kind === 'half' && parts.length"><span class="field-label">{{ t('period.half') }}</span><select class="field !w-auto" :value="period" @change="emit('change', { period: $event.target.value })"><option v-for="p in parts" :key="p.key" :value="p.key">{{ p.name }}</option></select></label>
        <template v-if="kind === 'custom'">
            <label><span class="field-label">{{ t('from') }}</span><input type="date" class="field !w-auto" :value="from" @change="setRange('from', $event.target.value)"></label>
            <label><span class="field-label">{{ t('to') }}</span><input type="date" class="field !w-auto" :value="to" @change="setRange('to', $event.target.value)"></label>
        </template>
        <label><span class="field-label">{{ t('year') }}</span><select class="field !w-auto" :value="year" @change="setYear($event.target.value)"><option v-for="y in years" :key="y" :value="y">{{ n(y) }}</option></select></label>
    </div>
</template>
