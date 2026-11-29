<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { computed, ref } from 'vue'

const props = defineProps({ years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number, types: Object })
const type = ref('summary')
const needsClass = computed(() => props.types[type.value][1])
const url = computed(() => {
    const base = { exam: props.examId, ...(props.classId ? { class: props.classId } : {}) }
    if (type.value === 'tabulation') return route('exam.print.tabulation', base)
    if (type.value === 'marksheets') return route('exam.print.marksheets', base)
    return route('exam.print.report', { ...base, type: type.value })
})
</script>

<template>
    <Shell title="Report Generation" subtitle="Printable reports. Save as PDF from the print window." route="exam.results.reports" v-bind="{ years, year, exams, examId, classes, classId }" class-optional>
        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4" role="radiogroup" aria-label="Report">
            <button v-for="(x, k) in types" :key="k" type="button" role="radio" :aria-checked="type === k" class="rounded-lg border-2 bg-white p-4 text-left dark:bg-slate-900" :class="type === k ? 'border-brand-700' : 'border-slate-200 hover:border-brand-400 dark:border-slate-800'" @click="type = k">
                <b class="block text-sm">{{ x[0] }}</b><span class="text-xs text-slate-500">{{ x[1] ? 'One class' : 'One class or all' }}</span>
            </button>
        </div>
        <div class="mt-4">
            <p v-if="needsClass && !classId" class="text-sm text-orange-700">Choose a class above for this report.</p>
            <a v-else class="btn btn-primary" target="_blank" rel="noopener" :href="url">⎙ Generate {{ types[type][0].toLowerCase() }}</a>
        </div>
    </Shell>
</template>
