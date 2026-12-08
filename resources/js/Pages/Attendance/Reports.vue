<script setup>
import Shell from '@/Components/Attendance/Shell.vue'
import StatCard from '@/Components/Attendance/StatCard.vue'
import Empty from '@/Components/Attendance/Empty.vue'
import Pagination from '@/Components/Attendance/Pagination.vue'
import PeriodFilter from '@/Components/Attendance/PeriodFilter.vue'
import MultiPick from '@/Components/Attendance/MultiPick.vue'
import DownloadMenu from '@/Components/Attendance/DownloadMenu.vue'
import { router, usePage } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, reactive, ref } from 'vue'
import { useT } from '@/composables/useT'
import { SOFT, STATUSES, bar, clean, day, num, rate, useCalendarMode } from '@/lib/attendance'
import { CalendarDaysIcon, ChartPieIcon, CheckCircleIcon, ClipboardDocumentListIcon, ClockIcon, HomeIcon, UsersIcon, XCircleIcon } from '@heroicons/vue/24/outline'

const props = defineProps({ year: String, years: Array, type: String, report: Object, pagination: Object, types: Object, filters: Object, options: Object, canExport: Boolean, canPrint: Boolean })
const t = useT('attendance')
const page = usePage()
const mode = useCalendarMode()
const n = (v) => num(v, page.props.locale)

const given = props.filters
const f = reactive({
    type: props.type, year: props.year, period: given.period ?? 'month', date: given.date ?? '', from: given.from ?? '', to: given.to ?? '',
    class_name: given.class_name ?? '', group_id: given.group_id ?? '', shift_id: given.shift_id ?? '', subject_id: given.subject_id ?? '', period_id: given.period_id ?? '', status: given.status ?? 'absent',
    class_ids: (given.class_ids ?? (given.class_id ? [given.class_id] : [])).map(Number),
    student_ids: (given.student_ids ?? (given.student_id ? [given.student_id] : [])).map(Number),
    search: given.search ?? '', sort: given.sort ?? '', dir: given.dir ?? 'asc', per_page: props.pagination.per_page,
})

const group = computed(() => props.types[f.type])
const needs = (k) => ({ subject: group.value === 'period' || f.type === 'status', period: f.type === 'periods' || f.type === 'status', status: f.type === 'status' }[k])
const groups = computed(() => ['time', 'student', 'class', 'status', 'period'].map((g) => ({ g, list: Object.keys(props.types).filter((k) => props.types[k] === g) })).filter((x) => x.list.length))
const classNames = computed(() => [...new Set(props.options.classes.map((c) => c.class_name))])
const sections = computed(() => props.options.classes.filter((c) => !f.class_name || c.class_name === f.class_name))

const params = (extra = {}) => {
    const all = { ...f, ...extra }
    if (!needs('subject')) delete all.subject_id
    if (!needs('period')) delete all.period_id
    if (!needs('status')) delete all.status
    if (all.period !== 'custom') { delete all.from; delete all.to }
    return clean(all)
}
const run = (extra = {}) => router.get(route('attendance.reports'), params({ page: 1, ...extra }), { preserveState: true, preserveScroll: true })
const typeChanged = (type) => { f.type = type; f.sort = ''; f.search = ''; run() }
const periodChanged = (patch) => {
    if (patch.year && patch.year !== f.year) { Object.assign(f, { class_name: '', class_ids: [], student_ids: [] }); picked.value = [] }
    Object.assign(f, patch)
    run()
}
const classChanged = () => { f.class_ids = []; run() }
const sectionsChanged = (ids) => { f.class_ids = ids; run() }
const sortBy = (k) => { f.dir = f.sort === k && f.dir === 'asc' ? 'desc' : 'asc'; f.sort = k; run() }
const clear = () => { Object.assign(f, { class_name: '', class_ids: [], group_id: '', shift_id: '', student_ids: [], subject_id: '', period_id: '', status: 'absent', search: '', sort: '' }); picked.value = []; run() }
const narrowed = computed(() => !!(f.class_name || f.class_ids.length || f.group_id || f.shift_id || f.student_ids.length || f.search))

let searchTimer = null
const typed = () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => run(), 350) }

// ---- the students: any number of them --------------------------------------------
const picked = ref([...props.options.students])
const query = ref('')
const found = ref([])
let timer = null
const find = () => {
    clearTimeout(timer)
    timer = setTimeout(async () => { found.value = query.value.trim() ? (await window.axios.get(route('attendance.reports.students'), { params: { q: query.value, year: f.year } })).data : [] }, 300)
}
const choose = (s) => {
    query.value = ''; found.value = []
    if (f.student_ids.includes(s.id)) return
    picked.value.push(s); f.student_ids.push(s.id); run()
}
const drop = (id) => { picked.value = picked.value.filter((s) => s.id !== id); f.student_ids = f.student_ids.filter((x) => x !== id); run() }
onBeforeUnmount(() => { clearTimeout(timer); clearTimeout(searchTimer) })

// ---- downloads -------------------------------------------------------------------
// the screen's filters as the server last used them
const shownParams = computed(() => { const { page: _p, per_page: _s, ...rest } = params(); return rest })
const choices = computed(() => [
    { key: 'view', label: `${t('ui.current_view')}: ${props.report.title}`, params: {} },
    ...(['students', 'detail'].filter((k) => k !== f.type).map((k) => ({ key: k, label: t(k === 'students' ? 'ui.summary_students' : 'ui.detail_students'), params: { type: k, search: '', sort: '' } }))),
])
const rowParams = (id) => ({ ...shownParams.value, type: 'student', student_ids: [id], search: '', sort: '' })
const openStudent = (id) => { f.student_ids = [id]; picked.value = props.report.rows.filter((r) => r.student_id === id).slice(0, 1).map((r) => ({ id, student_name: r.name, roll_number: r.roll })); typeChanged('student') }
const withActions = computed(() => props.report.rows.some((r) => r.student_id))

const cards = computed(() => [
    ['working_days', CalendarDaysIcon, 'brand'], ['students', UsersIcon, 'brand'], ['sessions', ClipboardDocumentListIcon, 'slate'], ['present', CheckCircleIcon, 'green'],
    ['absent', XCircleIcon, 'red'], ['late', ClockIcon, 'amber'], ['leave', HomeIcon, 'slate'], ['percent', ChartPieIcon, 'brand'],
])
const card = (k) => (props.report.cards[k] === null ? '—' : `${n(props.report.cards[k])}${k === 'percent' ? '%' : ''}`)
</script>

<template>
    <Shell :title="t('reports_title')" :subtitle="t('reports_sub')">
        <template #actions><DownloadMenu :params="shownParams" :choices="choices" primary /></template>

        <div class="grid gap-4 lg:grid-cols-[15rem_minmax(0,1fr)]">
            <!-- the reports -->
            <aside>
                <label class="block lg:hidden"><span class="field-label">{{ t('report_type') }}</span>
                    <select class="field font-semibold" :value="f.type" @change="typeChanged($event.target.value)"><optgroup v-for="x in groups" :key="x.g" :label="t(`report_group.${x.g}`)"><option v-for="k in x.list" :key="k" :value="k">{{ t(`report.${k}`) }}</option></optgroup></select></label>
                <nav class="panel hidden !rounded-xl p-2 lg:block" :aria-label="t('ui.reports_menu')">
                    <div v-for="x in groups" :key="x.g" class="mb-2 last:mb-0">
                        <p class="px-2 py-1 text-[0.6875rem] font-semibold uppercase tracking-wider text-slate-400">{{ t(`report_group.${x.g}`) }}</p>
                        <button v-for="k in x.list" :key="k" type="button" class="block w-full rounded-md px-2 py-1.5 text-left text-sm" :aria-current="type === k ? 'page' : undefined"
                                :class="type === k ? 'bg-brand-700 font-semibold text-white dark:bg-brand-600' : 'text-slate-600 hover:bg-brand-50 hover:text-brand-800 dark:text-slate-300 dark:hover:bg-slate-800'" @click="typeChanged(k)">{{ t(`report.${k}`) }}</button>
                    </div>
                </nav>
            </aside>

            <div class="min-w-0">
                <form class="panel mb-4 space-y-3 !rounded-xl p-4" @submit.prevent="run()">
                    <PeriodFilter :period="f.period" :date="f.date" :from="f.from" :to="f.to" :year="f.year" :years="years" :parts="options.parts" @change="periodChanged" />
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <label><span class="field-label">{{ t('class') }}</span><select v-model="f.class_name" class="field" @change="classChanged"><option value="">{{ t('all_classes') }}</option><option v-for="c in classNames" :key="c" :value="c">{{ c }}</option></select></label>
                        <MultiPick :model-value="f.class_ids" :options="sections" :label="t('ui.sections')" :all="t('ui.all_sections')" @change="sectionsChanged" />
                        <label v-if="options.groups.length"><span class="field-label">{{ t('group') }}</span><select v-model="f.group_id" class="field" @change="run()"><option value="">{{ t('all') }}</option><option v-for="g in options.groups" :key="g.id" :value="g.id">{{ g.name }}</option></select></label>
                        <label v-if="options.shifts.length"><span class="field-label">{{ t('shift') }}</span><select v-model="f.shift_id" class="field" @change="run()"><option value="">{{ t('all') }}</option><option v-for="s in options.shifts" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
                        <label v-if="needs('subject') && options.subjects.length"><span class="field-label">{{ t('subject') }}</span><select v-model="f.subject_id" class="field" @change="run()"><option value="">{{ t('all') }}</option><option v-for="s in options.subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
                        <label v-if="needs('period') && options.periods.length"><span class="field-label">{{ t('period_name') }}</span><select v-model="f.period_id" class="field" @change="run()"><option value="">{{ t('all') }}</option><option v-for="p in options.periods" :key="p.id" :value="p.id">{{ p.name }}</option></select></label>
                        <label v-if="needs('status')"><span class="field-label">{{ t('status_filter') }}</span><select v-model="f.status" class="field" @change="run()"><option v-for="s in STATUSES" :key="s" :value="s">{{ t(`status.${s}`) }}</option></select></label>
                    </div>
                    <div class="relative">
                        <span class="field-label">{{ t('ui.students_pick') }}</span>
                        <input v-model="query" type="search" class="field sm:!w-96" :placeholder="t('find_student')" :aria-label="t('student')" @input="find" @keydown.enter.prevent>
                        <ul v-if="found.length" class="panel absolute z-30 mt-1 max-h-56 w-full overflow-y-auto shadow-lg sm:w-96"><li v-for="s in found" :key="s.id"><button type="button" class="block w-full px-3 py-1.5 text-left text-sm hover:bg-brand-50 dark:hover:bg-slate-800" @click="choose(s)">{{ s.student_name }} <span class="text-slate-500">· {{ s.class }} · {{ t('col.roll') }} {{ s.roll_number }} · {{ s.student_id }}</span></button></li></ul>
                        <div v-if="picked.length" class="mt-2 flex flex-wrap gap-1.5">
                            <span v-for="s in picked" :key="s.id" class="badge gap-1 bg-brand-100 text-brand-900 dark:bg-brand-500/20 dark:text-brand-200">{{ s.student_name }}<button type="button" :aria-label="`${t('remove')} ${s.student_name}`" @click="drop(s.id)">×</button></span>
                        </div>
                    </div>
                    <button v-if="narrowed" type="button" class="btn !h-8" @click="clear">{{ t('ui.clear') }}</button>
                </form>

                <div class="mb-2 flex flex-wrap items-baseline gap-x-3">
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ report.title }}</h2>
                    <span class="text-sm text-slate-500 dark:text-slate-400">{{ report.range.label }} · {{ day(report.range.from, mode) }}<template v-if="report.range.to !== report.range.from"> – {{ day(report.range.to, mode) }}</template></span>
                </div>
                <div class="mb-3 grid grid-cols-2 gap-2 md:grid-cols-4">
                    <StatCard v-for="c in cards" :key="c[0]" :label="t(`card.${c[0]}`)" :value="card(c[0])" :icon="c[1]" :tone="c[2]" />
                </div>
                <p v-if="['low', 'low_subjects'].includes(type)" class="mb-2 text-xs text-slate-500">{{ t('threshold_note', { n: n(options.threshold) }) }}</p>
                <p v-if="report.note" class="mb-3 rounded-lg border border-orange-300 bg-orange-50 px-3 py-2 text-xs text-orange-950 dark:border-orange-500/40 dark:bg-orange-500/10 dark:text-orange-200">{{ report.note }}</p>

                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <input v-model="f.search" type="search" class="field !w-full sm:!w-64" :placeholder="t('search')" :aria-label="t('search')" @input="typed">
                    <span class="text-xs text-slate-500">{{ t('results', { n: n(pagination.total) }) }}</span>
                </div>
                <Empty v-if="type === 'student' && f.student_ids.length !== 1" :text="t('pick_student')" />
                <Empty v-else-if="!report.rows.length" :text="t('no_data')" />
                <div v-else class="panel overflow-x-auto !rounded-xl">
                    <table class="data-table">
                        <thead><tr>
                            <th v-for="c in report.columns" :key="c.key" :class="['num', 'pct'].includes(c.type) && 'text-right'" :aria-sort="filters.sort === c.key ? (filters.dir === 'desc' ? 'descending' : 'ascending') : undefined">
                                <button type="button" class="font-semibold uppercase hover:text-brand-700 dark:hover:text-brand-300" @click="sortBy(c.key)">{{ c.label }} <span v-if="filters.sort === c.key" aria-hidden="true">{{ filters.dir === 'desc' ? '↓' : '↑' }}</span></button></th>
                            <th v-if="withActions" class="text-right">{{ t('ui.actions') }}</th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="(r, i) in report.rows" :key="i">
                                <td v-for="c in report.columns" :key="c.key" :class="['num', 'pct'].includes(c.type) && 'text-right tabular-nums'">
                                    <template v-if="c.type === 'date'"><span class="whitespace-nowrap">{{ day(r[c.key], mode) }}</span></template>
                                    <span v-else-if="c.type === 'status'" class="badge" :class="SOFT[r[c.key]]">{{ t(`status.${r[c.key]}`) }}</span>
                                    <template v-else-if="c.type === 'pct'">
                                        <template v-if="r[c.key] === null">—</template>
                                        <span v-else class="inline-flex items-center justify-end gap-2">
                                            <span class="hidden h-1.5 w-16 overflow-hidden rounded-full bg-slate-100 sm:block dark:bg-slate-800"><span class="block h-full" :class="bar(r[c.key], options.threshold)" :style="{ width: `${r[c.key]}%` }" /></span>
                                            <b :class="rate(r[c.key], options.threshold)">{{ n(r[c.key]) }}%</b>
                                        </span>
                                    </template>
                                    <template v-else-if="c.type === 'num' || c.key === 'roll'">{{ n(r[c.key]) }}</template>
                                    <template v-else>{{ r[c.key] }}</template>
                                </td>
                                <td v-if="withActions" class="whitespace-nowrap text-right">
                                    <span v-if="r.student_id" class="inline-flex gap-1"><button type="button" class="btn !h-8" @click="openStudent(r.student_id)">{{ t('ui.view') }}</button><DownloadMenu :params="rowParams(r.student_id)" :title="`${t('ui.download')} · ${r.name}`" compact /></span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Pagination :page="pagination.page" :pages="pagination.pages" :total="pagination.total" :per-page="pagination.per_page"
                            @go="(p) => run({ page: p })" @size="(s) => { f.per_page = s; run() }" />
            </div>
        </div>
    </Shell>
</template>
