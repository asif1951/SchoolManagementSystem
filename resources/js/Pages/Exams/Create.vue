<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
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

// ---- class configuration: only marks (dates and times are set in Exam Routine) -----------------------
// one column for each mark part; an empty "full" means the subject has no such part
const subjects = ref([])
const extra = ref([])          // parts typed by name, not saved yet
const copyTo = ref([])
const columns = computed(() => {
    const used = new Set((props.config?.subjects ?? []).flatMap((s) => s.parts.map((p) => p.component)))
    return [...props.types.filter((x) => x.is_active || used.has(x.id)).map((x) => ({ key: String(x.id), id: x.id, name: x.name })), ...extra.value.map((name) => ({ key: `new:${name}`, name }))]
})
const cell = (marks, key) => (marks[key] ??= { full: '', pass: '' })
watch(() => props.config, (c) => {
    extra.value = []
    copyTo.value = []
    subjects.value = c ? c.subjects.map((s) => ({ id: s.id, name: s.name, optional: s.optional, marks: Object.fromEntries(s.parts.map((p) => [String(p.component), { full: p.full, pass: p.pass }])) })) : []
}, { immediate: true })
watch([columns, subjects], () => { for (const c of columns.value) subjects.value.forEach((s) => cell(s.marks, c.key)) }, { immediate: true })

const newPart = ref('')
const addColumn = () => {
    const name = newPart.value.trim().replace(/\s+/g, ' ')
    if (!name) return
    const same = columns.value.some((c) => c.name.toLowerCase() === name.toLowerCase())
    if (!same) extra.value.push(name)
    newPart.value = ''
}
// the "All subjects" line shows what every subject has in common, and writing in it writes to every subject
const values = (key, field) => subjects.value.map((s) => String(s.marks[key]?.[field] ?? ''))
const common = (key, field) => { const v = values(key, field); return v.every((x) => x === v[0]) ? v[0] ?? '' : '' }
const differs = (key, field) => new Set(values(key, field)).size > 1
const setAll = (key, field, value) => subjects.value.forEach((s) => { cell(s.marks, key)[field] = value === '' ? '' : Number(value) })
const has = (m) => Number(m?.full) > 0
const total = (s) => columns.value.reduce((n, c) => n + (has(s.marks[c.key]) ? Number(s.marks[c.key].full) : 0), 0)
const parts = (s) => columns.value.filter((c) => has(s.marks[c.key])).map((c) => ({ ...(c.id ? { component: c.id } : { name: c.name }), full: Number(s.marks[c.key].full), pass: Number(s.marks[c.key].pass) || 0 }))

const others = computed(() => props.classes.filter((c) => props.exam?.class_ids.includes(c.id) && c.id !== props.config?.class_id))
const busy = ref(false)
const allExams = ref(true)
const saveConfig = () => router.put(route('exam.config', props.exam.id), {
    class_id: props.config.class_id, copy_to: copyTo.value, all_exams: !props.exam.is_class_test && allExams.value,
    subjects: subjects.value.map((s) => ({ id: s.id, parts: parts(s) })),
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
            <button v-for="x in [['details', '1. Exam and classes'], ['classes', '2. Full and pass marks'], ['rules', '3. Result rules']]" :key="x[0]" type="button" role="tab" :aria-selected="tab === x[0]" class="shrink-0 rounded-md px-3 py-2 text-sm font-semibold"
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
                    <p class="mb-3 text-sm text-slate-600 dark:text-slate-400">Write the full and pass marks of each part. Leave a part empty if the subject does not have it. A subject left wholly empty is marked out of 100 with pass mark 33; pass mark 0 means no pass condition. Exam dates are set in <Link :href="route('exam.routine', { exam: exam.id, classes: [config.class_id] })" class="font-medium text-brand-700 hover:underline dark:text-brand-300">Exam Routine</Link>.</p>
                    <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                        <table class="data-table">
                            <thead>
                                <tr><th>Subject</th><th v-for="c in columns" :key="c.key" class="!text-center">{{ c.name }}<span class="mt-1 flex justify-center gap-1 text-[10px] font-medium normal-case text-slate-400"><span class="w-16">Full</span><span class="w-16">Pass</span></span></th><th class="!text-right">Total</th></tr>
                            </thead>
                            <tbody>
                                <tr class="bg-brand-50 dark:bg-slate-800">
                                    <td><b class="text-slate-900 dark:text-white">All subjects</b><span class="block text-xs text-slate-500 dark:text-slate-400">Writes in every subject</span></td>
                                    <td v-for="c in columns" :key="c.key">
                                        <div class="flex justify-center gap-1">
                                            <input v-for="field in ['full', 'pass']" :key="field" :value="common(c.key, field)" :placeholder="differs(c.key, field) ? 'mixed' : ''" type="number" :min="field === 'full' ? 1 : 0" max="1000" class="field !h-9 !w-16 !px-2 text-center font-semibold" :aria-label="`Every subject, ${c.name} ${field} marks`" @change="setAll(c.key, field, $event.target.value)">
                                        </div>
                                    </td>
                                    <td />
                                </tr>
                                <tr v-for="s in subjects" :key="s.id">
                                    <td class="font-medium">{{ s.name }}<span v-if="s.optional" class="badge ml-1 bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">optional</span></td>
                                    <td v-for="c in columns" :key="c.key">
                                        <div v-if="s.marks[c.key]" class="flex justify-center gap-1">
                                            <input v-model="s.marks[c.key].full" type="number" min="1" max="1000" class="field !h-9 !w-16 !px-2 text-center" :aria-label="`${s.name} ${c.name} full marks`">
                                            <input v-model="s.marks[c.key].pass" type="number" min="0" :max="s.marks[c.key].full" class="field !h-9 !w-16 !px-2 text-center disabled:cursor-not-allowed disabled:opacity-40" :disabled="!has(s.marks[c.key])" :aria-label="`${s.name} ${c.name} pass marks`">
                                        </div>
                                    </td>
                                    <td class="text-right font-semibold tabular-nums">{{ total(s) || 100 }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <form class="mt-2 flex max-w-sm gap-2" @submit.prevent="addColumn"><input v-model="newPart" class="field !h-9" maxlength="60" placeholder="Another part, e.g. Assignment" aria-label="Another mark part"><button type="submit" class="btn !h-9 shrink-0">+ Add column</button></form>
                    <details v-if="others.length" class="mt-3 rounded-lg border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900">
                        <summary class="cursor-pointer font-medium">Also give these marks to other classes ({{ copyTo.length }})</summary>
                        <p class="my-1 text-xs text-slate-500">Copied for the subjects each class also has.</p>
                        <div class="grid grid-cols-2 gap-1 sm:grid-cols-4"><label v-for="c in others" :key="c.id" class="flex items-center gap-2"><input v-model="copyTo" type="checkbox" :value="c.id">{{ c.label }}</label></div>
                    </details>
                    <label v-if="!exam.is_class_test" class="mt-3 flex items-start gap-2 text-sm"><input v-model="allExams" type="checkbox" class="mt-0.5"> <span>Use these full and pass marks in <b>every exam of {{ year }}</b> (half yearly, final …). Class tests are not touched.</span></label>
                    <div class="mt-3"><button type="button" class="btn btn-primary" :disabled="busy" @click="saveConfig">{{ busy ? 'Saving…' : 'Save marks' }}</button></div>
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
