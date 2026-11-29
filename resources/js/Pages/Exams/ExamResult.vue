<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({ years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number, rows: Array, can: Object })
const chosen = ref([])
watch(() => props.examId, () => { chosen.value = [] })
const all = computed({ get: () => props.rows.length > 0 && chosen.value.length === props.rows.length, set: (v) => { chosen.value = v ? props.rows.map((r) => r.id) : [] } })
const busy = ref(false)
const run = (action, ids = chosen.value) => {
    let accept = false
    if (action === 'publish') {
        const incomplete = props.rows.filter((r) => ids.includes(r.id)).reduce((n, r) => n + Number(r.incomplete || 0), 0)
        if (!window.confirm(`Publish ${ids.length} class result(s) to the public page?${incomplete ? `\n\n${incomplete} student(s) have incomplete marks and will be published as Incomplete.` : ''}`)) return
        accept = incomplete > 0
    }
    if (action === 'unpublish' && !window.confirm('Take these results off the public page?')) return
    router.post(route('exam.results.action'), { exam: props.examId, action, classes: ids, accept_incomplete: accept }, { preserveScroll: true, preserveState: true, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false } })
}
const totals = computed(() => props.rows.reduce((t, r) => ({ students: t.students + Number(r.students || 0), passed: t.passed + Number(r.passed || 0), failed: t.failed + Number(r.failed || 0), top: t.top + Number(r.top || 0) }), { students: 0, passed: 0, failed: 0, top: 0 }))
</script>

<template>
    <Shell title="Exam Wise Result" subtitle="Process, check and publish the result of each class." route="exam.results.exam" v-bind="{ years, year, exams, examId, classes, classId }" hide-class>
        <dl class="mb-3 grid grid-cols-2 gap-2 sm:grid-cols-5">
            <div v-for="c in [['Students', totals.students], ['Passed', totals.passed], ['Failed', totals.failed], ['GPA 5', totals.top], ['Pass rate', totals.passed + totals.failed ? `${(totals.passed / (totals.passed + totals.failed) * 100).toFixed(1)}%` : '—']]" :key="c[0]" class="rounded-lg border border-slate-200 bg-white px-3 py-2 dark:border-slate-800 dark:bg-slate-900"><dt class="text-xs text-slate-500">{{ c[0] }}</dt><dd class="text-lg font-semibold">{{ c[1] }}</dd></div>
        </dl>
        <div v-if="can.process" class="mb-2 flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary" :disabled="busy || !chosen.length" @click="run('process')">{{ busy ? 'Working…' : `Process (${chosen.length})` }}</button>
            <template v-if="can.publish"><button type="button" class="btn" :disabled="busy || !chosen.length" @click="run('publish')">Publish</button><button type="button" class="btn" :disabled="busy || !chosen.length" @click="run('unpublish')">Unpublish</button></template>
        </div>
        <p v-if="!rows.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No class of this exam is available to you.</p>
        <div v-else class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[900px]">
                <thead><tr><th v-if="can.process"><input v-model="all" type="checkbox" aria-label="Choose all"></th><th>Class</th><th>State</th><th class="text-right">Students</th><th class="text-right">Passed</th><th class="text-right">Failed</th><th class="text-right">Incomplete</th><th class="text-right">GPA 5</th><th class="text-right">Avg GPA</th><th class="text-right">Pass %</th><th></th></tr></thead>
                <tbody><tr v-for="r in rows" :key="r.id">
                    <td v-if="can.process"><input v-model="chosen" type="checkbox" :value="r.id" :aria-label="r.label"></td><td class="font-medium">{{ r.label }}</td>
                    <td><span v-if="r.published_at" class="badge bg-green-100 text-green-900">Published</span><span v-else-if="r.stale" class="badge bg-orange-100 text-orange-900">Marks changed</span><span v-else-if="r.processed_at" class="badge bg-brand-100 text-brand-900">Processed</span><span v-else class="badge bg-slate-100 text-slate-700">Not processed</span></td>
                    <td v-for="k in ['students', 'passed', 'failed', 'incomplete', 'top', 'gpa', 'pass_rate']" :key="k" class="text-right tabular-nums">{{ r[k] ?? '—' }}</td>
                    <td><Link class="font-medium text-brand-700 hover:underline" :href="route('exam.results.class', { exam: examId, class: r.id })">Open</Link></td>
                </tr></tbody>
            </table>
        </div>
    </Shell>
</template>
