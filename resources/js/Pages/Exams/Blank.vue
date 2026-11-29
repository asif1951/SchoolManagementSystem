<script setup>
import Shell from '@/Components/Exams/Shell.vue'

defineProps({ years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number, subjects: Array })
</script>

<template>
    <Shell title="Mark Entry Blank Sheet" subtitle="Printed sheets to fill by hand, with the mark parts of each subject." route="exam.marks.blank" v-bind="{ years, year, exams, examId, classes, classId }" need-class>
        <template #actions><a v-if="subjects.length" class="btn btn-primary" target="_blank" rel="noopener" :href="route('exam.print.blank', { exam: examId, class: classId })">⎙ Print all subjects</a></template>
        <p v-if="!subjects.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No subject of this class is available to you.</p>
        <div v-else class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table"><thead><tr><th>Subject</th><th>Mark parts</th><th class="text-right">Students</th><th></th></tr></thead>
                <tbody><tr v-for="s in subjects" :key="s.id"><td class="font-medium">{{ s.name }}</td><td>{{ s.parts.join(', ') }}</td><td class="text-right">{{ s.students }}</td><td><a class="font-medium text-brand-700 hover:underline" target="_blank" rel="noopener" :href="route('exam.print.blank', { exam: examId, class: classId, subject: s.id })">Print</a></td></tr></tbody></table>
        </div>
    </Shell>
</template>
