<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { router, useForm } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'

const props = defineProps({ years: Array, year: String, exam: Object, exams: Array, classes: Array, config: Object, types: Array, scales: Array, policy: Object })

const go = (params) => router.get(route('exam.create'), Object.fromEntries(Object.entries(params).filter(([, v]) => v)))
const tab = ref(props.config ? 'classes' : 'details')

// ---- details ------------------------------------------------------------
const blank = () => ({ academic_year: props.year, name: props.exam?.name ?? '', weight: props.exam?.weight ?? 0, sort_order: props.exam?.sort_order ?? props.exams.length + 1, is_final: props.exam?.is_final ?? false, is_class_test: props.exam?.is_class_test ?? false,
    instructions: props.exam?.instructions ?? '', shares: Object.fromEntries((props.exam?.shares ?? []).map((s) => [s.exam, s.percent])), starts_on: props.exam?.starts_on ?? '', ends_on: props.exam?.ends_on ?? '', class_ids: props.exam?.class_ids ? [...props.exam.class_ids] : [] })
const form = useForm(blank())
const saveDetails = () => {
    form.transform((d) => ({ ...d, starts_on: d.starts_on || null, ends_on: d.ends_on || null, shares: Object.entries(d.shares).filter(([, v]) => Number(v) > 0).map(([exam, percent]) => ({ exam: Number(exam), percent: Number(percent) })) }))
    props.exam ? form.put(route('exam.update', props.exam.id), { preserveScroll: true }) : form.post(route('exam.store'))
}
const all = computed({ get: () => form.class_ids.length === props.classes.length && props.classes.length > 0, set: (v) => { form.class_ids = v ? props.classes.map((c) => c.id) : [] } })

const otherExams = computed(() => props.exams.filter((e) => e.id !== props.exam?.id && !e.is_class_test))
const ownShare = computed(() => Math.round((100 - Object.values(form.shares).reduce((n, v) => n + (Number(v) || 0), 0)) * 100) / 100)

// ---- class configuration ---------------------------------------------------
const subjects = ref([])
const copyTo = ref([])
watch(() => props.config, (c) => { subjects.value = c ? c.subjects.map((s) => ({ ...s, date: s.date ?? '', starts_at: s.starts_at ?? '', ends_at: s.ends_at ?? '', parts: s.parts.map((p) => ({ ...p })) })) : []; copyTo.value = [] }, { immediate: true })
const activeTypes = computed(() => props.types.filter((x) => x.is_active))
// the parts switched on, and the one a row already has
const choices = (p) => props.types.filter((x) => x.is_active || x.id === p.component)
const addPart = (s) => { const free = activeTypes.value.find((x) => !s.parts.some((p) => p.component === x.id)); s.parts.push({ component: free?.id ?? 'new', name: '', full: 100, pass: 33 }) }
const total = (s) => (s.parts.length ? s.parts.reduce((n, p) => n + (Number(p.full) || 0), 0) : 100)
const others = computed(() => props.classes.filter((c) => props.exam?.class_ids.includes(c.id) && c.id !== props.config?.class_id))
const busy = ref(false)
const allExams = ref(true)
const saveConfig = () => router.put(route('exam.config', props.exam.id), {
    class_id: props.config.class_id, copy_to: copyTo.value, all_exams: !props.exam.is_class_test && allExams.value,
    subjects: subjects.value.map((s) => ({ id: s.id, date: s.date || null, starts_at: s.starts_at || null, ends_at: s.ends_at || null, parts: s.parts.map((p) => (p.component === 'new' ? { name: p.name, full: p.full, pass: p.pass } : p)) })),
}, { preserveScroll: true, preserveState: true, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false } })

// ---- rules, grading and mark parts -------------------------------------------
const rules = useForm({ ...props.policy, optional_threshold: Number(props.policy.optional_threshold), attendance_marks: Number(props.policy.attendance_marks), require_component_pass: !!props.policy.require_component_pass })
watch(() => props.policy, (p) => Object.assign(rules, { ...p, optional_threshold: Number(p.optional_threshold), attendance_marks: Number(p.attendance_marks), require_component_pass: !!p.require_component_pass }))
const scale = ref(null)
const editScale = (s) => { scale.value = s ? { id: s.id, name: s.name, rows: s.rows.map((r) => ({ ...r })) } : { id: null, name: '', rows: [{ min_percent: 80, grade: 'A+', grade_point: 5, is_fail: false }, { min_percent: 0, grade: 'F', grade_point: 0, is_fail: true }] } }
const keep = { preserveScroll: true, preserveState: true }
const saveScale = () => {
    const done = { ...keep, onSuccess: () => { scale.value = null } }
    scale.value.id ? router.put(route('exam.scales.update', scale.value.id), scale.value, done) : router.post(route('exam.scales.store'), scale.value, done)
}
const part = reactive({ name: '', code: '' })
const addType = () => router.post(route('exam.types.store'), { ...part, sort_order: props.types.length + 1, is_active: true }, { ...keep, onSuccess: () => { part.name = ''; part.code = '' } })
const toggleType = (x) => router.put(route('exam.types.update', x.id), { name: x.name, code: x.code, sort_order: x.sort_order, is_active: !x.is_active }, keep)
const removeType = (x) => router.delete(route('exam.types.destroy', x.id), keep)
</script>

<template>
    <Shell :title="exam ? `Configure: ${exam.name}` : 'Create Exam'" subtitle="The exam, its classes, dates, marks and result rules.">
        <template #actions>
            <label><span class="field-label">Academic year</span><select class="field !w-auto" :value="year" @change="go({ year: $event.target.value })"><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select></label>
            <label><span class="field-label">Exam</span><select class="field !w-auto" :value="exam?.id ?? ''" @change="go($event.target.value ? { exam: $event.target.value } : { year })"><option value="">+ New exam</option><option v-for="e in exams" :key="e.id" :value="e.id">{{ e.name }}</option></select></label>
        </template>

        <nav class="mb-4 flex gap-1 overflow-x-auto rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900" role="tablist">
            <button v-for="x in [['details', '1. Exam and classes'], ['classes', '2. Dates and marks'], ['rules', '3. Result rules']]" :key="x[0]" type="button" role="tab" :aria-selected="tab === x[0]" class="shrink-0 rounded-md px-3 py-2 text-sm font-semibold"
                    :class="tab === x[0] ? 'bg-brand-700 text-white' : 'hover:bg-slate-100 dark:hover:bg-slate-800'" @click="tab = x[0]">{{ x[1] }}</button>
        </nav>

        <form v-show="tab === 'details'" class="space-y-4" @submit.prevent="saveDetails">
            <div class="grid gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-3 dark:border-slate-800 dark:bg-slate-900">
                <label class="sm:col-span-2"><span class="field-label">Exam name</span><input v-model="form.name" class="field" maxlength="100" required placeholder="Half Yearly Examination"></label>
                <label><span class="field-label">Order in lists</span><input v-model="form.sort_order" type="number" min="0" class="field"></label>
                <label><span class="field-label">Starts</span><input v-model="form.starts_on" type="date" class="field"></label>
                <label><span class="field-label">Ends</span><input v-model="form.ends_on" type="date" class="field" :min="form.starts_on"></label>
                <label class="flex items-center gap-2 text-sm sm:col-span-3"><input v-model="form.is_final" type="checkbox" :disabled="form.is_class_test"> This is the final exam (promotion uses its result)</label>
                <label class="flex items-center gap-2 text-sm sm:col-span-3"><input v-model="form.is_class_test" type="checkbox" @change="form.is_class_test && (form.is_final = false)"> This is a class test (shown in Student Performance, never added to an exam result)</label>
                <label class="sm:col-span-3"><span class="field-label">Instructions printed on admit cards</span><textarea v-model="form.instructions" rows="3" maxlength="1000" class="field" /></label>
                <p class="text-xs text-slate-500 sm:col-span-3">The exam dates also appear in the Academic Calendar.</p>
            </div>
            <fieldset v-if="otherExams.length && !form.is_class_test" class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <legend class="px-1 text-sm font-semibold">Add marks of other exams to this result</legend>
                <p class="mb-3 text-sm text-slate-500 dark:text-slate-400">Give the percentage each exam adds, subject by subject; grade and position follow the combined marks. Leave all empty for a result of this exam alone.</p>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <label v-for="e in otherExams" :key="e.id"><span class="field-label">{{ e.name }} (%)</span><input v-model="form.shares[e.id]" type="number" min="0" max="99" step="0.01" class="field" placeholder="0"></label>
                </div>
                <p class="mt-3 text-sm font-semibold" :class="ownShare <= 0 ? 'text-red-700 dark:text-red-400' : 'text-brand-700 dark:text-brand-300'">This exam counts {{ ownShare }}%</p>
            </fieldset>
            <fieldset class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <legend class="px-1 text-sm font-semibold">Classes that sit this exam ({{ form.class_ids.length }})</legend>
                <label class="mb-2 flex items-center gap-2 text-sm font-medium"><input v-model="all" type="checkbox"> All classes of {{ year }}</label>
                <div class="grid max-h-64 grid-cols-2 gap-1 overflow-y-auto sm:grid-cols-3 lg:grid-cols-4"><label v-for="c in classes" :key="c.id" class="flex items-center gap-2 text-sm"><input v-model="form.class_ids" type="checkbox" :value="c.id">{{ c.label }}</label></div>
                <p v-if="!classes.length" class="text-sm text-slate-500">No active class in this year.</p>
            </fieldset>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-700">{{ e }}</p>
            <button type="submit" class="btn btn-primary" :disabled="form.processing">{{ exam ? 'Save exam' : 'Create exam' }}</button>
        </form>

        <section v-show="tab === 'classes'">
            <p v-if="!exam" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">Create the exam first.</p>
            <template v-else>
                <label class="mb-3 block max-w-sm"><span class="field-label">Class</span><select class="field" :value="config?.class_id ?? ''" @change="go({ exam: exam.id, class: $event.target.value })"><option value="">Choose a class</option><option v-for="c in classes.filter((x) => exam.class_ids.includes(x.id))" :key="c.id" :value="c.id">{{ c.label }}</option></select></label>
                <template v-if="config">
                    <p class="mb-2 text-xs text-slate-500">A subject with no mark part is marked out of 100 with pass mark 33. For CQ, MCQ and other parts, press “Add part” and give each its full and pass marks. Pass marks 0 means that part has no pass condition.</p>
                    <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                        <table class="data-table min-w-[860px]">
                            <thead><tr><th>Subject</th><th>Exam date</th><th>Starts</th><th>Ends</th><th>Mark parts (full / pass)</th><th class="text-right">Total</th></tr></thead>
                            <tbody>
                                <tr v-for="s in subjects" :key="s.id" class="align-top">
                                    <td class="font-medium">{{ s.name }}<span v-if="s.optional" class="badge ml-1 bg-slate-100 text-slate-700">optional</span></td>
                                    <td><input v-model="s.date" type="date" class="field !w-36" :aria-label="`${s.name} date`"></td>
                                    <td><input v-model="s.starts_at" type="time" class="field !w-36" :aria-label="`${s.name} starts`"></td>
                                    <td><input v-model="s.ends_at" type="time" class="field !w-36" :aria-label="`${s.name} ends`"></td>
                                    <td>
                                        <div v-for="(p, i) in s.parts" :key="i" class="mb-1 flex items-center gap-1">
                                            <select v-model="p.component" class="field !h-8 !w-28 text-xs" aria-label="Mark part"><option v-for="x in choices(p)" :key="x.id" :value="x.id">{{ x.name }}</option><option value="new">+ Write your own…</option></select>
                                            <input v-if="p.component === 'new'" v-model="p.name" class="field !h-8 !w-32 text-xs" maxlength="60" placeholder="Part name" aria-label="New part name">
                                            <input v-model="p.full" type="number" min="1" max="1000" class="field !h-8 !w-20 text-xs" aria-label="Full marks" title="Full marks">
                                            <input v-model="p.pass" type="number" min="0" :max="p.full" class="field !h-8 !w-20 text-xs" aria-label="Pass marks" title="Pass marks (0 = no condition)">
                                            <button type="button" class="px-1 text-red-700" aria-label="Remove part" @click="s.parts.splice(i, 1)">×</button>
                                        </div>
                                        <button type="button" class="text-xs font-medium text-brand-700 hover:underline" @click="addPart(s)">+ Add part</button>
                                    </td>
                                    <td class="text-right tabular-nums">{{ total(s) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <details v-if="others.length" class="mt-3 rounded-lg border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900">
                        <summary class="cursor-pointer font-medium">Also apply to other classes ({{ copyTo.length }})</summary>
                        <p class="my-1 text-xs text-slate-500">Dates and mark parts are copied for the subjects each class also has.</p>
                        <div class="grid grid-cols-2 gap-1 sm:grid-cols-4"><label v-for="c in others" :key="c.id" class="flex items-center gap-2"><input v-model="copyTo" type="checkbox" :value="c.id">{{ c.label }}</label></div>
                    </details>
                    <label v-if="!exam.is_class_test" class="mt-3 flex items-start gap-2 text-sm"><input v-model="allExams" type="checkbox" class="mt-0.5"> <span>Use these full and pass marks in <b>every exam of {{ year }}</b> (half yearly, final …). Class tests are not touched; dates stay with this exam.</span></label>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <button type="button" class="btn btn-primary" :disabled="busy" @click="saveConfig">Save dates and marks</button>
                        <a :href="route('exam.routine.print', { exam: exam.id, classes: [config.class_id, ...copyTo] })" target="_blank" rel="noopener" class="btn" title="Opens the saved routine as a page you can print or save as PDF">
                            View / Print routine PDF{{ copyTo.length ? ` (${copyTo.length + 1} classes)` : '' }}
                        </a>
                        <a :href="route('exam.routine', { exam: exam.id, classes: [config.class_id] })" class="text-sm font-medium text-blue-700 hover:underline dark:text-blue-400">Open in Exam Routine</a>
                    </div>
                </template>
            </template>
        </section>

        <section v-show="tab === 'rules'" class="grid gap-4 lg:grid-cols-2">
            <form class="space-y-3 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900" @submit.prevent="rules.put(route('exam.policy'), { preserveScroll: true, preserveState: true })">
                <h2 class="font-semibold">Result rules of {{ year }}</h2>
                <label class="block"><span class="field-label">Grading scale</span><select v-model="rules.grading_scale_id" class="field"><option v-for="s in scales" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
                <label class="flex items-center gap-2 text-sm"><input v-model="rules.require_component_pass" type="checkbox"> Every mark part must be passed</label>
                <label class="block"><span class="field-label">Optional (4th) subject</span><select v-model="rules.optional_rule" class="field"><option value="above_threshold">Add only the points above the threshold</option><option value="none">Count like any other subject</option></select></label>
                <label class="block"><span class="field-label">Optional subject threshold (grade point)</span><input v-model="rules.optional_threshold" type="number" min="0" max="5" step="0.01" class="field"></label>
                <label class="block"><span class="field-label">Marks for attendance (0 = none)</span><input v-model="rules.attendance_marks" type="number" min="0" max="100" step="0.5" class="field"></label>
                <button type="submit" class="btn btn-primary" :disabled="rules.processing">Save rules</button>
            </form>
            <div class="space-y-4">
                <div class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
                    <div class="mb-2 flex items-center justify-between"><h2 class="font-semibold">Grading scales</h2><button type="button" class="btn !h-8" @click="editScale(null)">+ New</button></div>
                    <ul><li v-for="s in scales" :key="s.id" class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 py-1.5 dark:border-slate-800"><span>{{ s.name }} <span v-if="s.is_default" class="badge bg-brand-100 text-brand-900">default</span></span>
                        <span class="flex gap-3"><button type="button" class="text-brand-700 hover:underline" @click="editScale(s)">Edit</button><button v-if="!s.is_default" type="button" class="text-brand-700 hover:underline" @click="router.post(route('exam.scales.default', s.id), {}, keep)">Make default</button><button v-if="!s.is_default" type="button" class="text-red-700 hover:underline" @click="router.delete(route('exam.scales.destroy', s.id), keep)">Delete</button></span></li></ul>
                    <form v-if="scale" class="mt-3 border-t pt-3" @submit.prevent="saveScale">
                        <input v-model="scale.name" class="field mb-2" placeholder="Scale name" required maxlength="100" aria-label="Scale name">
                        <div class="mb-1 grid grid-cols-[1fr_1fr_1fr_auto_auto] gap-1 text-xs text-slate-500"><span>From %</span><span>Grade</span><span>Point</span><span>Fail</span><span></span></div>
                        <div v-for="(r, i) in scale.rows" :key="i" class="mb-1 grid grid-cols-[1fr_1fr_1fr_auto_auto] items-center gap-1"><input v-model="r.min_percent" type="number" min="0" max="100" step="0.01" class="field !h-8"><input v-model="r.grade" class="field !h-8" maxlength="10"><input v-model="r.grade_point" type="number" min="0" max="5" step="0.01" class="field !h-8"><input v-model="r.is_fail" type="checkbox" aria-label="Fail grade"><button type="button" class="px-1 text-red-700" @click="scale.rows.splice(i, 1)">×</button></div>
                        <div class="mt-2 flex gap-2"><button type="button" class="btn !h-8" @click="scale.rows.push({ min_percent: 0, grade: '', grade_point: 0, is_fail: false })">+ Row</button><button type="submit" class="btn btn-primary !h-8">Save scale</button><button type="button" class="btn !h-8" @click="scale = null">Cancel</button></div>
                    </form>
                </div>
                <div class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="mb-2 font-semibold">Mark parts</h2>
                    <ul><li v-for="x in types" :key="x.id" class="flex justify-between border-t border-slate-100 py-1.5 dark:border-slate-800"><span :class="!x.is_active && 'text-slate-400 line-through'">{{ x.name }} ({{ x.code }})</span><span class="flex gap-3"><button type="button" class="text-brand-700 hover:underline" @click="toggleType(x)">{{ x.is_active ? 'Switch off' : 'Switch on' }}</button><button type="button" class="text-red-700 hover:underline" @click="removeType(x)">Delete</button></span></li></ul>
                    <form class="mt-2 flex gap-2" @submit.prevent="addType"><input v-model="part.name" class="field" placeholder="Name" required maxlength="60" aria-label="Part name"><input v-model="part.code" class="field !w-24" placeholder="Code" maxlength="20" aria-label="Part code"><button type="submit" class="btn">Add</button></form>
                </div>
            </div>
        </section>
    </Shell>
</template>
