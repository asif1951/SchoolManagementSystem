<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({ years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number, result: Object, state: Object, can: Object })
const search = ref('')
const status = ref('')
const sort = ref('roll')
const rows = computed(() => {
    const q = search.value.trim().toLowerCase()
    const list = (props.result?.rows ?? []).filter((r) => (!status.value || r.status === status.value) && (!q || r.name.toLowerCase().includes(q) || String(r.roll) === q))
    return sort.value === 'position' ? [...list].sort((a, b) => (a.position ?? 1e9) - (b.position ?? 1e9)) : list
})
const busy = ref(false)
const run = (action) => {
    let accept = false
    if (action === 'publish') {
        const n = props.result.summary.incomplete
        if (!window.confirm(`Publish this result to the public page?${n ? `\n\n${n} student(s) have incomplete marks.` : ''}`)) return
        accept = n > 0
    }
    if (action === 'unpublish' && !window.confirm('Take this result off the public page?')) return
    router.post(route('exam.results.action'), { exam: props.examId, action, classes: [props.classId], accept_incomplete: accept }, { preserveScroll: true, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false } })
}
const look = { Passed: 'bg-green-100 text-green-900', Failed: 'bg-red-100 text-red-900', Incomplete: 'bg-slate-200 text-slate-700' }
</script>

<template>
    <Shell title="Class Wise Result" subtitle="The result of a class as the marks stand now." route="exam.results.class" v-bind="{ years, year, exams, examId, classes, classId }" need-class>
        <template #actions>
            <template v-if="result">
                <a class="btn" target="_blank" rel="noopener" :href="route('exam.print.tabulation', { exam: examId, class: classId })">⎙ Tabulation</a>
                <a class="btn" target="_blank" rel="noopener" :href="route('exam.print.marksheets', { exam: examId, class: classId })">⎙ Marksheets</a>
            </template>
        </template>
        <template v-if="result">
            <div class="mb-3 flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900">
                <span v-if="state.published_at" class="badge bg-green-100 text-green-900">Published</span><span v-else-if="state.stale" class="badge bg-orange-100 text-orange-900">Marks changed after processing</span><span v-else-if="state.processed_at" class="badge bg-brand-100 text-brand-900">Processed, not published</span><span v-else class="badge bg-slate-100 text-slate-700">Not processed</span>
                <span>{{ result.summary.students }} students · {{ result.summary.passed }} passed · {{ result.summary.failed }} failed · {{ result.summary.incomplete }} incomplete · pass rate {{ result.summary.pass_rate ?? '—' }}%</span><span class="flex-1" />
                <button v-if="can.process && !state.published_at" type="button" class="btn btn-primary" :disabled="busy" @click="run('process')">Process result</button>
                <button v-if="can.publish && state.processed_at && !state.stale && !state.published_at" type="button" class="btn" :disabled="busy" @click="run('publish')">Publish</button>
                <button v-if="can.publish && state.published_at" type="button" class="btn btn-danger" :disabled="busy" @click="run('unpublish')">Unpublish</button>
            </div>
            <p v-if="result.shares.length" class="mb-2 text-sm text-slate-600 dark:text-slate-400">Marks combined: {{ result.shares.map((s) => `${s.name} ${s.percent}%`).join(' + ') }}</p>
            <div class="mb-2 flex flex-wrap gap-2">
                <input v-model="search" type="search" class="field !w-56" placeholder="Search name or roll" aria-label="Search">
                <select v-model="status" class="field !w-auto" aria-label="Result"><option value="">All results</option><option>Passed</option><option>Failed</option><option>Incomplete</option></select>
                <select v-model="sort" class="field !w-auto" aria-label="Order"><option value="roll">By roll</option><option value="position">By position</option></select>
            </div>
            <div class="max-h-[70vh] overflow-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <table class="w-full border-collapse text-sm">
                    <thead class="sticky top-0 z-10 bg-slate-100 text-xs dark:bg-slate-800"><tr><th class="sticky left-0 z-20 min-w-[12rem] bg-slate-100 px-3 py-2 text-left dark:bg-slate-800">Roll · Name</th><th v-for="s in result.subjects" :key="s.id" class="px-2" :title="s.name">{{ s.short }}</th><th class="px-2">Total</th><th class="px-2">GPA</th><th class="px-2">Grade</th><th class="px-2">Result</th><th class="px-2">Pos.</th><th /></tr></thead>
                    <tbody><tr v-for="r in rows" :key="r.id" class="border-t border-slate-100 dark:border-slate-800">
                        <th class="sticky left-0 max-w-[16rem] truncate bg-white px-3 py-1.5 text-left font-medium dark:bg-slate-900"><span class="mr-2 tabular-nums text-slate-500">{{ r.roll || '—' }}</span>{{ r.name }}</th>
                        <td v-for="s in result.subjects" :key="s.id" class="px-2 text-center tabular-nums" :class="r.cells[s.id]?.fail && 'font-semibold text-red-700'">{{ !r.cells[s.id] ? '—' : r.cells[s.id].absent ? 'AB' : r.cells[s.id].mark ?? '·' }}</td>
                        <td class="px-2 text-center font-semibold tabular-nums">{{ r.total }}</td><td class="px-2 text-center tabular-nums">{{ r.gpa === null ? '—' : Number(r.gpa).toFixed(2) }}</td><td class="px-2 text-center">{{ r.grade ?? '—' }}</td><td class="px-2 text-center"><span class="badge" :class="look[r.status]">{{ r.status }}</span></td><td class="px-2 text-center">{{ r.position ?? '—' }}</td>
                        <td class="px-2"><a class="text-brand-700 hover:underline" target="_blank" rel="noopener" :href="route('exam.print.marksheets', { exam: examId, class: classId, student: r.id })">Marksheet</a></td>
                    </tr></tbody>
                </table>
            </div>
        </template>
    </Shell>
</template>
