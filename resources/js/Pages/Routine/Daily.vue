<script setup>
/**
 * The routine by date: every class together, or one class. Off days (weekly, or dated in the calendar) show
 * the reason instead of periods, so adding an off date changes this page at once. Filtering and paging are
 * done by the server.
 */
import OffDayDialog from '@/Components/Routine/OffDayDialog.vue'
import Pager from '@/Components/Routine/Pager.vue'
import Toast from '@/Components/Routine/Toast.vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, reactive, ref } from 'vue'

const props = defineProps({
    rows: { type: Object, required: true },
    years: { type: Array, default: () => [] },
    classes: { type: Array, default: () => [] },
    counts: { type: Object, default: () => ({ all: 0, working: 0, off: 0 }) },
    filters: { type: Object, default: () => ({}) },
    clipped: { type: Boolean, default: false },
    maxDays: { type: Number, default: 62 },
    types: { type: Object, default: () => ({}) },
    days: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
})

const f = reactive({ ...props.filters })
const toast = ref(null)
const dialog = ref(null)              // { preset } while the "mark as off" form is open

const load = () => {
    const query = Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '' && v != null))
    router.get(route('routine.daily'), query, { preserveState: true, preserveScroll: true, replace: true })
}

const setStatus = (s) => { f.status = s; load() }

// the print uses the filters the server last answered with, so it prints exactly what the list shows
const printUrl = computed(() => route('routine.daily.print', Object.fromEntries(Object.entries(props.filters).filter(([, v]) => v !== '' && v != null))))

// quick ranges, worked out in the browser's own date (the server checks and clips them)
const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const range = (kind) => {
    const t = new Date()
    let from = new Date(t), to = new Date(t)
    if (kind === 'week') {                       // Saturday to Friday, as Bangladeshi schools count a week
        from.setDate(t.getDate() - ((t.getDay() + 1) % 7))
        to = new Date(from); to.setDate(from.getDate() + 6)
    } else if (kind === 'next7') {
        to.setDate(t.getDate() + 6)
    } else if (kind === 'month') {
        from = new Date(t.getFullYear(), t.getMonth(), 1)
        to = new Date(t.getFullYear(), t.getMonth() + 1, 0)
    }
    f.from = iso(from); f.to = iso(to)
    load()
}

const markOff = (row) => { dialog.value = { preset: { starts_on: row.date, ends_on: row.date, class_ids: [row.class_id], type: 'holiday' } } }
const saved = () => { dialog.value = null }

const offBadge = (row) => ({
    weekly: 'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-300',
    closure: 'border-slate-800 bg-slate-800 text-white',
    vacation: 'border-orange-300 bg-orange-50 text-orange-800 dark:border-orange-800 dark:bg-orange-950/40 dark:text-orange-300',
}[row.type] ?? 'border-red-300 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-300')

const chip = 'inline-flex h-9 items-center gap-2 rounded-md border px-3 text-sm font-medium'
const chipOn = 'border-blue-700 bg-blue-700 text-white'
const chipOff = 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200'
</script>

<template>
    <Head title="Daily routine" />

    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="mx-auto max-w-[1500px] px-3 py-5 sm:px-6 lg:px-8 lg:py-7">
                <nav class="mb-2 text-xs text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">Routine / <span class="font-medium text-slate-700 dark:text-slate-200">Daily routine</span></nav>

                <header class="mb-5 flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                    <div>
                        <h1 class="text-xl font-semibold text-slate-900 dark:text-white">Daily routine</h1>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">The published routine on each date. Weekly off days and off dates are left out by themselves.</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a :href="printUrl" target="_blank" rel="noopener" class="btn btn-primary">Print{{ f.class_id ? '' : ' (each class on its own page)' }}</a>
                        <Link :href="route('routine.off-days')" class="btn">Off days</Link>
                        <Link :href="route('routine.index')" class="btn">Class routines</Link>
                    </div>
                </header>

                <!-- filters (the server filters) -->
                <section class="panel mb-4 p-4">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
                        <div class="lg:col-span-2">
                            <label class="field-label" for="d-session">Session</label>
                            <select id="d-session" v-model="f.session" class="field" @change="f.class_id = ''; load()">
                                <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
                            </select>
                        </div>
                        <div class="lg:col-span-4">
                            <label class="field-label" for="d-class">Class</label>
                            <select id="d-class" v-model="f.class_id" class="field" @change="load()">
                                <option value="">All classes together</option>
                                <option v-for="c in classes" :key="c.id" :value="String(c.id)">{{ c.label }}</option>
                            </select>
                        </div>
                        <div class="lg:col-span-3">
                            <label class="field-label" for="d-from">From</label>
                            <input id="d-from" v-model="f.from" type="date" class="field" @change="load()" />
                        </div>
                        <div class="lg:col-span-3">
                            <label class="field-label" for="d-to">To</label>
                            <input id="d-to" v-model="f.to" type="date" class="field" :min="f.from" @change="load()" />
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <span class="text-xs font-medium text-slate-500">Quick:</span>
                        <button type="button" class="btn !h-8" @click="range('today')">Today</button>
                        <button type="button" class="btn !h-8" @click="range('week')">This week</button>
                        <button type="button" class="btn !h-8" @click="range('next7')">Next 7 days</button>
                        <button type="button" class="btn !h-8" @click="range('month')">This month</button>
                    </div>
                    <p v-if="clipped" class="mt-3 text-sm text-amber-700 dark:text-amber-400">A range can be at most {{ maxDays }} days; it was shortened to end on {{ filters.to }}.</p>
                </section>

                <div class="mb-4 flex flex-wrap gap-2" role="group" aria-label="Show">
                    <button v-for="b in [{ k: '', l: 'All', n: counts.all }, { k: 'working', l: 'School days', n: counts.working }, { k: 'off', l: 'Off days', n: counts.off }]" :key="b.k"
                            type="button" :aria-pressed="f.status === b.k" :class="[chip, f.status === b.k ? chipOn : chipOff]" @click="setStatus(b.k)">
                        {{ b.l }} <span class="rounded bg-black/10 px-1.5 text-xs tabular-nums dark:bg-white/10">{{ b.n }}</span>
                    </button>
                    <div v-if="!f.class_id" class="ml-auto flex gap-2" role="group" aria-label="Arrange">
                        <button v-for="o in [{ k: 'date', l: 'Date-wise' }, { k: 'class', l: 'Class-wise' }]" :key="o.k" type="button" :aria-pressed="f.by === o.k"
                                :class="[chip, f.by === o.k ? chipOn : chipOff]" @click="f.by = o.k; load()">{{ o.l }}</button>
                    </div>
                </div>

                <!-- the days -->
                <section class="panel overflow-hidden">
                    <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                        <li v-for="row in rows.data" :key="row.key" class="p-4">
                            <div class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span class="font-semibold text-slate-900 dark:text-white">{{ row.date_label }}</span>
                                <span class="text-sm text-slate-500">{{ row.weekday }}</span>
                                <span class="text-sm font-medium text-blue-800 dark:text-blue-300">{{ row.class }}</span>

                                <span v-if="!row.working" class="badge border" :class="offBadge(row)">Off · {{ row.reason }}<template v-if="row.tentative"> (tentative)</template></span>
                                <span v-else class="badge border border-green-300 bg-green-50 text-green-800 dark:border-green-800 dark:bg-green-950/40 dark:text-green-300">School day</span>
                                <span v-if="row.follows" class="badge border border-teal-300 bg-teal-50 text-teal-800 dark:border-teal-800 dark:bg-teal-950/40 dark:text-teal-300">{{ row.reason || 'Make-up day' }} · {{ row.follows }}’s routine</span>
                                <span v-if="row.exam" class="badge border border-violet-300 bg-violet-50 text-violet-800 dark:border-violet-800 dark:bg-violet-950/40 dark:text-violet-300">Exam: {{ row.exam }}</span>

                                <span class="ml-auto flex gap-2">
                                    <button v-if="can.manage && row.working" type="button" class="btn !h-8" @click="markOff(row)">Mark as off</button>
                                    <Link v-if="can.manage && !row.working && row.type !== 'weekly'" :href="route('routine.off-days', { year: row.date.slice(0, 4), class_id: row.class_id })" class="btn !h-8">Manage</Link>
                                </span>
                            </div>

                            <template v-if="row.working">
                                <p v-if="!row.published" class="text-sm text-slate-500 dark:text-slate-400">
                                    No routine has been published for this class yet.
                                    <Link v-if="can.edit_routine" :href="route('routine.editor', row.class_id)" class="font-medium text-blue-700 hover:underline dark:text-blue-400">Make it</Link>
                                </p>
                                <div v-else class="overflow-x-auto">
                                    <table class="w-full min-w-[640px] border-collapse text-sm">
                                        <thead>
                                            <tr>
                                                <th v-for="p in row.periods" :key="p.id" scope="col" class="border border-slate-200 bg-slate-50 px-2 py-1.5 text-left text-xs font-semibold text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                                    {{ p.name }}<span class="block font-normal text-slate-500">{{ p.time }}</span>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td v-for="p in row.periods" :key="p.id" class="border border-slate-200 px-2 py-2 align-top dark:border-slate-700" :class="p.is_break ? 'bg-slate-100 text-center text-xs italic text-slate-500 dark:bg-slate-800/60' : ''">
                                                    <template v-if="p.is_break">Break</template>
                                                    <template v-else-if="p.subject">
                                                        <span class="font-medium text-slate-900 dark:text-white">{{ p.subject }}</span>
                                                        <span v-if="p.teacher" class="block text-xs text-slate-500 dark:text-slate-400">{{ p.teacher }}</span>
                                                    </template>
                                                    <span v-else class="text-slate-400">—</span>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </template>
                        </li>
                        <li v-if="!rows.data.length" class="px-4 py-14 text-center text-sm text-slate-500 dark:text-slate-400">Nothing for these filters.</li>
                    </ul>
                    <Pager :page="rows" />
                </section>
            </div>
        </div>

        <OffDayDialog v-if="dialog" :preset="dialog.preset" :types="types" :classes="classes" :days="days"
                      @close="dialog = null" @saved="saved" @failed="(m) => toast?.show('error', m)" />
        <Toast ref="toast" />
    </AuthenticatedLayout>
</template>
