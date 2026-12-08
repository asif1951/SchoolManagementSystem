<script setup>
import Shell from '@/Components/Attendance/Shell.vue'
import Empty from '@/Components/Attendance/Empty.vue'
import Pagination from '@/Components/Attendance/Pagination.vue'
import DownloadMenu from '@/Components/Attendance/DownloadMenu.vue'
import { router, usePage } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, reactive } from 'vue'
import { useT } from '@/composables/useT'
import { SOFT, STATUSES, clean, day, num, rate, useCalendarMode, useCan } from '@/lib/attendance'
import { PrinterIcon } from '@heroicons/vue/24/outline'

const props = defineProps({
    year: String, years: Array, classes: Array, month: String, filters: Object, register: { type: Object, default: null },
    pagination: { type: Object, default: null }, threshold: Number, canExport: Boolean,
})
const t = useT('attendance')
const page = usePage()
const mode = useCalendarMode()
const can = useCan()
const n = (v) => num(v, page.props.locale)
const f = reactive({ year: props.year, month: props.month, ...props.filters, per_page: props.pagination?.per_page ?? 50 })
const yearly = computed(() => props.filters.view === 'year')

const params = (extra = {}) => clean({ ...f, ...extra })
const apply = (extra = {}) => router.get(route('attendance.register'), params(extra), { preserveState: true, preserveScroll: true })
const yearChanged = () => { f.class = ''; f.month = `${f.year}-01`; f.from = ''; f.to = ''; apply() }
const monthChanged = () => { if (!f.month) return; f.year = f.month.slice(0, 4); f.from = ''; f.to = ''; apply() }
const setView = (v) => { f.view = v; f.from = ''; f.to = ''; apply() }
let timer = null
const typed = () => { clearTimeout(timer); timer = setTimeout(apply, 350) }
onBeforeUnmount(() => clearTimeout(timer))

const offLetter = (d) => t(`short.${d.type === 'weekly' ? 'weekly' : d.type === 'closure' ? 'closure' : 'holiday'}`)
const monthName = (m) => new Date(2000, m - 1, 1).toLocaleString(page.props.locale === 'bn' ? 'bn-BD' : 'en-GB', { month: 'short' })

// what is on screen, as report filters
const range = computed(() => (yearly.value ? { year: props.year, period: 'year' }
    : (props.filters.from || props.filters.to)
        ? { year: props.year, period: 'custom', from: props.register?.from, to: props.register?.to }
        : { year: props.year, period: 'month', date: `${props.month}-01` }))
const download = computed(() => ({ ...range.value, class_id: props.filters.class }))
const choices = computed(() => [
    { key: 'students', label: t('ui.summary_students'), params: { type: 'students' } },
    { key: 'detail', label: t('ui.detail_students'), params: { type: 'detail' } },
])
const mine = (id) => ({ ...range.value, type: 'student', class_id: props.filters.class, student_ids: [id] })
</script>

<template>
    <Shell :title="t('register_title')" :subtitle="t('register_sub')">
        <template #actions>
            <a v-if="register && !yearly && can('attendance.print')" class="btn" target="_blank" rel="noopener" :href="route('attendance.print.register', params({ cal: mode }))"><PrinterIcon class="h-4 w-4" aria-hidden="true" />{{ t('print_register') }}</a>
            <DownloadMenu v-if="register && canExport" :params="download" :choices="choices" primary />
        </template>

        <form class="panel mb-4 flex flex-wrap items-end gap-3 !rounded-xl p-4" @submit.prevent>
            <div class="flex gap-0.5 rounded-lg bg-slate-100 p-0.5 dark:bg-slate-800" role="group">
                <button v-for="v in ['month', 'year']" :key="v" type="button" class="h-8 rounded-md px-3 text-sm font-medium" :aria-pressed="filters.view === v"
                        :class="filters.view === v ? 'bg-white text-brand-800 shadow-sm dark:bg-slate-950 dark:text-brand-300' : 'text-slate-600 dark:text-slate-400'" @click="setView(v)">{{ t(`ui.${v}_view`) }}</button>
            </div>
            <label class="min-w-[12rem] flex-1 sm:flex-none"><span class="field-label">{{ t('class') }}</span><select v-model="f.class" class="field" @change="apply()"><option value="" disabled>{{ t('choose_class') }}</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option></select></label>
            <label><span class="field-label">{{ t('year') }}</span><select v-model="f.year" class="field !w-auto" @change="yearChanged"><option v-for="y in years" :key="y" :value="y">{{ n(y) }}</option></select></label>
            <template v-if="!yearly">
                <label><span class="field-label">{{ t('month') }}</span><input v-model="f.month" type="month" class="field !w-auto" @change="monthChanged"></label>
                <label><span class="field-label">{{ t('from') }}</span><input v-model="f.from" type="date" class="field !w-auto" :min="`${month}-01`" :max="`${month}-31`" @change="apply()"></label>
                <label><span class="field-label">{{ t('to') }}</span><input v-model="f.to" type="date" class="field !w-auto" :min="`${month}-01`" :max="`${month}-31`" @change="apply()"></label>
            </template>
            <label v-if="filters.class" class="min-w-[14rem] flex-1"><span class="field-label">{{ t('search') }}</span><input v-model="f.search" type="search" class="field" :placeholder="t('search_student')" @input="typed"></label>
        </form>

        <Empty v-if="!register" :text="t('choose_class_first')" />
        <template v-else>
            <p class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                <span>{{ day(register.from, mode) }} – {{ day(register.to, mode) }}</span>
                <span class="badge bg-brand-100 text-brand-900 dark:bg-brand-500/20 dark:text-brand-200">{{ t('working_days') }}: {{ n(register.working_days) }}</span>
            </p>
            <Empty v-if="!register.students.length" :text="t('no_data')" />
            <div v-else class="panel max-h-[70vh] overflow-auto !rounded-xl">
                <table class="plain w-full border-collapse text-xs">
                    <thead class="sticky top-0 z-10 bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        <tr>
                            <th class="sticky left-0 z-20 min-w-[12rem] bg-slate-100 px-3 py-2.5 text-left dark:bg-slate-800">{{ t('col.roll') }} · {{ t('col.name') }}</th>
                            <template v-if="yearly"><th v-for="m in register.months" :key="m" class="min-w-[3.25rem] px-1 text-center">{{ monthName(m) }}</th></template>
                            <template v-else><th v-for="d in register.days" :key="d.date" class="min-w-[1.9rem] px-0.5 text-center" :class="!d.working && 'text-rose-400'" :title="`${day(d.date, mode)} ${d.reason ?? ''}`">{{ n(d.day) }}</th></template>
                            <th v-for="k in STATUSES" :key="k" class="px-1.5 text-center">{{ t(`short.${k}`) }}</th><th class="px-2 text-right">%</th>
                            <th v-if="canExport" class="px-2" />
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="s in register.students" :key="s.id" class="border-t border-slate-100 dark:border-slate-800">
                            <th class="sticky left-0 max-w-[15rem] truncate bg-white px-3 py-1.5 text-left font-medium text-slate-800 dark:bg-slate-900 dark:text-slate-100"><span class="mr-2 tabular-nums text-slate-400">{{ s.roll ? n(s.roll) : '—' }}</span>{{ s.name }}</th>
                            <template v-if="yearly">
                                <td v-for="m in register.months" :key="m" class="px-1 text-center tabular-nums">
                                    <span v-if="s.cells[m]" class="font-semibold" :class="rate(s.cells[m].percent, threshold)" :title="`${n(s.cells[m].attended)}/${n(s.cells[m].total)}`">{{ n(Math.round(s.cells[m].percent)) }}%</span>
                                    <span v-else class="text-slate-300 dark:text-slate-700">·</span>
                                </td>
                            </template>
                            <template v-else>
                                <td v-for="d in register.days" :key="d.date" class="px-0.5 text-center" :class="!d.working && 'bg-slate-50 dark:bg-slate-800/50'">
                                    <span v-if="s.cells[d.date]" class="inline-block min-w-[1.5rem] rounded-md px-0.5 py-0.5 font-bold" :class="SOFT[s.cells[d.date].s]" :title="t(`status.${s.cells[d.date].s}`)">{{ s.cells[d.date].t ? n(s.cells[d.date].t) : t(`short.${s.cells[d.date].s}`) }}</span>
                                    <span v-else-if="!d.working" class="text-slate-400" :title="d.reason">{{ offLetter(d) }}</span>
                                </td>
                            </template>
                            <td v-for="k in STATUSES" :key="k" class="px-1.5 text-center tabular-nums">{{ n(s.sum[k]) }}</td>
                            <td class="px-2 text-right font-bold tabular-nums" :class="rate(s.sum.percent, threshold)">{{ s.sum.percent === null ? '—' : n(s.sum.percent) }}</td>
                            <td v-if="canExport" class="px-2 py-1 text-right"><DownloadMenu :params="mine(s.id)" :title="`${t('ui.download')} · ${s.name}`" compact /></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination v-if="pagination" :page="pagination.page" :pages="pagination.pages" :total="pagination.total" :per-page="pagination.per_page"
                        @go="(p) => apply({ page: p })" @size="(s) => { f.per_page = s; apply() }" />
            <p v-if="!yearly" class="mt-2 text-xs text-slate-500">{{ t('register_legend') }}</p>

            <section v-if="register.subjects?.length && register.students.length" class="mt-5">
                <h2 class="mb-2 text-sm font-semibold">{{ t('subject_summary') }}</h2>
                <div class="panel overflow-x-auto !rounded-xl">
                    <table class="data-table">
                        <thead><tr><th>{{ t('col.name') }}</th><th v-for="x in register.subjects" :key="x.id" class="text-right">{{ x.name }}</th></tr></thead>
                        <tbody><tr v-for="s in register.students" :key="s.id"><td class="whitespace-nowrap">{{ s.roll ? n(s.roll) : '—' }} · {{ s.name }}</td>
                            <td v-for="x in register.subjects" :key="x.id" class="whitespace-nowrap text-right tabular-nums"><template v-if="s.subjects[x.id]">{{ n(s.subjects[x.id].present + s.subjects[x.id].late) }}/{{ n(s.subjects[x.id].total) }} · <span :class="rate(s.subjects[x.id].percent, threshold)">{{ n(s.subjects[x.id].percent) }}%</span></template><template v-else>—</template></td></tr></tbody>
                    </table>
                </div>
            </section>
        </template>
    </Shell>
</template>
