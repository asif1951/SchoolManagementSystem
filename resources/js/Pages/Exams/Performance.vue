<script setup>
import Pager from '@/Components/Pager.vue'
import Shell from '@/Components/Exams/Shell.vue'
import { router } from '@inertiajs/vue3'
import { reactive, ref, watch } from 'vue'

const props = defineProps({ years: Array, year: String, classes: Array, classId: Number, available: Array, filters: Object, students: Object })

const f = reactive({ search: props.filters.search, from: props.filters.from, to: props.filters.to, exams: [...props.filters.exams] })
watch(() => props.filters, (v) => Object.assign(f, { from: v.from, to: v.to, exams: [...v.exams] }))
const open = ref(null)

// only what differs from the default goes in the address
const query = () => ({ year: props.year, class: props.classId, from: f.from, to: f.to, ...(f.exams.length ? { exams: f.exams } : {}), ...(f.search.trim() ? { search: f.search.trim() } : {}) })
const load = (params) => router.get(route('exam.results.performance'), params, { preserveState: true, preserveScroll: true, replace: true })
const apply = () => load(query())
let timer
const type = () => { clearTimeout(timer); timer = setTimeout(apply, 300) }

const print = (extra = {}) => route('exam.print.performance', { year: props.year, class: props.classId, from: f.from, to: f.to, ...(f.exams.length ? { exams: f.exams } : {}), ...extra })
const test = (s, id) => s.tests.find((t) => t.id === id)
const shown = () => (props.filters.exams.length ? props.available.filter((e) => props.filters.exams.includes(e.id)) : props.available)
const tone = (p) => (p === null || p === undefined ? '' : p < 60 ? 'text-red-600 dark:text-red-400' : p < 80 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400')
</script>

<template>
    <Shell title="Student Performance" subtitle="Attendance and class test results, printed for one student or a whole class.">
        <template v-if="classId" #actions>
            <a class="btn btn-primary" target="_blank" rel="noopener" :href="print()">⎙ Print whole class</a>
            <a class="btn" target="_blank" rel="noopener" :href="print({ mode: 'list' })">⎙ Print class list</a>
        </template>

        <section class="mb-4 grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-white p-3 sm:grid-cols-2 lg:grid-cols-5 dark:border-slate-800 dark:bg-slate-900">
            <label><span class="field-label">Academic year</span><select class="field" :value="year" @change="load({ year: $event.target.value })"><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select></label>
            <label><span class="field-label">Class</span><select class="field" :value="classId ?? ''" @change="load({ year, class: $event.target.value })"><option value="">Choose a class</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option></select></label>
            <label><span class="field-label">Attendance from</span><input v-model="f.from" type="date" class="field" :disabled="!classId" @change="apply"></label>
            <label><span class="field-label">Attendance to</span><input v-model="f.to" type="date" class="field" :disabled="!classId" @change="apply"></label>
            <label><span class="field-label">Student</span><input v-model="f.search" type="search" class="field" maxlength="60" placeholder="Name, ID or roll" :disabled="!classId" @input="type"></label>
            <fieldset v-if="available.length" class="sm:col-span-2 lg:col-span-5">
                <legend class="field-label">Tests to include (tick none for all)</legend>
                <label v-for="e in available" :key="e.id" class="mr-4 inline-flex items-center gap-1.5 text-sm"><input v-model="f.exams" type="checkbox" :value="e.id" @change="apply"> {{ e.name }}</label>
            </fieldset>
        </section>

        <p v-if="!classId" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500 dark:border-slate-700">Choose a class to see its students.</p>
        <template v-else>
            <p v-if="!available.length" class="mb-3 text-sm text-orange-700 dark:text-orange-400">No test marks for this class yet. Make the class test under Create Exam and Config, then enter the marks under Mark Entry.</p>
            <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <table class="data-table min-w-[720px]">
                    <thead><tr><th>Roll</th><th>Name</th><th class="num">Class days</th><th class="num">Present</th><th class="num">Attendance</th><th v-for="e in shown()" :key="e.id" class="num">{{ e.name }}</th><th class="num">Overall</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        <template v-for="s in students.data" :key="s.id">
                            <tr>
                                <td>{{ s.roll || '—' }}</td>
                                <td><b>{{ s.name }}</b><span class="block text-xs text-slate-500">{{ s.uid }}</span></td>
                                <td class="num">{{ s.attendance?.days ?? '—' }}</td>
                                <td class="num">{{ s.attendance?.present ?? '—' }}</td>
                                <td class="num font-semibold" :class="tone(s.attendance?.percent)">{{ s.attendance?.percent != null ? s.attendance.percent + '%' : '—' }}</td>
                                <td v-for="e in shown()" :key="e.id" class="num whitespace-nowrap">{{ test(s, e.id) ? `${test(s, e.id).total}/${test(s, e.id).full}` : '—' }}</td>
                                <td class="num font-semibold">{{ s.percent != null ? s.percent + '%' : '—' }}</td>
                                <td class="whitespace-nowrap text-right">
                                    <button type="button" class="mr-3 font-medium text-brand-700 hover:underline dark:text-brand-300" :aria-expanded="open === s.id" @click="open = open === s.id ? null : s.id">{{ open === s.id ? 'Hide' : 'View' }}</button>
                                    <a class="font-medium text-brand-700 hover:underline dark:text-brand-300" target="_blank" rel="noopener" :href="print({ student: s.id })">⎙ Print</a>
                                </td>
                            </tr>
                            <tr v-if="open === s.id">
                                <td :colspan="7 + shown().length">
                                    <p class="mb-3 text-sm">
                                        <template v-if="s.attendance">Attendance: {{ s.attendance.present }} of {{ s.attendance.days }} days · absent {{ s.attendance.absent }} · late {{ s.attendance.late }} · leave {{ s.attendance.leave }}</template>
                                        <template v-else>No attendance has been taken in this period.</template>
                                    </p>
                                    <div class="grid gap-3 lg:grid-cols-2">
                                        <div v-for="t in s.tests" :key="t.id" class="rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-800">
                                            <p class="mb-1 font-semibold">{{ t.name }} · {{ t.total }}/{{ t.full }} ({{ t.percent }}%)</p>
                                            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                                                <li v-for="c in t.subjects" :key="c.name" class="flex justify-between gap-3 py-1" :class="c.fail && 'text-red-600 dark:text-red-400'">
                                                    <span>{{ c.name }}</span><span class="tabular-nums">{{ c.absent ? 'Absent' : c.mark ?? '—' }} / {{ c.full }} · {{ c.grade ?? '—' }}</span>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </template>
                        <tr v-if="!students.data.length"><td :colspan="7 + shown().length" class="text-center text-slate-500">{{ filters.search ? 'No student matches.' : 'This class has no active student.' }}</td></tr>
                    </tbody>
                </table>
            </div>
            <Pager :page="students" />
        </template>
    </Shell>
</template>
