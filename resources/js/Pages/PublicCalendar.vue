<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import PaperButtons from '@/Components/Website/PaperButtons.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { addDays, COLORS, DOTS, weekday, WEEK_ORDER, WEEKDAYS } from '@/lib/calendar'
import { Link, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({ filters: Object, first_date: String, last_date: String, today_date: String, events: Array, closed_dates: Array })

const { t, num, lang, locale } = usePublicLang()
// type => [name, colour]; the same colours as the school's own calendar
const TYPES = {
    holiday: ['Holiday', 'red'], vacation: ['Vacation', 'orange'], closure: ['Emergency closure', 'black'], makeup: ['Make-up day', 'teal'], exam: ['Exam', 'violet'], term: ['Term / semester', 'slate'],
    event: ['School event', 'blue'], meeting: ['Parent meeting', 'green'], result: ['Result publication', 'indigo'], admission: ['Admission period', 'cyan'], fee_due: ['Fee due date', 'amber'], other: ['Other', 'grey'],
}
const type = (e) => TYPES[e.type] ?? TYPES.other
const title = (e) => (lang.value === 'bn' && e.title_bn) || e.title
const show = (date, options) => new Date(`${date}T00:00:00Z`).toLocaleDateString(locale(), { timeZone: 'UTC', ...options })
const span = (e) => {
    const day = { day: 'numeric', month: 'short', year: 'numeric' }
    return e.start_date === e.end_date ? show(e.start_date, { weekday: 'long', ...day }) : `${show(e.start_date, day)} – ${show(e.end_date, day)}`
}

const start = computed(() => `${props.filters.month}-01`)
const move = (n) => {
    const [y, m] = props.filters.month.split('-').map(Number)
    const month = new Date(Date.UTC(y, m - 1 + n, 1)).toISOString().slice(0, 7)
    return month < props.first_date || month > props.last_date ? null : `/academic-calendar?month=${month}`
}
const steps = computed(() => [['Previous month', '‹', move(-1)], ['Next month', '›', move(1)]])

const days = computed(() => {
    const closed = new Set(props.closed_dates)
    const out = Array(WEEK_ORDER.indexOf(weekday(start.value))).fill(null)
    for (let d = start.value; d.startsWith(props.filters.month); d = addDays(d, 1)) {
        out.push({ date: d, closed: closed.has(d), events: props.events.filter((e) => e.type !== 'term' && e.start_date <= d && e.end_date >= d) })
    }
    return out
})

// the month as a grid, then every event of it in a list
const page = usePage()
const make = async (paper) => {
    const head = { school: page.props.school, title: t('Academic Calendar'), sub: show(start.value, { month: 'long', year: 'numeric' }) }
    const grid = await paper.monthSheet({
        ...head, closed: t('School closed'), weekdays: WEEK_ORDER.map((d) => t(WEEKDAYS[d])),
        days: days.value.map((d) => d && { day: num(Number(d.date.slice(8))), closed: d.closed, events: d.events.map(title) }),
    })
    if (!props.events.length) return grid
    return paper.join(grid, await paper.tableSheet({
        ...head, landscape: true,
        columns: [{ title: '#', width: 1, center: true }, { title: t('Event'), width: 9, bold: true }, { title: t('Date'), width: 6 }, { title: t('Type'), width: 4 }],
        rows: props.events.map((e, i) => [num(i + 1), [title(e), e.for && `${t('For')}: ${e.for}`], span(e), [t(type(e)[0]), e.tentative && t('Tentative')].filter(Boolean)]),
    }))
}
</script>

<template>
    <Frame :title="t('Academic Calendar')" :heading="t('Academic Calendar')" href="/academic-calendar">
        <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_24rem]">
            <section class="overflow-hidden rounded-[14px] border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900">
                <header class="flex flex-wrap items-center gap-3 border-b-[3px] border-[#e8b949] bg-[#12306b] px-4 py-3 text-white">
                    <h2 class="flex-1 text-lg font-extrabold">{{ show(start, { month: 'long', year: 'numeric' }) }}</h2>
                    <PaperButtons on-dark :make="make" :name="`academic-calendar-${filters.month}`" class="order-last w-full sm:order-none sm:w-auto" />
                    <nav class="flex gap-2">
                        <template v-for="[name, sign, href] in steps" :key="name">
                            <Link v-if="href" :href="href" preserve-scroll preserve-state :aria-label="t(name)" class="flex h-10 w-10 items-center justify-center rounded-lg bg-white/10 text-xl hover:bg-white/25">{{ sign }}</Link>
                            <span v-else class="flex h-10 w-10 items-center justify-center rounded-lg bg-white/5 text-xl text-white/30" aria-hidden="true">{{ sign }}</span>
                        </template>
                    </nav>
                </header>
                <div class="grid grid-cols-7 bg-slate-50 text-center text-[11px] font-bold text-slate-600 sm:text-xs dark:bg-slate-800/60 dark:text-slate-300">
                    <span v-for="d in WEEK_ORDER" :key="d" class="truncate px-0.5 py-2">{{ show(addDays('2023-01-01', d), { weekday: 'short' }) }}<span class="sr-only"> {{ t(WEEKDAYS[d]) }}</span></span>
                </div>
                <div class="grid grid-cols-7 gap-px border-t border-slate-200 bg-slate-200 dark:border-slate-700 dark:bg-slate-700">
                    <div v-for="(d, i) in days" :key="i" :class="d?.closed ? 'bg-red-50 dark:bg-[#2a1420]' : 'bg-white dark:bg-slate-900'" class="min-h-[3.5rem] min-w-0 p-1 sm:min-h-[6rem] sm:p-1.5">
                        <template v-if="d">
                            <span :class="[d.date === today_date ? 'bg-[#12306b] text-white dark:bg-[#e8b949] dark:text-[#0b1f48]' : d.closed ? 'text-red-700 dark:text-red-300' : 'text-slate-700 dark:text-slate-200']" class="inline-flex h-6 min-w-6 items-center justify-center rounded-full px-1 text-xs font-bold sm:text-sm">{{ num(Number(d.date.slice(8))) }}</span>
                            <span class="mt-1 flex flex-wrap gap-1 sm:hidden"><i v-for="e in d.events.slice(0, 4)" :key="e.key" :class="DOTS[type(e)[1]]" class="h-1.5 w-1.5 rounded-full" /></span>
                            <span v-for="e in d.events.slice(0, 2)" :key="e.key" :title="title(e)" :class="COLORS[type(e)[1]]" class="mt-1 hidden truncate rounded border px-1.5 py-0.5 text-[11px] font-semibold sm:block">{{ title(e) }}</span>
                            <span v-if="d.events.length > 2" class="mt-0.5 hidden text-[11px] text-slate-500 sm:block dark:text-slate-400">+{{ num(d.events.length - 2) }}</span>
                        </template>
                    </div>
                    <div v-for="n in (7 - (days.length % 7)) % 7" :key="`end-${n}`" class="bg-white dark:bg-slate-900" />
                </div>
                <p class="flex items-center gap-2 border-t border-slate-200 px-4 py-2 text-xs text-slate-600 dark:border-slate-700 dark:text-slate-300"><i class="h-3 w-3 rounded border border-red-300 bg-red-50 dark:border-red-400/50 dark:bg-[#2a1420]" /> {{ t('School closed') }}</p>
            </section>

            <section class="min-w-0">
                <h2 class="mb-3 border-l-4 border-[#e8b949] pl-3 text-base font-extrabold text-[#12306b] dark:text-[#9dbbf5]">{{ t('Events of this month') }}</h2>
                <ul v-if="events.length" class="space-y-3">
                    <li v-for="e in events" :key="e.key" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <span class="flex flex-wrap items-center gap-1.5">
                            <span :class="COLORS[type(e)[1]]" class="rounded-full border px-2 py-0.5 text-[11px] font-bold">{{ t(type(e)[0]) }}</span>
                            <span v-if="e.tentative" class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">{{ t('Tentative') }}</span>
                        </span>
                        <h3 class="mt-2 break-words font-bold text-slate-900 dark:text-white">{{ title(e) }}</h3>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ span(e) }}</p>
                        <p v-if="e.for" class="mt-1 break-words text-xs text-slate-500 dark:text-slate-400">{{ t('For') }}: {{ e.for }}</p>
                    </li>
                </ul>
                <p v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">{{ t('Nothing is planned this month.') }}</p>
                <Link href="/holiday-list" class="mt-4 inline-block text-sm font-bold text-[#1d448f] hover:underline dark:text-[#9dbbf5]">{{ t('Holiday List') }} ›</Link>
            </section>
        </div>
    </Frame>
</template>
