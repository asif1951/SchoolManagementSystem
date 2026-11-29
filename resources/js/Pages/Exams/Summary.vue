<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'

const props = defineProps({ years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number, overall: Array, detail: Array, sheet: Object })
const open = reactive({})
const take = (c, s) => router.get(route('exam.summary'), { exam: props.examId, class: c, subject: s })
const present = reactive({})
watch(() => props.sheet, (s) => { Object.keys(present).forEach((k) => delete present[k]); for (const x of s?.students ?? []) present[x.id] = x.present ?? true }, { immediate: true })
const absent = computed(() => Object.values(present).filter((v) => !v).length)
const busy = ref(false)
const save = () => router.post(route('exam.attendance'), { exam: props.examId, class: props.classId, subject: props.sheet.subject_id, rows: props.sheet.students.map((s) => ({ student_id: s.id, present: present[s.id] })) },
    { preserveScroll: true, preserveState: true, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false } })
const pct = (v) => (v === null ? '—' : `${v}%`)
</script>

<template>
    <Shell title="Exam Summary" subtitle="Exam attendance: exam by exam, then class by class." route="exam.summary" v-bind="{ years, year, exams, examId, classes, classId }" class-optional>
        <template #actions><a v-if="examId && detail.length" class="btn" target="_blank" rel="noopener" :href="route('exam.print.summary', { exam: examId, ...(classId ? { class: classId } : {}) })">⎙ Print attendance</a></template>

        <section v-if="sheet" class="mb-5 rounded-lg border-2 border-brand-600 bg-white p-4 dark:bg-slate-900">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Attendance: {{ sheet.subject }}</h2><span class="text-sm">Present {{ sheet.students.length - absent }} · Absent {{ absent }}</span></div>
            <div class="grid max-h-96 gap-1 overflow-y-auto sm:grid-cols-2 lg:grid-cols-3">
                <label v-for="s in sheet.students" :key="s.id" class="flex cursor-pointer items-center gap-2 rounded-md border px-2 py-1.5 text-sm" :class="present[s.id] ? 'border-slate-200 dark:border-slate-700' : 'border-red-400 bg-red-50 text-red-900'">
                    <input v-model="present[s.id]" type="checkbox" :disabled="!sheet.can"><span class="w-8 tabular-nums text-slate-500">{{ s.roll }}</span><span class="min-w-0 flex-1 truncate">{{ s.name }}</span><b>{{ present[s.id] ? 'P' : 'A' }}</b>
                </label>
            </div>
            <div class="mt-3 flex gap-2"><button v-if="sheet.can" type="button" class="btn btn-primary" :disabled="busy" @click="save">Save attendance</button><Link class="btn" :href="route('exam.summary', { exam: examId, class: classId })">Close</Link></div>
        </section>

        <section v-if="overall" class="mb-5">
            <h2 class="mb-2 text-sm font-semibold">Overall, exam by exam ({{ year }})</h2>
            <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <table class="data-table"><thead><tr><th>Exam</th><th class="text-right">Students</th><th class="text-right">Present sittings</th><th class="text-right">Absent sittings</th><th class="text-right">Attendance</th></tr></thead>
                    <tbody><tr v-for="e in overall" :key="e.id" :class="e.id === examId && 'bg-brand-50 dark:bg-slate-800'"><td><Link class="font-medium text-brand-700 hover:underline" :href="route('exam.summary', { exam: e.id })">{{ e.name }}</Link></td><td class="text-right">{{ e.students }}</td><td class="text-right">{{ e.present }}</td><td class="text-right">{{ e.absent }}</td><td class="text-right font-semibold">{{ pct(e.percent) }}</td></tr></tbody></table>
            </div>
        </section>

        <h2 class="mb-2 text-sm font-semibold">Class wise</h2>
        <p v-if="!detail.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No class to show.</p>
        <div v-for="c in detail" :key="c.id" class="mb-2 rounded-lg border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900">
            <button type="button" class="flex w-full flex-wrap items-center gap-x-4 gap-y-1 text-left" :aria-expanded="open[c.id] ?? !!classId" @click="open[c.id] = !(open[c.id] ?? !!classId)">
                <b class="min-w-[10rem]">{{ (open[c.id] ?? !!classId) ? '▾' : '▸' }} {{ c.label }}</b><span>Present {{ c.present }}</span><span class="text-red-700">Absent {{ c.absent }}</span><span class="text-slate-500">Not recorded {{ c.missing }}</span><span class="flex-1" /><b>{{ pct(c.percent) }}</b>
            </button>
            <div v-if="open[c.id] ?? !!classId" class="mt-2 overflow-x-auto">
                <table class="data-table"><thead><tr><th>Subject</th><th class="text-right">Students</th><th class="text-right">Present</th><th class="text-right">Absent</th><th class="text-right">Not recorded</th><th class="text-right">Attendance</th><th></th></tr></thead>
                    <tbody><tr v-for="s in c.subjects" :key="s.subject_id"><td>{{ s.subject }}</td><td class="text-right">{{ s.expected }}</td><td class="text-right">{{ s.present }}</td><td class="text-right">{{ s.absent }}</td><td class="text-right">{{ s.missing }}</td><td class="text-right">{{ pct(s.percent) }}</td>
                        <td><button type="button" class="font-medium text-brand-700 hover:underline" @click="take(c.id, s.subject_id)">Attendance sheet</button></td></tr></tbody></table>
            </div>
        </div>
    </Shell>
</template>
