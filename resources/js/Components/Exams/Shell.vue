<script setup>
/** The frame of every exam screen: heading, the year → exam → class choice, messages. */
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { onBeforeUnmount, ref, watch } from 'vue'

const props = defineProps({
    title: { type: String, required: true }, subtitle: { type: String, default: '' },
    // the picker: given route name shows it
    route: { type: String, default: '' }, years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number,
    needClass: Boolean, hideClass: Boolean, classOptional: Boolean,
})
const go = (params) => router.get(window.route(props.route), Object.fromEntries(Object.entries(params).filter(([, v]) => v)), { preserveScroll: true })
const page = usePage()
const toast = ref(null)
let timer = null
const notify = (text, type = 'success') => { toast.value = { text, type }; clearTimeout(timer); timer = setTimeout(() => { toast.value = null }, type === 'error' ? 12000 : 4000) }
watch(() => page.props.flash, (f) => { if (f?.error) notify(f.error, 'error'); else if (f?.success) notify(f.success) }, { immediate: true, deep: true })
const off = router.on('error', (e) => notify(Object.values(e.detail.errors)[0], 'error'))
onBeforeUnmount(() => { off(); clearTimeout(timer) })
defineExpose({ notify })
</script>

<template>
    <Head :title="title" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="mx-auto max-w-7xl px-3 py-4 sm:px-6 lg:py-6">
                <header class="mb-4 flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 pb-3 dark:border-slate-800">
                    <div class="min-w-0">
                        <h1 class="text-xl font-semibold text-slate-900 dark:text-white">{{ title }}</h1>
                        <p v-if="subtitle" class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ subtitle }}</p>
                    </div>
                    <div class="flex flex-wrap items-end gap-2"><slot name="actions" /></div>
                </header>
                <section v-if="route" class="mb-4 grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-white p-3 sm:grid-cols-2 lg:grid-cols-4 dark:border-slate-800 dark:bg-slate-900">
                    <label><span class="field-label">Academic year</span><select class="field" :value="year" @change="go({ year: $event.target.value })"><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select></label>
                    <label><span class="field-label">Exam</span><select class="field" :value="examId ?? ''" @change="go({ exam: $event.target.value, class: classId && classes.some((c) => c.id === classId) ? classId : null })"><option v-if="!exams.length" value="">No exam in this year</option><option v-for="e in exams" :key="e.id" :value="e.id">{{ e.name }}</option></select></label>
                    <label v-if="!hideClass"><span class="field-label">Class{{ classOptional ? ' (optional)' : '' }}</span><select class="field" :value="classId ?? ''" :disabled="!examId" @change="go({ exam: examId, class: $event.target.value })"><option value="">{{ classOptional ? 'All classes' : 'Choose a class' }}</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option></select></label>
                    <slot name="picker" />
                </section>
                <p v-if="route && !exams.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No exam yet. Create one under Exam Setup → Create Exam and Config.</p>
                <p v-else-if="route && needClass && !classId" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">{{ classes.length ? 'Choose a class to continue.' : 'No class of this exam is available to you.' }}</p>
                <slot v-else />
            </div>
        </div>
        <div v-if="toast" class="fixed left-3 right-3 top-20 z-[70] flex items-start gap-3 rounded-md border border-l-4 border-slate-200 bg-white px-4 py-3 text-sm text-slate-800 shadow-lg sm:left-auto sm:max-w-md dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
             :class="toast.type === 'error' ? 'border-l-red-600' : 'border-l-green-600'" :role="toast.type === 'error' ? 'alert' : 'status'">
            <span class="min-w-0 flex-1">{{ toast.text }}</span>
            <button type="button" class="text-slate-400 hover:text-slate-700" aria-label="Close" @click="toast = null">×</button>
        </div>
    </AuthenticatedLayout>
</template>
