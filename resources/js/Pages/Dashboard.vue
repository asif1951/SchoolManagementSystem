<script setup>
import CalendarStrip from '@/Components/Calendar/CalendarStrip.vue'
import TodayBox from '@/Components/Attendance/TodayBox.vue'
import CommitteeReminder from '@/Components/Hr/CommitteeReminder.vue'
import OnLeaveToday from '@/Components/Hr/OnLeaveToday.vue'
import Columns from '@/Components/Charts/Columns.vue'
import Donut from '@/Components/Charts/Donut.vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { AcademicCapIcon, BanknotesIcon, BuildingOffice2Icon, ClockIcon, ReceiptPercentIcon, UserGroupIcon } from '@heroicons/vue/24/outline'

const props = defineProps({
    user:             { type: Object, default: () => ({}) },
    selectedYear:     { type: Number, default: () => new Date().getFullYear() },
    availableYears:   { type: Array,  default: () => [] },
    period:           { type: Object, default: () => ({}) },
    stats:            { type: Object, default: () => ({}) },
    genders:          { type: Object, default: () => ({}) },
    attendanceToday:  { type: Object, default: () => ({}) },
    monthlyFees:      { type: Array,  default: () => [] },
    studentsByClass:  { type: Array,  default: () => [] },
    recentPayments:   { type: Array,  default: () => [] },
    recentNotices:    { type: Array,  default: () => [] },
    upcomingEvents:   { type: Array,  default: () => [] },
    recentActivities: { type: Array,  default: () => [] },
    visitors:         { type: Object, default: () => ({}) },
    messages:         { type: Array,  default: null },          // null: not for this user
    unreadMessages:   { type: Number, default: 0 },
})

const visitorFigures = [['today', 'Today'], ['week', 'This week'], ['month', 'This month'], ['year', 'This year'], ['total', 'Total']]

const count = (v) => Number(v || 0).toLocaleString('en-US')
const money = (v) => '৳ ' + Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 0 })
const date = (d) => (d ? new Date(d).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) : '—')

// the dates are chosen on the server (cached for a minute), so every admin sees the same numbers
const go = (extra) => router.get(route('dashboard'), { year: props.selectedYear, range: props.period.range, from: props.period.from, to: props.period.to, ...extra }, { preserveScroll: true, preserveState: true, replace: true })
const changeYear = (e) => go({ year: e.target.value })
const ranges = [['today', 'Today'], ['week', 'This week'], ['month', 'This month'], ['year', 'This year'], ['custom', 'Custom']]
const pick = (r) => (r === 'custom' ? (props.period.range !== 'custom' && go({ range: 'custom' })) : go({ range: r, from: undefined, to: undefined }))
const from = ref(props.period.from)
const to = ref(props.period.to)
const apply = () => from.value && to.value && go({ range: 'custom', from: from.value, to: to.value })
const span = computed(() => (props.period.from === props.period.to ? date(props.period.from) : `${date(props.period.from)} – ${date(props.period.to)}`))
const today = new Date().toLocaleDateString('en-GB', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' })

const cards = computed(() => [
    { label: 'Students', value: count(props.stats.totalStudents), note: `${count(props.stats.studentsThisMonth)} new this month`, icon: AcademicCapIcon, color: '#6366f1', href: '/student-module/students' },
    { label: 'Teachers', value: count(props.stats.totalTeachers), note: `${count(props.stats.teachersThisMonth)} new this month`, icon: UserGroupIcon, color: '#0ea5e9', href: '/hr/teachers' },
    { label: 'Classes', value: count(props.stats.totalClasses), note: `session ${props.selectedYear}`, icon: BuildingOffice2Icon, color: '#8b5cf6', href: '/classesmanagement' },
    { label: 'Fee collected', value: money(props.stats.totalFeesCollected), note: `${count(props.stats.paymentsToday)} payment(s) today`, icon: BanknotesIcon, color: '#10b981', href: '/fees/receipts' },
    { label: 'Still due', value: money(due.value), note: `of ${money(props.stats.netPayable)} payable`, icon: ClockIcon, color: '#f59e0b', href: '/fees/dues' },
    { label: 'Discount', value: money(props.stats.totalDiscount), note: `${count(props.stats.discountedStudents)} student(s)`, icon: ReceiptPercentIcon, color: '#f43f5e', href: '/fees/waivers' },
])
const due = computed(() => Math.max(0, Number(props.stats.netPayable || 0) - Number(props.stats.totalFeesCollected || 0)))

const feeSlices = computed(() => [
    { label: 'Collected', value: props.stats.totalFeesCollected, color: '#10b981' },
    { label: 'Due', value: due.value, color: '#f59e0b' },
    { label: 'Discount', value: props.stats.totalDiscount, color: '#f43f5e' },
])
const genderSlices = computed(() => [
    { label: 'Boys', value: props.genders.male, color: '#6366f1' },
    { label: 'Girls', value: props.genders.female, color: '#ec4899' },
    { label: 'Not recorded', value: props.genders.other, color: '#94a3b8' },
])
const attendanceSlices = computed(() => [
    { label: 'Present', value: props.period.attendance?.present, color: '#10b981' },
    { label: 'Late', value: props.period.attendance?.late, color: '#f59e0b' },
    { label: 'Absent', value: props.period.attendance?.absent, color: '#f43f5e' },
    { label: 'Leave', value: props.period.attendance?.leave, color: '#6366f1' },
])
const periodSeries = computed(() => (props.period.series || []).map((m) => ({ label: m.label, value: m.total })))
const resultSlices = computed(() => [
    { label: 'Passed', value: props.stats.passCount, color: '#10b981' },
    { label: 'Failed', value: props.stats.failCount, color: '#f43f5e' },
])

const months = computed(() => props.monthlyFees.map((m) => ({ label: m.label, value: m.total })))
// sections of a class add up into one bar; the server already sends them in school order
const classes = computed(() => {
    const sum = new Map()
    for (const c of props.studentsByClass) sum.set(c.class_label || c.class_name, (sum.get(c.class_label || c.class_name) ?? 0) + c.count)
    return [...sum].map(([label, value]) => ({ label, value }))
})

const day = (d) => (d ? String(new Date(d).getDate()).padStart(2, '0') : '')
const month = (d) => (d ? new Date(d).toLocaleDateString('en-GB', { month: 'short' }) : '')
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <div class="space-y-5 p-3 sm:p-6 lg:p-8">

            <header class="admin-sidebar flex flex-wrap items-center justify-between gap-4 rounded-2xl p-5 text-white shadow-lg sm:p-6">
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-indigo-200">{{ today }}</p>
                    <h1 class="mt-1 text-xl font-bold sm:text-2xl">Welcome back, {{ user.name || 'Admin' }}</h1>
                    <p class="text-sm text-indigo-200/80">Here is how the school stands.</p>
                </div>
                <label class="flex items-center gap-2 text-sm font-semibold">
                    Session
                    <select :value="selectedYear" class="h-10 rounded-xl border-white/20 bg-white/10 pl-3 pr-9 text-sm font-semibold text-white focus:border-white focus:ring-0 [&>option]:text-slate-900" @change="changeYear">
                        <option v-for="y in availableYears" :key="y" :value="y">{{ y }}</option>
                    </select>
                </label>
            </header>

            <div class="grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-6">
                <Link v-for="c in cards" :key="c.label" :href="c.href" prefetch class="panel group min-w-0 p-4 transition-colors hover:!border-brand-400">
                    <div class="flex items-center justify-between gap-2">
                        <p class="truncate text-xs font-semibold text-slate-500 dark:text-slate-400">{{ c.label }}</p>
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl" :style="{ background: c.color + '1f', color: c.color }"><component :is="c.icon" class="h-5 w-5" aria-hidden="true" /></span>
                    </div>
                    <p class="mt-2 truncate text-xl font-bold text-slate-900 sm:text-2xl dark:text-white">{{ c.value }}</p>
                    <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ c.note }}</p>
                </Link>
            </div>

            <section v-if="messages" class="panel min-w-0 p-4 sm:p-5">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="flex min-w-0 flex-wrap items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
                        Messages from the Contact page
                        <span v-if="unreadMessages" class="rounded-full bg-rose-600 px-2 py-0.5 text-[11px] font-bold text-white">{{ count(unreadMessages) }} new</span>
                    </h3>
                    <Link href="/website-management/messages" class="shrink-0 text-xs font-semibold text-brand-600 hover:underline dark:text-brand-300">View all</Link>
                </div>
                <ul v-if="messages.length" class="mt-2 divide-y divide-slate-100 dark:divide-slate-800">
                    <li v-for="m in messages" :key="m.id">
                        <Link :href="`/website-management/messages?open=${m.id}`" class="-mx-2 flex items-start gap-3 rounded-xl px-2 py-2.5 transition-colors hover:bg-slate-50 dark:hover:bg-slate-800/60">
                            <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full" :class="m.status === 'new' ? 'bg-rose-500' : 'bg-slate-300 dark:bg-slate-600'" :title="m.status === 'new' ? 'New' : 'Read'" />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm text-slate-800 dark:text-slate-100" :class="m.status === 'new' ? 'font-bold' : 'font-medium'">{{ m.name }}<template v-if="m.subject"> · {{ m.subject }}</template></span>
                                <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ m.message }}</span>
                                <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ [m.phone, m.email].filter(Boolean).join(' · ') }}</span>
                            </span>
                            <span class="shrink-0 text-[11px] text-slate-500 dark:text-slate-400">{{ m.ago }}</span>
                        </Link>
                    </li>
                </ul>
                <p v-else class="py-6 text-center text-sm text-slate-400">No message yet. What visitors write on the Contact page comes here.</p>
            </section>

            <section class="panel min-w-0 p-4 sm:p-5">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Website visitors</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Each device is counted once a day</p>
                <dl class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    <div v-for="[k, l] in visitorFigures" :key="k" class="rounded-xl bg-indigo-50 p-3 last:col-span-2 sm:last:col-span-1 dark:bg-indigo-500/10">
                        <dt class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ l }}</dt>
                        <dd class="mt-1 text-xl font-bold text-slate-900 dark:text-white">{{ count(visitors[k]) }}</dd>
                    </div>
                </dl>
                <p class="mb-2 mt-4 text-xs font-semibold text-slate-500 dark:text-slate-400">Visitors in the last 30 days</p>
                <Columns v-if="visitors.days?.some((d) => d.value)" :items="visitors.days" :slot-width="2" />
                <p v-else class="flex h-24 items-center justify-center text-sm text-slate-400">No visitor counted in the last 30 days</p>
            </section>

            <section class="panel p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Money and attendance</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ span }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-800" role="tablist">
                        <button v-for="[k, l] in ranges" :key="k" type="button" role="tab" :aria-selected="period.range === k" class="rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors" :class="period.range === k ? 'bg-white text-brand-700 shadow-sm dark:bg-slate-950 dark:text-brand-300' : 'text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white'" @click="pick(k)">{{ l }}</button>
                    </div>
                </div>
                <div v-if="period.range === 'custom'" class="mt-3 flex flex-wrap items-end gap-2">
                    <label class="text-xs font-semibold text-slate-500 dark:text-slate-400">From<input v-model="from" type="date" class="field mt-1 !w-auto" /></label>
                    <label class="text-xs font-semibold text-slate-500 dark:text-slate-400">To<input v-model="to" type="date" class="field mt-1 !w-auto" /></label>
                    <button type="button" class="btn btn-primary" @click="apply">Show</button>
                </div>
                <div class="mt-4 grid gap-4 lg:grid-cols-3">
                    <div class="grid grid-cols-2 content-start gap-3 lg:grid-cols-1">
                        <div class="rounded-xl bg-emerald-50 p-3 dark:bg-emerald-500/10"><p class="text-xs font-semibold text-emerald-700 dark:text-emerald-300">Fee collected</p><p class="text-xl font-bold text-emerald-700 dark:text-emerald-300">{{ money(period.fees) }}</p><p class="text-xs text-emerald-700/70 dark:text-emerald-300/70">{{ count(period.receipts) }} receipt(s)</p></div>
                        <div class="rounded-xl bg-indigo-50 p-3 dark:bg-indigo-500/10"><p class="text-xs font-semibold text-indigo-700 dark:text-indigo-300">Attendance rate</p><p class="text-xl font-bold text-indigo-700 dark:text-indigo-300">{{ period.attendanceRate === null ? '—' : period.attendanceRate + '%' }}</p><p class="text-xs text-indigo-700/70 dark:text-indigo-300/70">present + late of all marks</p></div>
                        <div class="col-span-2 rounded-xl bg-amber-50 p-3 lg:col-span-1 dark:bg-amber-500/10"><p class="text-xs font-semibold text-amber-700 dark:text-amber-300">New admissions</p><p class="text-xl font-bold text-amber-700 dark:text-amber-300">{{ count(period.admissions) }}</p></div>
                    </div>
                    <div>
                        <p class="mb-2 text-xs font-semibold text-slate-500 dark:text-slate-400">Fee collected</p>
                        <Columns v-if="periodSeries.length" :items="periodSeries" :format="money" from="#10b981" to="#6ee7b7" />
                        <p v-else class="flex h-56 items-center justify-center text-sm text-slate-400">No fee received in these dates</p>
                    </div>
                    <Donut class="!border-0 !p-0 !shadow-none" title="Attendance" :note="span" :items="attendanceSlices" centre="Marked" empty="No attendance taken in these dates" />
                </div>
            </section>

            <div class="grid gap-3 sm:grid-cols-3">
                <Donut title="Fees" :note="`Session ${selectedYear}`" :items="feeSlices" :format="money" centre="Billed" />
                <Donut title="Students" note="Boys and girls" :items="genderSlices" centre="Students" />
                <Donut title="Latest exam result" :note="`Session ${selectedYear}`" :items="resultSlices" centre="Examined" empty="No result yet" />
            </div>

            <div class="grid gap-3 xl:grid-cols-2">
                <section class="panel min-w-0 p-4 sm:p-5">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Fee collection by month</h3>
                    <p class="mb-3 text-xs text-slate-500 dark:text-slate-400">Money received, session {{ selectedYear }}</p>
                    <Columns v-if="months.length" :items="months" :format="money" from="#10b981" to="#6ee7b7" />
                    <p v-else class="flex h-56 items-center justify-center text-sm text-slate-400">No fee received yet</p>
                </section>
                <section class="panel min-w-0 p-4 sm:p-5">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Students by class</h3>
                    <p class="mb-3 text-xs text-slate-500 dark:text-slate-400">All sections together</p>
                    <Columns v-if="classes.length" :items="classes" />
                    <p v-else class="flex h-56 items-center justify-center text-sm text-slate-400">No classes for {{ selectedYear }}</p>
                </section>
            </div>

            <CalendarStrip title="Coming up in the school calendar" />
            <TodayBox />
            <CommitteeReminder />
            <OnLeaveToday />

            <div class="grid gap-3 xl:grid-cols-3">
                <section class="panel min-w-0 overflow-hidden xl:col-span-2">
                    <div class="flex items-center justify-between gap-2 px-4 py-3">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Recent fee payments</h3>
                        <Link href="/fees/receipts" class="text-xs font-semibold text-brand-600 hover:underline dark:text-brand-300">View all</Link>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="data-table">
                            <thead><tr><th>Student</th><th>Class</th><th>Date</th><th class="num">Amount</th></tr></thead>
                            <tbody>
                                <tr v-for="p in recentPayments" :key="p.id">
                                    <td class="font-semibold">{{ p.student_name }}</td><td>{{ p.class }}</td><td class="whitespace-nowrap">{{ date(p.paid_at) }}</td>
                                    <td class="num whitespace-nowrap font-semibold !text-emerald-600 dark:!text-emerald-400">{{ money(p.amount) }}</td>
                                </tr>
                                <tr v-if="!recentPayments.length"><td colspan="4" class="muted py-8 text-center">No payments for {{ selectedYear }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="panel min-w-0 p-4">
                    <h3 class="mb-2 text-sm font-bold text-slate-900 dark:text-white">Recent activity</h3>
                    <ul class="space-y-3">
                        <li v-for="(a, i) in recentActivities" :key="i" class="flex gap-3">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-brand-500" />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ a.title }}</span>
                                <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ a.subtitle }}</span>
                            </span>
                            <span class="shrink-0 text-[11px] text-slate-400">{{ a.time }}</span>
                        </li>
                        <li v-if="!recentActivities.length" class="py-6 text-center text-sm text-slate-400">Nothing yet</li>
                    </ul>
                </section>
            </div>

            <div class="grid gap-3 lg:grid-cols-2">
                <section class="panel min-w-0 p-4">
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Latest notices</h3>
                        <Link href="/website-management/notices" class="text-xs font-semibold text-brand-600 hover:underline dark:text-brand-300">View all</Link>
                    </div>
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        <li v-for="n in recentNotices" :key="n.id" class="flex items-start justify-between gap-3 py-2.5">
                            <span class="min-w-0"><span class="block truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ n.title }}</span><span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ n.description }}</span></span>
                            <span class="shrink-0 text-xs text-slate-400">{{ date(n.notice_date) }}</span>
                        </li>
                        <li v-if="!recentNotices.length" class="py-6 text-center text-sm text-slate-400">No notices yet</li>
                    </ul>
                </section>
                <section class="panel min-w-0 p-4">
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Upcoming events</h3>
                        <Link href="/website-management/upcoming-events" class="text-xs font-semibold text-brand-600 hover:underline dark:text-brand-300">View all</Link>
                    </div>
                    <ul class="space-y-2">
                        <li v-for="e in upcomingEvents" :key="e.id" class="flex items-center gap-3">
                            <span class="flex h-11 w-11 shrink-0 flex-col items-center justify-center rounded-xl bg-brand-50 leading-none text-brand-700 dark:bg-brand-500/15 dark:text-brand-200"><span class="text-sm font-bold">{{ day(e.event_date) }}</span><span class="mt-0.5 text-[10px] font-semibold">{{ month(e.event_date) }}</span></span>
                            <span class="min-w-0"><span class="block truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ e.title }}</span><span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ e.location }}</span></span>
                        </li>
                        <li v-if="!upcomingEvents.length" class="py-6 text-center text-sm text-slate-400">No upcoming events</li>
                    </ul>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
