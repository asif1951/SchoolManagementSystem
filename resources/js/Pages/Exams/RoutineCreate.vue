<script setup>
/**
 * Create the routine of one class on one page: every subject of the class with its date and time, together.
 * Pick a date from the calendar (off days are marked and cannot be picked), or let "Fill dates" place the subjects one
 * after another on the working days. Saving adds or changes all the papers at once.
 */
import Shell from '@/Components/Exams/Shell.vue'
import { ArrowLeftIcon, BoltIcon, XMarkIcon } from '@heroicons/vue/24/outline'
import { Link, useForm } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'

const props = defineProps({
    years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number,
    papers: { type: Array, default: () => [] },
    window: { type: Object, default: null },
    off: { type: Object, default: () => ({}) },
    examDates: { type: Object, default: null },
})

// ---- dates ------------------------------------------------------------------------------------------------------
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']
const WEEK = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']
const parse = (s) => new Date(`${s}T00:00:00Z`)
const iso = (d) => d.toISOString().slice(0, 10)
const plus = (s, n) => { const d = parse(s); d.setUTCDate(d.getUTCDate() + n); return iso(d) }
const nice = (s) => { const d = parse(s); return `${String(d.getUTCDate()).padStart(2, '0')} ${MONTHS[d.getUTCMonth()].slice(0, 3)} ${d.getUTCFullYear()}` }
const weekday = (s) => (s && /^\d{4}-\d{2}-\d{2}$/.test(s) ? WEEK[parse(s).getUTCDay()] : '')
const today = new Date().toISOString().slice(0, 10)

// ---- off days: the ones the server sent, and any it is asked about later -----------------------------------------------
const offMap = reactive({ ...props.off })
const known = ref(props.window ? [[props.window.from, props.window.to]] : [])
const isKnown = (s) => known.value.some(([a, b]) => s >= a && s <= b)
const offReason = (s) => (s ? offMap[s] ?? null : null)

/** make sure the off days of these dates are known; one request for the missing stretch */
const ensure = async (dates) => {
    const miss = dates.filter((d) => /^\d{4}-\d{2}-\d{2}$/.test(d) && !isKnown(d)).sort()
    if (!miss.length || !props.classId) return
    const from = miss[0]
    const to = miss[miss.length - 1] < plus(from, 400) ? miss[miss.length - 1] : plus(from, 400)
    try {
        const { data } = await window.axios.get(route('exam.routine.days'), { params: { class_id: props.classId, from, to } })
        Object.assign(offMap, data)
        known.value = [...known.value, [from, to]]
    } catch { /* the page still works; the server marks off days again when it shows the saved routine */ }
}

// ---- the papers ------------------------------------------------------------------------------------------------
const fresh = () => props.papers.map((p) => ({ ...p }))
const form = useForm({ exam_id: props.examId, class_id: props.classId, papers: fresh() })
const active = ref(0)
watch(() => [props.examId, props.classId], () => {
    form.exam_id = props.examId; form.class_id = props.classId; form.papers = fresh(); form.clearErrors(); active.value = 0
    Object.keys(offMap).forEach((k) => delete offMap[k]); Object.assign(offMap, props.off)
    known.value = props.window ? [[props.window.from, props.window.to]] : []
})
watch(() => form.papers.map((p) => p.date).join(), () => ensure(form.papers.map((p) => p.date)))

const dated = computed(() => form.papers.filter((p) => p.date).length)
const offCount = computed(() => form.papers.filter((p) => p.date && offReason(p.date)).length)
const used = computed(() => {
    const m = {}
    form.papers.forEach((p) => { if (p.date) (m[p.date] ??= []).push(p.name) })
    return m
})
const err = (i, k) => form.errors[`papers.${i}.${k}`] || ''

// ---- quick fill -------------------------------------------------------------------------------------------------
const fill = reactive({ start: props.examDates?.from || '', gap: 0, from: '10:00', to: '12:00' })
const filling = ref(false)
const autoFill = async () => {
    if (!fill.start) return
    filling.value = true
    await ensure(Array.from({ length: form.papers.length * (Number(fill.gap) + 1) + 40 }, (_, i) => plus(fill.start, i)))
    let cursor = fill.start
    form.papers.forEach((p) => {
        for (let guard = 0; offReason(cursor) && guard < 60; guard++) cursor = plus(cursor, 1)
        p.date = cursor
        p.starts_at = fill.from; p.ends_at = fill.to
        cursor = plus(cursor, 1 + Number(fill.gap))
    })
    filling.value = false
}
const clearAll = () => form.papers.forEach((p) => { p.date = ''; p.starts_at = ''; p.ends_at = '' })
const clearRow = (p) => { p.date = ''; p.starts_at = ''; p.ends_at = '' }
const sameTime = () => form.papers.forEach((p) => { if (p.date) { p.starts_at = fill.from; p.ends_at = fill.to } })

// ---- calendar ---------------------------------------------------------------------------------------------------
const months = computed(() => {
    if (!props.window) return []
    const out = []
    let [y, m] = [parse(props.window.from).getUTCFullYear(), parse(props.window.from).getUTCMonth()]
    const [ey, em] = [parse(props.window.to).getUTCFullYear(), parse(props.window.to).getUTCMonth()]
    while (y < ey || (y === ey && m <= em)) {
        const first = new Date(Date.UTC(y, m, 1))
        const days = new Date(Date.UTC(y, m + 1, 0)).getUTCDate()
        out.push({ key: `${y}-${m}`, title: `${MONTHS[m]} ${y}`, blanks: first.getUTCDay(), days: Array.from({ length: days }, (_, i) => iso(new Date(Date.UTC(y, m, i + 1)))) })
        m++; if (m > 11) { m = 0; y++ }
    }
    return out
})
const offList = computed(() => Object.entries(offMap).filter(([d]) => props.window && d >= props.window.from && d <= props.window.to).sort(([a], [b]) => (a < b ? -1 : 1)))
const pick = (day) => {
    if (offReason(day) || !form.papers.length) return
    form.papers[active.value].date = day
    const next = form.papers.findIndex((p, i) => i > active.value && !p.date)
    active.value = next >= 0 ? next : Math.min(active.value + 1, form.papers.length - 1)
}
const inExam = (d) => props.examDates?.from && props.examDates?.to && d >= props.examDates.from && d <= props.examDates.to

// ---- save -------------------------------------------------------------------------------------------------------
const save = () => form.post(route('exam.routine.bulk'), { preserveScroll: true })
const back = computed(() => route('exam.routine', { exam: props.examId, classes: props.classId ? [props.classId] : undefined, view: 'class' }))
</script>

<template>
    <Shell title="Create Exam Routine" subtitle="Choose a class, give its subjects a date, then save them all together. Off days are marked in red."
           route="exam.routine.create" v-bind="{ years, year, exams, examId, classes, classId }" need-class>
        <template #actions>
            <Link :href="back" class="btn shrink-0 gap-1.5 whitespace-nowrap"><ArrowLeftIcon class="h-4 w-4" aria-hidden="true" />Back to routine</Link>
        </template>

        <div v-if="classId" class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
            <div class="min-w-0 space-y-4">
                <!-- quick fill -->
                <section class="panel p-4" aria-label="Fill dates automatically">
                    <h2 class="mb-2 flex items-center gap-1.5 text-sm font-semibold text-slate-900 dark:text-white"><BoltIcon class="h-4 w-4 text-amber-500" aria-hidden="true" />Fill dates automatically</h2>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
                        <label class="col-span-2 sm:col-span-1"><span class="field-label">First paper on</span><input v-model="fill.start" type="date" class="field" /></label>
                        <label><span class="field-label">Days between</span>
                            <select v-model="fill.gap" class="field">
                                <option :value="0">None (every working day)</option>
                                <option :value="1">1 day gap</option>
                                <option :value="2">2 days gap</option>
                                <option :value="3">3 days gap</option>
                            </select>
                        </label>
                        <label><span class="field-label">Starts</span><input v-model="fill.from" type="time" class="field" /></label>
                        <label><span class="field-label">Ends</span><input v-model="fill.to" type="time" class="field" /></label>
                        <div class="col-span-2 flex items-end gap-2 sm:col-span-1">
                            <button type="button" class="btn btn-primary w-full whitespace-nowrap" :disabled="!fill.start || filling" @click="autoFill">{{ filling ? 'Filling…' : 'Fill dates' }}</button>
                        </div>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">Subjects are placed one after another in the order below. Off days are skipped. You can change any date afterwards.</p>
                </section>

                <!-- the subjects -->
                <section class="panel overflow-hidden">
                    <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                        <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Subjects of this class</h2>
                        <span class="text-sm text-slate-500">{{ dated }} of {{ form.papers.length }} have a date</span>
                        <span class="ml-auto flex gap-3 text-xs font-medium">
                            <button type="button" class="text-blue-700 hover:underline dark:text-blue-400" :disabled="!dated" @click="sameTime">Use the time above for all</button>
                            <button type="button" class="text-slate-500 hover:underline" :disabled="!dated" @click="clearAll">Clear all</button>
                        </span>
                    </div>

                    <p v-if="offCount" class="border-b border-red-200 bg-red-50 px-4 py-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                        ⚠ {{ offCount }} {{ offCount === 1 ? 'paper is' : 'papers are' }} on an off day. You can still save, but check the red rows.
                    </p>
                    <p v-if="form.errors.papers" class="border-b border-red-200 bg-red-50 px-4 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ form.errors.papers }}</p>

                    <div v-if="!form.papers.length" class="px-4 py-12 text-center text-sm text-slate-500">This class has no subjects yet.</div>
                    <ul v-else class="divide-y divide-slate-100 dark:divide-slate-800">
                        <li v-for="(p, i) in form.papers" :key="p.subject_id" class="grid grid-cols-2 items-start gap-x-3 gap-y-2 px-4 py-3 transition-colors md:grid-cols-[minmax(120px,1fr)_160px_136px_136px_36px]"
                            :class="[active === i ? 'bg-blue-50/70 dark:bg-blue-950/30' : '', p.date && offReason(p.date) ? 'bg-red-50/70 dark:bg-red-950/30' : '']">
                            <div class="col-span-2 flex min-w-0 items-center justify-between gap-2 md:col-span-1 md:block md:pt-1.5">
                                <div class="min-w-0">
                                    <p class="truncate font-medium text-slate-900 dark:text-white">{{ p.name }}</p>
                                    <p v-if="p.optional" class="text-xs text-slate-500">Optional subject</p>
                                </div>
                                <button v-if="p.date" type="button" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md border border-slate-300 text-slate-500 hover:bg-slate-100 hover:text-slate-800 md:hidden dark:border-slate-700 dark:hover:bg-slate-800" :title="`Clear ${p.name}`" @click="clearRow(p)">
                                    <XMarkIcon class="h-4 w-4" aria-hidden="true" /><span class="sr-only">Clear</span>
                                </button>
                            </div>
                            <div class="col-span-2 min-w-0 md:col-span-1">
                                <input v-model="p.date" type="date" class="field !h-9 w-full min-w-0" :aria-label="`Date of ${p.name}`" @focus="active = i" />
                                <p v-if="p.date" class="mt-1 text-xs" :class="offReason(p.date) ? 'font-semibold text-red-700 dark:text-red-400' : 'text-slate-500'">
                                    {{ weekday(p.date) }}<template v-if="offReason(p.date)"> · ⚠ Off day: {{ offReason(p.date) }}</template>
                                </p>
                                <p v-if="err(i, 'date')" class="mt-1 text-xs text-red-600">{{ err(i, 'date') }}</p>
                            </div>
                            <div class="min-w-0">
                                <label class="mb-0.5 block text-[11px] text-slate-500 md:hidden" :for="`s-${i}`">Starts</label>
                                <input :id="`s-${i}`" v-model="p.starts_at" type="time" class="field !h-9 w-full min-w-0" :aria-label="`Start of ${p.name}`" @focus="active = i" />
                                <p v-if="err(i, 'starts_at')" class="mt-1 text-xs text-red-600">{{ err(i, 'starts_at') }}</p>
                            </div>
                            <div class="min-w-0">
                                <label class="mb-0.5 block text-[11px] text-slate-500 md:hidden" :for="`e-${i}`">Ends</label>
                                <input :id="`e-${i}`" v-model="p.ends_at" type="time" class="field !h-9 w-full min-w-0" :aria-label="`End of ${p.name}`" @focus="active = i" />
                                <p v-if="err(i, 'ends_at')" class="mt-1 text-xs text-red-600">{{ err(i, 'ends_at') }}</p>
                            </div>
                            <button v-if="p.date" type="button" class="hidden h-9 w-9 items-center justify-center rounded-md border border-slate-300 text-slate-500 hover:bg-slate-100 hover:text-slate-800 md:inline-flex dark:border-slate-700 dark:hover:bg-slate-800" :title="`Clear ${p.name}`" @click="clearRow(p)">
                                <XMarkIcon class="h-4 w-4" aria-hidden="true" /><span class="sr-only">Clear</span>
                            </button>
                            <span v-else class="hidden md:block" />
                        </li>
                    </ul>

                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-4 py-3 dark:border-slate-800 dark:bg-slate-900/60">
                        <p class="mr-auto text-xs text-slate-500">Subjects left without a date are not changed.</p>
                        <Link :href="back" class="btn">Cancel</Link>
                        <button type="button" class="btn btn-primary" :disabled="form.processing || !dated" @click="save">{{ form.processing ? 'Saving…' : 'Save routine' }}</button>
                    </div>
                </section>
            </div>

            <!-- calendar with the off days -->
            <aside class="space-y-3 xl:sticky xl:top-4 xl:self-start" aria-label="Calendar">
                <section class="panel p-3">
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Pick from the calendar</h2>
                    <p v-if="form.papers[active]" class="mt-0.5 text-xs text-slate-500">Choosing a day sets the date of <b class="text-slate-800 dark:text-slate-200">{{ form.papers[active].name }}</b>.</p>
                    <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-slate-600 dark:text-slate-400">
                        <span class="inline-flex items-center gap-1"><i class="inline-block h-3 w-3 rounded bg-red-200 dark:bg-red-900"></i>Off day</span>
                        <span class="inline-flex items-center gap-1"><i class="inline-block h-3 w-3 rounded bg-blue-600"></i>Has a paper</span>
                        <span class="inline-flex items-center gap-1"><i class="inline-block h-3 w-3 rounded border border-slate-300 bg-amber-50 dark:border-slate-600 dark:bg-amber-950/40"></i>Exam dates</span>
                    </div>
                    <div class="mt-3 max-h-[60vh] space-y-4 overflow-y-auto pr-1">
                        <div v-for="m in months" :key="m.key">
                            <p class="mb-1 text-xs font-semibold text-slate-700 dark:text-slate-300">{{ m.title }}</p>
                            <div class="grid grid-cols-7 gap-1 text-center text-[11px]">
                                <span v-for="(w, i) in ['S', 'M', 'T', 'W', 'T', 'F', 'S']" :key="w + i" class="py-0.5 font-medium text-slate-400">{{ w }}</span>
                                <span v-for="b in m.blanks" :key="'b' + b" />
                                <button v-for="day in m.days" :key="day" type="button"
                                        class="aspect-square rounded text-xs transition-colors"
                                        :class="[
                                            offReason(day) ? 'cursor-not-allowed bg-red-100 text-red-700 line-through decoration-red-400/60 dark:bg-red-950/60 dark:text-red-300'
                                                : used[day] ? 'bg-blue-600 font-semibold text-white'
                                                : inExam(day) ? 'bg-amber-50 text-slate-800 hover:bg-blue-100 dark:bg-amber-950/30 dark:text-slate-200 dark:hover:bg-blue-900/50'
                                                : 'text-slate-700 hover:bg-blue-100 dark:text-slate-300 dark:hover:bg-blue-900/50',
                                            day === today ? 'ring-1 ring-slate-400' : '',
                                        ]"
                                        :title="offReason(day) ? `Off day: ${offReason(day)}` : used[day] ? used[day].join(', ') : nice(day)"
                                        :aria-label="`${nice(day)}${offReason(day) ? ', off day: ' + offReason(day) : ''}`"
                                        :aria-disabled="!!offReason(day)" @click="pick(day)">{{ Number(day.slice(8)) }}</button>
                            </div>
                        </div>
                    </div>
                </section>

                <section v-if="offList.length" class="panel p-3">
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Off days shown</h2>
                    <ul class="mt-2 max-h-48 space-y-1 overflow-y-auto pr-1 text-xs">
                        <li v-for="[d, why] in offList" :key="d" class="flex items-center justify-between gap-2">
                            <span class="font-medium text-slate-700 dark:text-slate-300">{{ nice(d) }} <span class="text-slate-400">{{ weekday(d).slice(0, 3) }}</span></span>
                            <span class="truncate text-red-700 dark:text-red-400">{{ why }}</span>
                        </li>
                    </ul>
                </section>
            </aside>
        </div>
    </Shell>
</template>
