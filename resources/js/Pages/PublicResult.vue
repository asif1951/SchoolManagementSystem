<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'

// one page for the three results a student finds with their ID and date of birth
const props = defineProps({ page: String, exams: { type: Array, default: () => [] } })
const { t, num, lang, locale } = usePublicLang()

const TABS = {
    exam: ['Exam Result', '/result', 'result.fetch'],
    academic: ['Academic Result', '/academic-result', 'academic-result.fetch'],
    'class-test': ['Class Test Result', '/class-test-result', 'class-test-result.fetch'],
}
const [heading, href, address] = TABS[props.page]

const years = computed(() => [...new Set(props.exams.map((e) => e.year))])
const who = reactive({ student_id: '', date_of_birth: '' })
const exam = reactive({ year: props.exams[0]?.year ?? '', id: props.exams[0]?.id ?? '' })
const list = computed(() => props.exams.filter((e) => e.year === exam.year))

const found = ref(null)
const error = ref('')
const busy = ref(false)
const waiting = ref(false)       // the server is full: asking again by itself
let gone = false
onBeforeUnmount(() => { gone = true })

// On the day of a result the server may be full for a moment. The page then asks again by itself, a little later each
// time and never together with the others, so nobody has to press the button over and over.
const FULL = [500, 502, 503, 504, 508]
const ask = async (data) => {
    for (let turn = 0; ; turn++) {
        try {
            return (await window.axios.post(route(address), data, { timeout: 30000 })).data
        } catch (e) {
            const status = e.response?.status
            if (gone || turn >= 7 || (status && !FULL.includes(status))) throw e
            waiting.value = true
            await new Promise((done) => setTimeout(done, Math.min(15000, 1000 * 2 ** turn) * (0.5 + Math.random())))
        }
    }
}
let last = {}
const load = async (more = {}) => {
    if (busy.value) return
    busy.value = true; error.value = ''; last = more
    try {
        found.value = await ask({ ...who, ...(props.page === 'exam' ? { exam: exam.id } : {}), ...more })
    } catch (e) {
        const d = e.response?.data
        error.value = t((d?.errors && Object.values(d.errors)[0][0]) || (e.response?.status < 500 && d?.message) || 'The result could not be loaded. Please try again in a moment.')
    }
    busy.value = waiting.value = false
}
const find = () => { found.value = null; load() }
const forget = () => { found.value = null; error.value = '' }
// the exam and subject names come from the server in the chosen language
watch(lang, () => found.value && load(last))

const results = computed(() => (!found.value ? [] : props.page === 'exam' ? [found.value] : found.value.results ?? []))
const student = computed(() => found.value?.student ?? results.value[0]?.student)
const nameOf = (s) => (lang.value === 'bn' && s.name_bn) || s.name
const figures = (s) => [['Result', t(s.status)], ['GPA', s.gpa === null ? '—' : num(s.gpa.toFixed(2))], ['Grade', s.grade ?? '—'], ['Total', num(`${s.total}/${s.full}`)], ['Position', num(s.position ?? '—')]]
const day = (v) => new Date(`${v}T00:00:00`).toLocaleDateString(locale(), { day: 'numeric', month: 'short', year: 'numeric' })
const print = () => window.print()

const small = 'mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400'
const input = 'h-11 w-full rounded-lg border-slate-300 bg-slate-50 py-0 text-sm text-slate-900 focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100'
const card = 'rounded-[14px] border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900 print:border-slate-300 print:bg-white print:text-black print:shadow-none'
const action = 'flex h-11 w-full items-center justify-center rounded-lg bg-[#12306b] px-5 text-sm font-bold text-white transition hover:bg-[#1d448f] disabled:cursor-not-allowed disabled:opacity-60'
const plain = 'h-10 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-[#12306b] transition hover:border-[#e8b949] disabled:opacity-40 dark:border-slate-700 dark:bg-slate-900 dark:text-[#9dbbf5]'
</script>

<template>
    <Frame :title="t(heading)" :heading="t(heading)" :href="href">
        <div class="mx-auto max-w-5xl space-y-4">
            <nav class="flex flex-wrap gap-2 print:hidden" :aria-label="t('Result')">
                <Link v-for="([name, url], key) in TABS" :key="key" :href="url" :aria-current="key === page ? 'page' : undefined" class="rounded-full border px-3 py-2 text-[13px] font-semibold transition sm:px-4 sm:text-sm" :class="key === page ? 'border-[#12306b] bg-[#12306b] text-white dark:border-[#e8b949]' : 'border-slate-200 bg-white text-slate-600 hover:border-[#e8b949] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300'">{{ t(name) }}</Link>
            </nav>

            <div v-if="page === 'exam' && !exams.length" class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center dark:border-slate-700 dark:bg-slate-900">
                <p class="text-4xl" aria-hidden="true">📋</p>
                <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">{{ t('No result has been published yet.') }}</p>
            </div>

            <form v-else :class="[card, 'p-4 print:hidden']" @submit.prevent="find">
                <p class="mb-3 text-sm text-slate-600 dark:text-slate-400">{{ t('Enter the student ID and date of birth to see a published result.') }}</p>
                <div class="grid gap-3 sm:grid-cols-2 sm:items-end" :class="page === 'exam' ? 'lg:grid-cols-[7rem_1.3fr_1fr_1fr_auto]' : 'lg:grid-cols-[1fr_1fr_auto]'">
                    <template v-if="page === 'exam'">
                        <label><span :class="small">{{ t('Year') }}</span><select v-model="exam.year" :class="input" @change="exam.id = list[0]?.id ?? ''; forget()"><option v-for="y in years" :key="y" :value="y">{{ num(y) }}</option></select></label>
                        <label><span :class="small">{{ t('Examination') }}</span><select v-model="exam.id" :class="input" required @change="forget"><option v-for="e in list" :key="e.id" :value="e.id">{{ e.name }}</option></select></label>
                    </template>
                    <label><span :class="small">{{ t('Student ID') }}</span><input v-model="who.student_id" :class="input" maxlength="30" required autocomplete="off" inputmode="numeric" @input="forget"></label>
                    <label><span :class="small">{{ t('Date of birth') }}</span><input v-model="who.date_of_birth" type="date" :class="input" required @input="forget"></label>
                    <button type="submit" :class="[action, 'sm:col-span-2 lg:col-span-1 lg:w-40']" :disabled="busy">{{ t(busy ? 'Searching…' : 'Show result') }}</button>
                </div>
            </form>

            <p v-if="waiting" class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200" role="status">⏳ {{ t('Many people are looking at results now. Yours will come by itself, please keep this page open.') }}</p>
            <p v-if="error" class="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/50 dark:text-red-200" role="alert">{{ error }}</p>

            <template v-if="found && student">
                <section :class="[card, 'flex flex-col gap-3 p-4 sm:flex-row sm:items-end sm:justify-between']">
                    <div class="min-w-0">
                        <h2 class="break-words text-lg font-extrabold text-[#0b1f48] dark:text-white print:text-black">{{ nameOf(student) }}</h2>
                        <p class="text-sm text-slate-600 dark:text-slate-400"><template v-if="student.class">{{ student.class }} · </template>{{ t('roll') }} {{ num(student.roll || '—') }} · {{ t('Student ID') }} {{ num(student.code) }}</p>
                    </div>
                    <div class="flex flex-wrap items-end gap-2 print:hidden">
                        <label v-if="found.years?.length > 1" class="flex-1 sm:flex-none"><span :class="small">{{ t('Year') }}</span><select :value="found.year" :class="[input, '!h-10 sm:w-28']" :disabled="busy" @change="load({ year: $event.target.value })"><option v-for="y in found.years" :key="y" :value="y">{{ num(y) }}</option></select></label>
                        <label v-if="found.subjects && page === 'class-test'" class="flex-1 sm:flex-none"><span :class="small">{{ t('Subject') }}</span><select :value="found.subject" :class="[input, '!h-10 sm:w-48']" :disabled="busy" @change="load({ year: found.year, subject: $event.target.value || null })"><option value="">{{ t('All subjects') }}</option><option v-for="s in found.subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
                        <button type="button" :class="plain" @click="print">⎙ {{ t('Print') }}</button>
                    </div>
                </section>

                <section v-for="r in results" :key="`${r.student.exam}-${r.student.year}-${r.student.class}`" :class="[card, 'overflow-hidden print:break-inside-avoid']">
                    <h3 class="bg-[#12306b] px-4 py-3 font-extrabold text-white print:bg-white print:text-black">{{ r.student.exam }} {{ num(r.student.year) }}</h3>
                    <dl class="grid grid-cols-2 gap-2 p-3 sm:grid-cols-5 sm:p-4">
                        <div v-for="[name, figure] in figures(r.summary)" :key="name" class="rounded-lg border border-slate-200 px-3 py-2 dark:border-slate-700"><dt class="text-xs text-slate-500 dark:text-slate-400">{{ t(name) }}</dt><dd class="font-bold text-[#0b1f48] dark:text-white print:text-black">{{ figure }}</dd></div>
                    </dl>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead><tr class="border-y border-slate-200 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400"><th class="px-4 py-2.5 text-left">{{ t('Subject') }}</th><th v-for="h in ['Marks', 'Full', 'Grade', 'Point']" :key="h" class="px-3 py-2.5 !text-right">{{ t(h) }}</th></tr></thead>
                            <tbody>
                                <tr v-for="s in r.subjects" :key="s.name" class="border-b border-slate-100 last:border-0 dark:border-slate-800">
                                    <td class="px-4 py-2.5">{{ s.name }}<span v-if="s.optional" class="text-xs text-slate-500 dark:text-slate-400"> ({{ t('optional') }})</span></td>
                                    <td class="px-3 py-2.5 text-right font-semibold tabular-nums">{{ s.absent ? t('Absent') : num(s.mark ?? '—') }}</td><td class="px-3 py-2.5 text-right tabular-nums">{{ num(s.full) }}</td><td class="px-3 py-2.5 text-right font-semibold">{{ s.grade ?? '—' }}</td><td class="px-3 py-2.5 text-right tabular-nums">{{ num(s.point ?? '—') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section v-if="found.tests" :class="[card, 'overflow-hidden']">
                    <table class="hidden w-full text-sm sm:table print:table">
                        <thead><tr class="bg-[#12306b] text-white print:bg-white print:text-black"><th class="px-4 py-3 text-left">{{ t('Class test') }}</th><th class="px-3 py-3 text-left">{{ t('Date') }}</th><th v-for="h in ['Marks', 'Highest', 'Position']" :key="h" class="px-4 py-3 !text-right">{{ t(h) }}</th></tr></thead>
                        <tbody>
                            <tr v-for="c in found.tests" :key="c.id" class="border-b border-slate-100 last:border-0 dark:border-slate-800">
                                <td class="px-4 py-2.5"><b class="block break-words font-semibold text-slate-900 dark:text-white print:text-black">{{ c.title }}</b><span class="text-xs text-slate-500 dark:text-slate-400">{{ c.subject }}</span></td>
                                <td class="whitespace-nowrap px-3 py-2.5">{{ day(c.date) }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 text-right tabular-nums"><span v-if="c.absent" class="font-semibold text-red-600 dark:text-red-400">{{ t('Absent') }}</span><template v-else><b>{{ num(c.mark) }}</b> / {{ num(c.full) }}</template></td>
                                <td class="px-4 py-2.5 text-right tabular-nums">{{ num(c.highest ?? '—') }}</td><td class="px-4 py-2.5 text-right font-semibold tabular-nums">{{ num(c.position ?? '—') }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <ul class="divide-y divide-slate-100 sm:hidden print:hidden dark:divide-slate-800">
                        <li v-for="c in found.tests" :key="c.id" class="flex items-start justify-between gap-3 px-4 py-3">
                            <span class="min-w-0"><b class="block break-words text-sm font-semibold text-slate-900 dark:text-white">{{ c.title }}</b><span class="block text-xs text-slate-500 dark:text-slate-400">{{ c.subject }} · {{ day(c.date) }}</span></span>
                            <span class="shrink-0 text-right text-sm tabular-nums"><span v-if="c.absent" class="font-semibold text-red-600 dark:text-red-400">{{ t('Absent') }}</span><template v-else><b>{{ num(c.mark) }}</b> / {{ num(c.full) }}</template><span class="block text-xs text-slate-500 dark:text-slate-400">{{ t('Position') }} {{ num(c.position ?? '—') }} · {{ t('Highest') }} {{ num(c.highest ?? '—') }}</span></span>
                        </li>
                    </ul>
                </section>
                <div v-if="found.pages > 1" class="flex items-center justify-between gap-2 print:hidden">
                    <button type="button" :class="plain" :disabled="busy || found.page <= 1" @click="load({ year: found.year, subject: found.subject || null, page: found.page - 1 })">‹ {{ t('Previous') }}</button>
                    <span class="text-sm text-slate-500 dark:text-slate-400">{{ num(found.page) }} / {{ num(found.pages) }}</span>
                    <button type="button" :class="plain" :disabled="busy || found.page >= found.pages" @click="load({ year: found.year, subject: found.subject || null, page: found.page + 1 })">{{ t('Next') }} ›</button>
                </div>
            </template>
        </div>
    </Frame>
</template>
