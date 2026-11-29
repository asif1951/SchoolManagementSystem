<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'

const props = defineProps({ search: String, found: Array, student: Object, exams: Array })
const q = ref(props.search)
const find = () => router.get(route('exam.results.student'), q.value.trim() ? { search: q.value.trim() } : {}, { preserveState: true })
const open = (id) => router.get(route('exam.results.student'), { student: id, ...(q.value.trim() ? { search: q.value.trim() } : {}) }, { preserveState: true })
</script>

<template>
    <Shell title="Per Student Result" subtitle="Find a student to see every exam.">
        <form class="mb-4 flex max-w-lg gap-2" @submit.prevent="find"><input v-model="q" type="search" class="field" maxlength="60" placeholder="Name, student ID or roll" aria-label="Find a student"><button type="submit" class="btn btn-primary">Search</button></form>
        <ul v-if="found.length && !student" class="mb-4 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
            <li v-for="s in found" :key="s.id"><button type="button" class="w-full px-4 py-2 text-left text-sm hover:bg-brand-50 dark:hover:bg-slate-800" @click="open(s.id)"><b>{{ s.name }}</b> · {{ s.class }} · roll {{ s.roll || '—' }} · {{ s.code }} · {{ s.year }}</button></li>
        </ul>
        <p v-else-if="search && !student" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No student of yours matches.</p>
        <template v-if="student">
            <p class="mb-3 text-sm"><b class="text-base">{{ student.name }}</b> · {{ student.class }} · roll {{ student.roll || '—' }} · {{ student.code }} · {{ student.year }}</p>
            <p v-if="!exams.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No exam marks for this student yet.</p>
            <section v-for="e in exams" :key="e.id" class="mb-4 overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-2 text-sm dark:border-slate-800">
                    <b>{{ e.name }} {{ e.year }}</b><span class="badge" :class="e.published ? 'bg-green-100 text-green-900' : 'bg-slate-100 text-slate-700'">{{ e.published ? 'Published' : 'Not published' }}</span>
                    <span>{{ e.status }} · GPA {{ e.gpa === null ? '—' : Number(e.gpa).toFixed(2) }} {{ e.grade }} · {{ e.total }}/{{ e.full }} · position {{ e.position ?? '—' }}</span><span class="flex-1" />
                    <a class="font-medium text-brand-700 hover:underline" target="_blank" rel="noopener" :href="route('exam.print.marksheets', { exam: e.id, class: e.class_id, student: student.id })">⎙ Marksheet</a>
                </div>
                <table class="data-table"><thead><tr><th>Subject</th><th class="text-right">Marks</th><th class="text-right">Full</th><th>Grade</th><th class="text-right">Point</th></tr></thead>
                    <tbody><tr v-for="c in e.cells" :key="c.subject" :class="c.fail && 'text-red-700'"><td>{{ c.subject }}<span v-if="c.optional" class="text-xs text-slate-500"> (optional)</span></td><td class="text-right">{{ c.absent ? 'Absent' : c.mark ?? '—' }}</td><td class="text-right">{{ c.full }}</td><td>{{ c.grade ?? '—' }}</td><td class="text-right">{{ c.point ?? '—' }}</td></tr></tbody></table>
            </section>
        </template>
    </Shell>
</template>
