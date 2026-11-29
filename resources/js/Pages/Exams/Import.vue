<script setup>
/** Import Result: upload → check (nothing saved) → save through the same rules as typing the marks. */
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({ years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number, blocked: String })
const file = ref(null)
const preview = ref(null)
const error = ref('')
const busy = ref(false)
watch(() => [props.examId, props.classId], () => { preview.value = null; error.value = ''; file.value = null })
const check = async () => {
    busy.value = true; error.value = ''; preview.value = null
    const data = new FormData()
    data.append('exam', props.examId); data.append('class', props.classId); data.append('file', file.value)
    try { preview.value = (await window.axios.post(route('exam.results.preview'), data)).data }
    catch (e) { error.value = e.response?.data?.errors ? Object.values(e.response.data.errors)[0][0] : (e.response?.data?.message || 'The file could not be checked.') }
    busy.value = false
}
const count = computed(() => preview.value?.subjects.reduce((n, s) => n + s.rows.length, 0) ?? 0)
const save = () => router.post(route('exam.marks.save'), { _method: 'put', exam: props.examId, class: props.classId, subjects: preview.value.subjects.map((s) => ({ id: s.id, revision: s.revision, rows: s.rows })) },
    { preserveScroll: true, preserveState: true, onStart: () => { busy.value = true }, onSuccess: () => { preview.value = null }, onError: (e) => { error.value = Object.values(e)[0] }, onFinish: () => { busy.value = false } })
</script>

<template>
    <Shell title="Import Result" subtitle="Marks of a class from Excel or CSV." route="exam.results.import" v-bind="{ years, year, exams, examId, classes, classId }" need-class>
        <div v-if="blocked" class="rounded-md border border-orange-300 bg-orange-50 px-4 py-3 text-sm text-orange-950" role="status">
            <p class="font-semibold">{{ blocked }}</p>
            <p v-if="exams.find((e) => e.id === examId)?.status !== 'open'" class="mt-1">Set the exam to <b>Open for marks</b> in <Link class="font-semibold underline" :href="route('exam.list', { year })">Exam List and Filter</Link>, then come back.</p>
        </div>
        <ol v-else class="mb-4 list-decimal space-y-3 rounded-lg border border-slate-200 bg-white p-4 pl-8 text-sm dark:border-slate-800 dark:bg-slate-900">
            <li>Download this class's file, which already lists its students and subjects: <a class="btn ml-2 !h-8" :href="route('exam.results.template', { exam: examId, class: classId })">⇩ Download template</a></li>
            <li>Type the marks. Write <b>AB</b> for absent. An empty cell changes nothing; <b>-</b> means the student does not take the subject.</li>
            <li>Upload it and check: <span class="mt-1 flex flex-wrap gap-2"><input type="file" accept=".xlsx,.csv" class="field !w-auto" aria-label="Marks file" @change="file = $event.target.files[0] || null; preview = null"><button type="button" class="btn btn-primary" :disabled="!file || busy" @click="check">{{ busy && !preview ? 'Checking…' : 'Check file' }}</button></span></li>
        </ol>
        <p v-if="error" class="mb-3 rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ error }}</p>
        <section v-if="preview" class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <p class="font-semibold">{{ count }} mark(s) will change · {{ preview.unchanged }} already the same · {{ preview.error_count }} problem(s)</p>
            <ul v-if="preview.subjects.length" class="mt-2"><li v-for="s in preview.subjects" :key="s.id">{{ s.name }}: {{ s.rows.length }} student(s)</li></ul>
            <ul v-if="preview.errors.length" class="mt-2 max-h-52 overflow-auto rounded-md border border-yellow-300 bg-yellow-50 px-3 py-2 text-yellow-950"><li v-for="(e, i) in preview.errors" :key="i">Row {{ e.row }}: {{ e.reason }}</li></ul>
            <p v-if="preview.errors.length" class="mt-1 text-xs text-slate-500">Rows with problems are left out. Correct the file and check again to include them.</p>
            <button type="button" class="btn btn-primary mt-3" :disabled="busy || !count" @click="save">Save {{ count }} mark(s)</button>
        </section>
    </Shell>
</template>
