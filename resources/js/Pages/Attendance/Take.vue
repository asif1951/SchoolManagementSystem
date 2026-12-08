<script setup>
import Shell from '@/Components/Attendance/Shell.vue'
import Dialog from '@/Components/Attendance/Dialog.vue'
import StatCard from '@/Components/Attendance/StatCard.vue'
import Empty from '@/Components/Attendance/Empty.vue'
import Pagination from '@/Components/Attendance/Pagination.vue'
import CalendarStrip from '@/Components/Calendar/CalendarStrip.vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useT } from '@/composables/useT'
import { ICONS, ON, SOFT, STATE, STATUSES, clean, day, num, rate, stamp, useCalendarMode, useCan } from '@/lib/attendance'
import { AcademicCapIcon, ArrowLeftIcon, ChartPieIcon, CheckCircleIcon, ClockIcon, MagnifyingGlassIcon, PrinterIcon } from '@heroicons/vue/24/outline'

const props = defineProps({
    year: String, years: Array, date: String, classes: Array, overview: { type: Object, default: null }, pagination: { type: Object, default: null }, filters: Object,
    classInfo: { type: Object, default: null }, sheet: { type: Object, default: null }, conflicts: { type: Array, default: () => [] }, defaultStatus: String,
})
const t = useT('attendance')
const page = usePage()
const mode = useCalendarMode()
const can = useCan()
const n = (v) => num(v, page.props.locale)

// ---- choosing -------------------------------------------------------------
const go = (params, keep = false) => router.get(route('attendance.index'), clean(params), { preserveScroll: true, preserveState: keep })
const pickDate = (d) => d && go(props.classInfo ? { class: props.classInfo.id, date: d } : { date: d })
const pickYear = (y) => go({ year: y, date: y === props.date.slice(0, 4) ? props.date : `${y}-12-31` })
const open = (id) => go({ class: id, date: props.date })
const openPeriod = (p) => go({ class: props.classInfo.id, date: props.date, period: p })

// the class list is searched, narrowed and paged on the server
const find = ref(props.filters.search)
const perPage = ref(props.pagination?.per_page ?? 24)
const list = (extra = {}) => go({ date: props.date, search: find.value, state: props.filters.state, per_page: perPage.value, page: 1, ...extra }, true)
let timer = null
const typed = () => { clearTimeout(timer); timer = setTimeout(() => list(), 350) }
const states = computed(() => ['pending', 'partial', 'taken', 'closed', 'none'].filter((s) => props.overview?.states[s]))

// ---- marking --------------------------------------------------------------
const marks = reactive({})
const remarks = reactive({})
const dirty = ref(false)
const reset = () => {
    Object.keys(marks).forEach((k) => delete marks[k]); Object.keys(remarks).forEach((k) => delete remarks[k])
    for (const s of props.sheet?.students ?? []) { marks[s.id] = s.status; remarks[s.id] = s.remark ?? '' }
    dirty.value = false
}
watch(() => props.sheet, reset, { immediate: true })

const editable = computed(() => !!props.sheet?.can.save)
const submitted = computed(() => !!props.sheet?.session)
const search = ref('')
const shown = computed(() => {
    const q = search.value.trim().toLowerCase()
    return (props.sheet?.students ?? []).filter((s) => !q || s.name.toLowerCase().includes(q) || String(s.roll ?? '') === q || String(s.code ?? '').includes(q))
})
const counts = computed(() => {
    const c = { total: props.sheet?.students.length ?? 0, present: 0, absent: 0, late: 0, leave: 0, unmarked: 0 }
    for (const s of props.sheet?.students ?? []) marks[s.id] ? c[marks[s.id]]++ : c.unmarked++
    return c
})
const choices = (s) => STATUSES.filter((k) => props.sheet.statuses.includes(k) || marks[s.id] === k || (k === 'leave' && s.leave))
const set = (id, status) => { if (!editable.value) return; marks[id] = status; dirty.value = true }
// students on approved leave stay on leave
const allPresent = () => { for (const s of props.sheet.students) if (!s.leave) marks[s.id] = 'present'; dirty.value = true }

const confirming = ref(false)
const saving = ref(false)
const submit = () => {
    saving.value = true
    dirty.value = false
    router.post(route('attendance.store'), {
        class_id: props.classInfo.id, date: props.date, period_id: props.sheet.period?.period_id ?? null, revision: props.sheet.session?.revision ?? null,
        entries: props.sheet.students.map((s) => ({ student_id: s.id, status: marks[s.id], remark: remarks[s.id] || null })),
    }, { preserveScroll: true, onError: () => { dirty.value = true }, onFinish: () => { saving.value = false; confirming.value = false } })
}

// marks that were not submitted are not lost by a stray tap
const stop = router.on('before', (e) => { if (dirty.value && e.detail.visit.method === 'get' && !window.confirm(t('unsaved_leave'))) e.preventDefault(); else if (e.detail.visit.method === 'get') dirty.value = false })
const warn = (e) => { if (dirty.value) { e.preventDefault(); e.returnValue = '' } }
onMounted(() => window.addEventListener('beforeunload', warn))
onBeforeUnmount(() => { clearTimeout(timer); stop(); window.removeEventListener('beforeunload', warn) })

const printUrl = (type) => route('attendance.print.sheet', { type, class: props.classInfo.id, date: props.date, period: props.sheet?.period?.period_id, cal: mode.value })
const initials = (name) => String(name).trim().split(/\s+/).slice(0, 2).map((w) => [...w][0]).join('').toUpperCase()
const progress = (c) => (c.status.due ? Math.min(100, Math.round((c.status.done / c.status.due) * 100)) : 0)
</script>

<template>
    <Shell :title="classInfo ? `${t('take_title')} · ${classInfo.label}` : t('take_title')" :subtitle="classInfo ? day(date, mode) : t('take_sub')">
        <template #actions>
            <select v-if="!classInfo" class="field !w-auto" :value="year" :aria-label="t('year')" @change="pickYear($event.target.value)"><option v-for="y in years" :key="y" :value="y">{{ n(y) }}</option></select>
            <input type="date" class="field !w-auto" :value="date" :aria-label="t('date')" @change="pickDate($event.target.value)">
        </template>

        <!-- the classes -->
        <template v-if="!classInfo">
            <CalendarStrip today-only />

            <div v-if="overview" class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <StatCard :label="t('overview.classes')" :value="n(overview.classes)" :hint="day(date, mode)" :icon="AcademicCapIcon" />
                <StatCard :label="t('overview.done')" :value="n(overview.states.taken ?? 0)" :icon="CheckCircleIcon" tone="green" />
                <StatCard :label="t('overview.pending')" :value="n((overview.states.pending ?? 0) + (overview.states.partial ?? 0))" :icon="ClockIcon" tone="amber" />
                <StatCard :label="t('overview.rate')" :value="overview.totals.percent === null ? '—' : `${n(overview.totals.percent)}%`"
                          :hint="`${t('status.present')} ${n(overview.totals.present)} · ${t('status.absent')} ${n(overview.totals.absent)} · ${t('status.late')} ${n(overview.totals.late)}`" :icon="ChartPieIcon" />
            </div>

            <div class="panel mb-4 flex flex-wrap items-center gap-2 !rounded-xl p-2">
                <div class="relative w-full sm:w-72">
                    <MagnifyingGlassIcon class="pointer-events-none absolute left-2.5 top-2.5 h-4 w-4 text-slate-400" aria-hidden="true" />
                    <input v-model="find" type="search" class="field !pl-8" :placeholder="t('ui.search_class')" :aria-label="t('ui.search_class')" @input="typed">
                </div>
                <div class="flex flex-wrap gap-1" role="group">
                    <button type="button" class="btn !h-8" :class="!filters.state && 'btn-primary'" @click="list({ state: '' })">{{ t('ui.all_states') }}</button>
                    <button v-for="s in states" :key="s" type="button" class="btn !h-8" :class="filters.state === s && 'btn-primary'" @click="list({ state: s })">{{ t(`state.${s}`) }} <span class="opacity-70">{{ n(overview.states[s]) }}</span></button>
                </div>
            </div>

            <Empty v-if="!classes.length" :text="overview?.classes ? t('no_data') : t('no_classes')" />
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="c in classes" :key="c.id">
                    <button type="button" class="panel group h-full w-full !rounded-xl p-4 text-left transition hover:!border-brand-500 hover:shadow-md" @click="open(c.id)">
                        <span class="flex items-start justify-between gap-2">
                            <span class="min-w-0">
                                <span class="block truncate text-base font-semibold text-slate-900 group-hover:text-brand-800 dark:text-white dark:group-hover:text-brand-300">{{ c.label }}</span>
                                <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ c.teacher || '—' }}</span>
                            </span>
                            <span class="badge shrink-0" :class="STATE[c.status.state]">{{ t(`state.${c.status.state}`) }}</span>
                        </span>
                        <span class="mt-3 block h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><span class="block h-full rounded-full" :class="c.status.state === 'taken' ? 'bg-emerald-500' : 'bg-amber-500'" :style="{ width: `${progress(c)}%` }" /></span>
                        <span class="mt-2 flex justify-between gap-2 text-xs text-slate-500 dark:text-slate-400">
                            <span class="truncate">{{ t(`mode.${c.status.mode}`) }}<template v-if="c.status.reason && !c.status.working"> · {{ c.status.reason }}</template></span>
                            <span class="shrink-0 tabular-nums">{{ n(c.status.done) }}/{{ n(c.status.due) }}</span>
                        </span>
                    </button>
                </li>
            </ul>
            <Pagination v-if="pagination && pagination.total > 10" :page="pagination.page" :pages="pagination.pages" :total="pagination.total" :per-page="pagination.per_page" :sizes="[24, 50, 100]"
                        @go="(p) => list({ page: p })" @size="(s) => { perPage = s; list() }" />

            <section v-if="conflicts.length" class="mt-6 rounded-xl border border-orange-300 bg-orange-50 p-4 text-sm text-orange-950 dark:border-orange-500/40 dark:bg-orange-500/10 dark:text-orange-200">
                <h2 class="font-semibold">{{ t('conflicts_title') }}</h2>
                <p class="mb-2 text-xs">{{ t('conflicts_text') }}</p>
                <ul class="space-y-1">
                    <li v-for="c in conflicts" :key="c.session_id"><Link class="underline" :href="route('attendance.index', { class: c.class_id, date: c.date })">{{ day(c.date, mode) }}</Link> · {{ c.class }} {{ c.period }} · {{ c.reason }}</li>
                </ul>
            </section>
        </template>

        <!-- one class -->
        <template v-else-if="sheet">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <Link class="btn" :href="route('attendance.index', { date })"><ArrowLeftIcon class="h-4 w-4" aria-hidden="true" />{{ t('back_to_classes') }}</Link>
                <span class="badge bg-brand-100 text-brand-900 dark:bg-brand-500/20 dark:text-brand-200">{{ t(`mode.${sheet.mode}`) }}</span>
                <span class="flex-1" />
                <template v-if="can('attendance.print')">
                    <a v-if="sheet.mode === 'daily'" class="btn" :href="printUrl('daily')" target="_blank" rel="noopener"><PrinterIcon class="h-4 w-4" aria-hidden="true" />{{ t('print_daily') }}</a>
                    <template v-else>
                        <a v-if="sheet.period" class="btn" :href="printUrl('period')" target="_blank" rel="noopener"><PrinterIcon class="h-4 w-4" aria-hidden="true" />{{ t('print_period') }}</a>
                        <a class="btn" :href="printUrl('fullday')" target="_blank" rel="noopener"><PrinterIcon class="h-4 w-4" aria-hidden="true" />{{ t('print_fullday') }}</a>
                    </template>
                </template>
            </div>

            <p v-if="!sheet.day.working" class="mb-3 rounded-xl border border-rose-300 bg-rose-50 px-4 py-2.5 text-sm font-medium text-rose-900 dark:border-rose-500/40 dark:bg-rose-500/10 dark:text-rose-200" role="status">
                {{ t('closed_note', { reason: sheet.day.reason }) }} <span v-if="editable" class="block font-normal">{{ t('override_note') }}</span>
            </p>

            <section v-if="sheet.mode === 'period'" class="mb-4">
                <h2 class="mb-2 text-sm font-semibold">{{ t('periods_title') }}</h2>
                <Empty v-if="!sheet.periods.length" :text="t('no_periods')" />
                <ul class="flex gap-2 overflow-x-auto pb-1">
                    <li v-for="p in sheet.periods" :key="p.period_id" class="shrink-0">
                        <button type="button" class="panel h-full w-48 !rounded-xl p-3 text-left text-sm" :class="sheet.period?.period_id === p.period_id ? '!border-brand-600 ring-2 ring-brand-200 dark:!border-brand-400 dark:ring-brand-500/30' : 'hover:!border-brand-400'" :aria-pressed="sheet.period?.period_id === p.period_id" @click="openPeriod(p.period_id)">
                            <span class="flex justify-between gap-1 text-xs text-slate-500 dark:text-slate-400"><span>{{ p.period_name }}</span><span>{{ n(p.starts_at) }}–{{ n(p.ends_at) }}</span></span>
                            <span class="block truncate font-semibold text-slate-900 dark:text-white">{{ p.subject_name }}</span>
                            <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ p.teacher_name || '—' }}<b v-if="p.mine" class="ml-1 text-brand-700 dark:text-brand-300">· {{ t('mine') }}</b></span>
                            <span class="badge mt-1.5" :class="STATE[p.state]">{{ t(`state.${p.state}`) }}</span>
                        </button>
                    </li>
                </ul>
                <p v-if="sheet.periods.length && !sheet.period" class="mt-2 text-sm text-slate-500">{{ t('choose_period') }}</p>
            </section>

            <template v-if="sheet.mode === 'daily' || sheet.period">
                <div v-if="submitted" class="mb-3 rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-900 dark:border-emerald-500/40 dark:bg-emerald-500/10 dark:text-emerald-200" role="status">
                    <b>✓ {{ t('already_done') }}</b>
                    <span class="block text-xs">
                        <template v-if="sheet.session.source === 'legacy'">{{ t('from_old_system') }} · </template>
                        {{ t('submitted_by', { name: sheet.session.taken_by || '—', at: stamp(sheet.session.submitted_at, page.props.locale) }) }}
                        <template v-if="sheet.session.updated_by"> · {{ t('updated_by', { name: sheet.session.updated_by, at: stamp(sheet.session.updated_at, page.props.locale) }) }}</template>
                        <template v-if="sheet.session.late"> · {{ t('late_submitted') }}</template>
                        <template v-if="sheet.session.substitute"> · {{ t('substitute') }}</template>
                    </span>
                </div>
                <p v-if="!editable && sheet.can.reason" class="panel mb-3 !rounded-xl px-4 py-2.5 text-sm">{{ t('view_only') }}: {{ sheet.can.reason }}</p>

                <Empty v-if="!sheet.students.length" :text="t('empty_students')" />
                <template v-else>
                    <div class="panel !rounded-xl">
                        <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-3 dark:border-slate-800">
                            <div class="relative w-full sm:w-72">
                                <MagnifyingGlassIcon class="pointer-events-none absolute left-2.5 top-2.5 h-4 w-4 text-slate-400" aria-hidden="true" />
                                <input v-model="search" type="search" class="field !pl-8" :placeholder="t('search_student')" :aria-label="t('search_student')">
                            </div>
                            <span class="flex-1" />
                            <span class="text-xs text-slate-500 dark:text-slate-400">{{ t('ui.marked', { n: n(counts.total - counts.unmarked), all: n(counts.total) }) }}</span>
                            <button v-if="editable" type="button" class="btn btn-primary" @click="allPresent">✓ {{ t('mark_all_present') }}</button>
                        </div>
                        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                            <li v-for="s in shown" :key="s.id" class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-2.5 hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                <span class="w-8 shrink-0 text-center text-sm font-semibold tabular-nums text-slate-400">{{ s.roll ? n(s.roll) : '—' }}</span>
                                <span class="hidden h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-bold sm:flex" :class="marks[s.id] ? SOFT[marks[s.id]] : 'bg-brand-50 text-brand-700 dark:bg-brand-500/15 dark:text-brand-300'" aria-hidden="true">{{ initials(s.name) }}</span>
                                <span class="min-w-0 flex-1 basis-40">
                                    <span class="block truncate text-sm font-medium text-slate-900 dark:text-white">{{ s.name }}</span>
                                    <span v-if="s.leave" class="block text-xs text-orange-700 dark:text-orange-300">{{ t('on_leave', { type: s.leave }) }}</span>
                                </span>
                                <input v-if="editable || remarks[s.id]" v-model="remarks[s.id]" type="text" maxlength="255" class="field !h-9 !w-full text-xs sm:!w-44" :placeholder="t('remark_add')" :aria-label="`${t('remark_add')}: ${s.name}`" :disabled="!editable" @input="dirty = true">
                                <span class="flex w-full gap-1 sm:w-auto" role="radiogroup" :aria-label="s.name">
                                    <button v-for="k in choices(s)" :key="k" type="button" role="radio" :aria-checked="marks[s.id] === k" :disabled="!editable" :title="t(`status.${k}`)"
                                            class="flex h-10 min-w-[3rem] flex-1 items-center justify-center gap-1 rounded-lg border px-2.5 text-sm font-semibold transition-colors disabled:cursor-default sm:flex-none"
                                            :class="marks[s.id] === k ? ON[k] : 'border-slate-200 text-slate-500 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800'" @click="set(s.id, k)">
                                        <span aria-hidden="true">{{ ICONS[k] }}</span><span class="hidden md:inline">{{ t(`status.${k}`) }}</span><span class="md:hidden">{{ t(`short.${k}`) }}</span>
                                    </button>
                                </span>
                            </li>
                        </ul>
                    </div>

                    <div class="panel sticky bottom-2 z-20 mt-3 flex flex-wrap items-center gap-2 !rounded-xl p-3 shadow-lg">
                        <span class="badge bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-100">{{ t('total') }} {{ n(counts.total) }}</span>
                        <span v-for="k in STATUSES" :key="k" class="badge" :class="SOFT[k]">{{ ICONS[k] }} {{ t(`status.${k}`) }} {{ n(counts[k]) }}</span>
                        <span v-if="counts.unmarked" class="badge bg-orange-200 text-orange-950" :title="t('ui.unmarked_help')">{{ t('unmarked') }} {{ n(counts.unmarked) }}</span>
                        <span class="text-sm font-bold tabular-nums" :class="rate(counts.total ? ((counts.present + counts.late) / counts.total) * 100 : null)">{{ counts.total ? n(Math.round(((counts.present + counts.late) / counts.total) * 100)) : '—' }}%</span>
                        <span class="flex-1" />
                        <button v-if="editable" type="button" class="btn btn-primary !h-11 w-full !px-6 sm:w-auto" :disabled="saving || counts.unmarked > 0 || (submitted && !dirty)" @click="confirming = true">{{ submitted ? t('update') : t('submit') }}</button>
                    </div>
                </template>

                <details v-if="sheet.session?.history.length" class="panel mt-4 !rounded-xl p-3 text-sm">
                    <summary class="cursor-pointer font-semibold">{{ t('history') }}</summary>
                    <ul class="mt-2 space-y-1 text-xs">
                        <li v-for="(h, i) in sheet.session.history" :key="i">{{ stamp(h.at, page.props.locale) }} · {{ h.by || '—' }} · {{ t(`event.${h.event}`) }}
                            <span v-for="c in h.changes?.changes ?? []" :key="c.student" class="block pl-4 text-slate-500">{{ sheet.students.find((s) => s.id === c.student)?.name ?? c.student }}: {{ t(`status.${c.from}`) }} → {{ t(`status.${c.to}`) }}</span>
                        </li>
                    </ul>
                </details>
            </template>
        </template>

        <Dialog v-if="confirming" :title="submitted ? t('confirm_update_title') : t('confirm_submit_title')" @close="confirming = false">
            <p>{{ classInfo.label }} · {{ day(date, mode) }}<template v-if="sheet.period"> · {{ sheet.period.period_name }} {{ sheet.period.subject_name }}</template></p>
            <p class="mt-1">{{ t('confirm_submit_text', { n: n(counts.total) }) }}</p>
            <div class="mt-3 flex flex-wrap gap-2"><span v-for="k in STATUSES" :key="k" class="badge" :class="SOFT[k]">{{ t(`status.${k}`) }} {{ n(counts[k]) }}</span></div>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" class="btn" @click="confirming = false">{{ t('cancel') }}</button>
                <button type="button" class="btn btn-primary" :disabled="saving" @click="submit">{{ t('confirm') }}</button>
            </div>
        </Dialog>
    </Shell>
</template>
