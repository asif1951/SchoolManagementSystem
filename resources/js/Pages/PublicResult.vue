<script setup>
import PublicNavbar from '@/Components/PublicNavbar.vue'
import PublicFooter from '@/Components/PublicFooter.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Head } from '@inertiajs/vue3'
import { computed, reactive, ref } from 'vue'

const props = defineProps({ hero: Object, exams: { type: Array, default: () => [] } })
const years = computed(() => [...new Set(props.exams.map((e) => e.year))])
const f = reactive({ year: props.exams[0]?.year ?? '', exam: props.exams[0]?.id ?? '', student_id: '', date_of_birth: '' })
const list = computed(() => props.exams.filter((e) => e.year === f.year))
const result = ref(null)
const error = ref('')
const busy = ref(false)
const find = async () => {
    busy.value = true; error.value = ''; result.value = null
    try { result.value = (await window.axios.post(route('result.fetch'), { exam: f.exam, student_id: f.student_id, date_of_birth: f.date_of_birth })).data }
    catch (e) { error.value = e.response?.status === 429 ? t('Too many attempts. Please wait a minute and try again.') : (e.response?.data?.errors ? Object.values(e.response.data.errors)[0][0] : (e.response?.data?.message || t('The result could not be loaded.'))) }
    busy.value = false
}
const { t, num } = usePublicLang()
const print = () => window.print()
</script>

<template>
    <Head :title="t('Result')" />
    <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-100">
        <PublicNavbar class="print:hidden" />
        <main class="mx-auto max-w-3xl px-4 py-8">
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ t('Examination Result') }}</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-400 print:hidden">{{ t('Enter the student ID and date of birth to see a published result.') }}</p>
            <p v-if="!exams.length" class="mt-6 rounded-lg border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">{{ t('No result has been published yet.') }}</p>
            <form v-else class="mt-5 grid gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-2 dark:border-slate-800 dark:bg-slate-900 print:hidden" @submit.prevent="find">
                <label><span class="field-label">{{ t('Year') }}</span><select v-model="f.year" class="field" @change="f.exam = list[0]?.id ?? ''"><option v-for="y in years" :key="y" :value="y">{{ num(y) }}</option></select></label>
                <label><span class="field-label">{{ t('Examination') }}</span><select v-model="f.exam" class="field" required><option v-for="e in list" :key="e.id" :value="e.id">{{ e.name }}</option></select></label>
                <label><span class="field-label">{{ t('Student ID') }}</span><input v-model="f.student_id" class="field" maxlength="30" required autocomplete="off" inputmode="numeric"></label>
                <label><span class="field-label">{{ t('Date of birth') }}</span><input v-model="f.date_of_birth" type="date" class="field" required></label>
                <div class="sm:col-span-2"><button type="submit" class="btn btn-primary w-full" :disabled="busy">{{ t(busy ? 'Searching…' : 'Show result') }}</button></div>
            </form>
            <p v-if="error" class="mt-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300" role="alert">{{ error }}</p>
            <section v-if="result" class="mt-6 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div><h2 class="text-lg font-bold">{{ result.student.name }}</h2><p class="text-sm text-slate-600 dark:text-slate-400">{{ result.student.class }} · {{ t('roll') }} {{ num(result.student.roll || '—') }} · {{ t('Student ID') }} {{ num(result.student.code) }}</p><p class="text-sm text-slate-600 dark:text-slate-400">{{ result.student.exam }} {{ num(result.student.year) }}</p></div>
                    <button type="button" class="btn print:hidden" @click="print">⎙ {{ t('Print') }}</button>
                </div>
                <dl class="my-3 grid grid-cols-2 gap-2 sm:grid-cols-5">
                    <div v-for="c in [['Result', result.summary.status], ['GPA', result.summary.gpa === null ? '—' : result.summary.gpa.toFixed(2)], ['Grade', result.summary.grade ?? '—'], ['Total', `${result.summary.total}/${result.summary.full}`], ['Position', result.summary.position ?? '—']]" :key="c[0]" class="rounded-md border border-slate-200 px-3 py-2 dark:border-slate-700"><dt class="text-xs text-slate-500 dark:text-slate-400">{{ t(c[0]) }}</dt><dd class="font-semibold">{{ t(num(c[1])) }}</dd></div>
                </dl>
                <div class="overflow-x-auto"><table class="data-table"><thead><tr><th>{{ t('Subject') }}</th><th class="text-right">{{ t('Marks') }}</th><th class="text-right">{{ t('Full') }}</th><th>{{ t('Grade') }}</th><th class="text-right">{{ t('Point') }}</th></tr></thead>
                    <tbody><tr v-for="s in result.subjects" :key="s.name"><td>{{ s.name }}<span v-if="s.optional" class="text-xs text-slate-500 dark:text-slate-400"> ({{ t('optional') }})</span></td><td class="text-right">{{ s.absent ? t('Absent') : num(s.mark ?? '—') }}</td><td class="text-right">{{ num(s.full) }}</td><td>{{ s.grade ?? '—' }}</td><td class="text-right">{{ num(s.point ?? '—') }}</td></tr></tbody></table></div>
            </section>
        </main>
        <div class="print:hidden"><PublicFooter /></div>
    </div>
</template>
