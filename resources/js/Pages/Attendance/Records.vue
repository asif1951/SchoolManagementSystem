<script setup>
import Shell from '@/Components/Attendance/Shell.vue'
import StatCard from '@/Components/Attendance/StatCard.vue'
import Empty from '@/Components/Attendance/Empty.vue'
import Pagination from '@/Components/Attendance/Pagination.vue'
import PeriodFilter from '@/Components/Attendance/PeriodFilter.vue'
import DownloadMenu from '@/Components/Attendance/DownloadMenu.vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, reactive } from 'vue'
import { useT } from '@/composables/useT'
import { SOFT, clean, day, num, rate, stamp, useCalendarMode } from '@/lib/attendance'
import { ChartPieIcon, CheckCircleIcon, ClipboardDocumentListIcon, ClockIcon, HomeIcon, XCircleIcon } from '@heroicons/vue/24/outline'

const props = defineProps({ year: String, years: Array, classes: Array, filters: Object, sessions: Object, totals: Object, conflicts: Array })
const t = useT('attendance')
const page = usePage()
const mode = useCalendarMode()
const n = (v) => num(v, page.props.locale)
const f = reactive({ year: props.year, ...props.filters, per_page: props.sessions.per_page })

const params = (extra = {}) => {
    const all = { ...f, ...extra }
    if (all.period !== 'custom') { delete all.from; delete all.to }
    if (all.period === 'custom' || all.period === 'year') delete all.date
    return clean(all)
}
const apply = (extra = {}) => router.get(route('attendance.records'), params(extra), { preserveState: true, preserveScroll: true })
const periodChanged = (patch) => { if (patch.year && patch.year !== f.year) f.class = ''; Object.assign(f, patch); apply() }
let timer = null
const typed = () => { clearTimeout(timer); timer = setTimeout(apply, 350) }
onBeforeUnmount(() => clearTimeout(timer))

// the same classes and dates, as a file
const download = computed(() => clean({ year: f.year, period: f.period, date: f.date, from: f.from, to: f.to, class_id: f.class }))
const choices = computed(() => [
    { key: 'students', label: t('ui.summary_students'), params: { type: 'students' } },
    { key: 'detail', label: t('ui.detail_students'), params: { type: 'detail' } },
    { key: 'summary', label: t('report.summary'), params: { type: 'summary' } },
])
</script>

<template>
    <Shell :title="t('records_title')" :subtitle="t('records_sub')">
        <template #actions><DownloadMenu :params="download" :choices="choices" primary /></template>

        <form class="panel mb-4 space-y-3 !rounded-xl p-4" @submit.prevent="apply()">
            <PeriodFilter :period="f.period" :date="f.date" :from="f.from" :to="f.to" :year="f.year" :years="years" :periods="['day', 'week', 'month', 'year', 'custom']" @change="periodChanged" />
            <div class="grid gap-3 sm:grid-cols-3">
                <label><span class="field-label">{{ t('class') }}</span><select v-model="f.class" class="field" @change="apply()"><option value="">{{ t('all_classes') }}</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option></select></label>
                <label><span class="field-label">{{ t('current_mode') }}</span><select v-model="f.mode" class="field" @change="apply()"><option value="">{{ t('all_modes') }}</option><option value="daily">{{ t('mode.daily') }}</option><option value="period">{{ t('mode.period') }}</option></select></label>
                <label><span class="field-label">{{ t('search') }}</span><input v-model="f.search" type="search" class="field" :placeholder="t('ui.search_records')" @input="typed"></label>
            </div>
        </form>

        <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <StatCard :label="t('ui.sheets_taken')" :value="n(totals.sheets)" :icon="ClipboardDocumentListIcon" />
            <StatCard :label="t('status.present')" :value="n(totals.present)" :icon="CheckCircleIcon" tone="green" />
            <StatCard :label="t('status.absent')" :value="n(totals.absent)" :icon="XCircleIcon" tone="red" />
            <StatCard :label="t('status.late')" :value="n(totals.late)" :icon="ClockIcon" tone="amber" />
            <StatCard :label="t('status.leave')" :value="n(totals.leave)" :icon="HomeIcon" tone="slate" />
            <StatCard :label="t('card.percent')" :value="totals.percent === null ? '—' : `${n(totals.percent)}%`" :icon="ChartPieIcon" />
        </div>
        <p class="mb-2 text-sm text-slate-500 dark:text-slate-400">{{ day(filters.from, mode) }}<template v-if="filters.to !== filters.from"> – {{ day(filters.to, mode) }}</template></p>

        <section v-if="conflicts.length" class="mb-4 rounded-xl border border-orange-300 bg-orange-50 p-4 text-sm text-orange-950 dark:border-orange-500/40 dark:bg-orange-500/10 dark:text-orange-200">
            <h2 class="font-semibold">{{ t('conflicts_title') }}</h2><p class="mb-2 text-xs">{{ t('conflicts_text') }}</p>
            <ul><li v-for="c in conflicts" :key="c.session_id">{{ day(c.date, mode) }} · {{ c.class }} {{ c.period }} · {{ c.reason }}</li></ul>
        </section>

        <Empty v-if="!sessions.data.length" :text="t('no_records')" />
        <div v-else class="panel overflow-x-auto !rounded-xl">
            <table class="data-table min-w-[900px]">
                <thead><tr><th>{{ t('date') }}</th><th>{{ t('class') }}</th><th>{{ t('period_name') }}</th><th v-for="k in ['present', 'absent', 'late', 'leave', 'total']" :key="k" class="text-right">{{ t(`col.${k}`) }}</th><th class="text-right">%</th><th>{{ t('taken_by') }}</th><th class="text-right">{{ t('ui.actions') }}</th></tr></thead>
                <tbody>
                    <tr v-for="s in sessions.data" :key="s.id">
                        <td class="whitespace-nowrap font-medium">{{ day(s.date, mode) }}</td>
                        <td class="whitespace-nowrap">{{ s.class }}</td>
                        <td>{{ s.mode === 'daily' ? t('mode.daily') : `${s.period} · ${s.subject ?? ''}` }}<span v-if="s.substitute" class="badge ml-1" :class="SOFT.partial">{{ t('substitute') }}</span></td>
                        <td v-for="k in ['present', 'absent', 'late', 'leave', 'total']" :key="k" class="text-right tabular-nums">{{ n(s[k]) }}</td>
                        <td class="text-right font-bold tabular-nums"><span :class="rate(s.percent)">{{ s.percent === null ? '—' : `${n(s.percent)}%` }}</span></td>
                        <td class="text-xs">{{ s.legacy ? t('from_old_system') : (s.taken_by || '—') }}<span v-if="s.submitted_at && !s.legacy" class="block text-slate-500">{{ stamp(s.submitted_at, page.props.locale) }}</span><span v-if="s.updated_by" class="block text-orange-700 dark:text-orange-300">{{ t('updated_by', { name: s.updated_by, at: stamp(s.updated_at, page.props.locale) }) }}</span><span v-if="s.late_submission" class="badge" :class="SOFT.late">{{ t('late_submitted') }}</span></td>
                        <td class="text-right"><Link class="btn !h-8" :href="route('attendance.index', { class: s.class_id, date: s.date, ...(s.period_id ? { period: s.period_id } : {}) })">{{ t('open') }}</Link></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="sessions.current_page" :pages="sessions.last_page" :total="sessions.total" :per-page="sessions.per_page" :sizes="[10, 30, 50, 100]"
                    @go="(p) => apply({ page: p })" @size="(s) => { f.per_page = s; apply() }" />
    </Shell>
</template>
