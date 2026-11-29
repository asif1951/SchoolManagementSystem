<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { computed, ref } from 'vue'

const props = defineProps({ years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number })
const content = ref('result')
const url = (format) => route('exam.results.file', { exam: props.examId, ...(props.classId ? { class: props.classId } : {}), content: content.value, format })
const name = computed(() => props.classes.find((c) => c.id === props.classId)?.label ?? 'all your classes')
</script>

<template>
    <Shell title="Export Result" subtitle="Results as Excel or CSV files." route="exam.results.export" v-bind="{ years, year, exams, examId, classes, classId }" class-optional>
        <div class="max-w-xl space-y-3 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <label class="flex items-start gap-2"><input v-model="content" type="radio" value="result"><span><b>Result summary</b><br>One row per student: total, GPA, grade, result and position.</span></label>
            <label class="flex items-start gap-2"><input v-model="content" type="radio" value="subjects"><span><b>Subject marks</b><br>One row per student and subject.</span></label>
            <p>Includes: <b>{{ name }}</b></p>
            <div class="flex gap-2"><a v-if="classes.length" class="btn btn-primary" :href="url('xlsx')">⇩ Excel</a><a v-if="classes.length" class="btn" :href="url('csv')">⇩ CSV</a></div>
        </div>
    </Shell>
</template>
