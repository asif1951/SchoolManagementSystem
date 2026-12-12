<script setup>
/**
 * Exam Routine: the date and time of every paper of an exam, all classes together or one class.
 * Filtering and paging are done by the server; adding, changing and deleting show a message in the corner.
 */
import Shell from '@/Components/Exams/Shell.vue'
import Pager from '@/Components/Routine/Pager.vue'
import { CalendarDaysIcon, PrinterIcon, PlusIcon } from '@heroicons/vue/24/outline'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'

const props = defineProps({
    years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number,
    selected: { type: Array, default: () => [] },
    view: { type: String, default: 'class' },
    sheets: { type: Object, default: null },
    order: { type: Array, default: () => [] },
    school: { type: Object, default: null },
    scheduled: { type: Object, default: () => ({}) },
    rows: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    stats: { type: Object, default: null },
    subjects: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})

// ---- filters (the server filters) -------------------------------------------------------------------------------
const f = reactive({ ...props.filters })
const load = () => {
    const query = Object.fromEntries(Object.entries({ year: props.year, exam: props.examId, view: props.view, classes: picked.value.length ? picked.value : null, ...f }).filter(([, v]) => v !== '' && v != null))
    router.get(route('exam.routine'), query, { preserveState: true, preserveScroll: true, replace: true })
}
let timer = null
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(load, 350) })
onBeforeUnmount(() => clearTimeout(timer))

// ---- classes: tick one, some or all (none ticked = all classes) --------------------------------------------------
const picked = ref([...props.selected])
watch(() => props.selected, (v) => { picked.value = [...v] })
// ticking only changes the choice on screen; the list is loaded once, when "Show routine" is pressed
const allTicked = computed(() => props.classes.length > 0 && picked.value.length === props.classes.length)
const toggleClass = (id) => { picked.value = picked.value.includes(id) ? picked.value.filter((x) => x !== id) : [...picked.value, id] }
const tickAll = () => { picked.value = allTicked.value ? [] : props.classes.map((c) => c.id) }
const changed = computed(() => [...picked.value].sort().join() !== [...props.selected].sort().join())
const countLabel = computed(() => (!picked.value.length || allTicked.value ? 'All classes' : `${picked.value.length} of ${props.classes.length} selected`))
const printUrl = computed(() => route('exam.routine.print', { exam: props.examId, classes: picked.value.length && !allTicked.value ? picked.value : undefined }))

// ---- the two ways to look: class-wise sheets, or every paper in one list ---------------------------------------------
const setView = (v) => {
    const query = Object.fromEntries(Object.entries({ year: props.year, exam: props.examId, view: v, classes: picked.value.length ? picked.value : null, ...f }).filter(([, val]) => val !== '' && val != null))
    router.get(route('exam.routine'), query, { preserveScroll: true, replace: true })
}
const examName = computed(() => props.exams.find((e) => e.id === props.examId)?.name ?? '')
const goClass = (n) => {
    const query = Object.fromEntries(Object.entries({ year: props.year, exam: props.examId, view: 'class', classes: picked.value.length ? picked.value : null, ...f, cpage: Number(n) > 1 ? n : null }).filter(([, v]) => v !== '' && v != null))
    router.get(route('exam.routine'), query, { preserveScroll: true, preserveState: true, replace: true })
}
const createUrl = (classId) => route('exam.routine.create', { exam: props.examId, class: classId ?? (picked.value.length === 1 ? picked.value[0] : undefined) })
const printOne = (classId) => route('exam.routine.print', { exam: props.examId, classes: [classId] })
const clearing = ref(null)          // the class sheet whose whole routine is being deleted
const clearBusy = ref(false)
const clearClass = () => {
    clearBusy.value = true
    router.delete(route('exam.routine.class.destroy', clearing.value.class_id), {
        data: { exam_id: props.examId }, preserveScroll: true,
        onSuccess: () => { clearing.value = null },
        onFinish: () => { clearBusy.value = false },
    })
}

// ---- add a paper ------------------------------------------------------------------------------------------------
const adding = ref(false)
const add = useForm({ exam_id: props.examId, class_id: props.classId ?? '', subject_id: '', date: '', starts_at: '', ends_at: '' })
const addSubjects = computed(() => (props.subjects?.[add.class_id] ?? []).map((s) => ({ ...s, existing: props.scheduled?.[add.class_id]?.[s.id] ?? null })))
// a subject that already has a date is changed, not created a second time
const existing = computed(() => addSubjects.value.find((s) => s.id === add.subject_id)?.existing ?? null)
watch(() => add.class_id, () => { add.subject_id = '' })
watch(() => add.subject_id, () => {
    const e = existing.value
    add.date = e?.date ?? ''; add.starts_at = e?.starts_at ?? ''; add.ends_at = e?.ends_at ?? ''
})
const openAdd = () => { add.reset(); add.exam_id = props.examId; add.class_id = picked.value.length === 1 ? picked.value[0] : ''; add.clearErrors(); adding.value = true }
const saveAdd = () => {
    const done = { preserveScroll: true, onSuccess: () => { adding.value = false } }
    existing.value ? add.put(route('exam.routine.update', existing.value.id), done) : add.post(route('exam.routine.store'), done)
}

// ---- change a paper in its row ----------------------------------------------------------------------------------
const editing = ref(null)          // row id
const edit = useForm({ date: '', starts_at: '', ends_at: '' })
const startEdit = (r) => {
    editing.value = r.id
    edit.date = r.date; edit.starts_at = r.starts_at?.slice(0, 5) ?? ''; edit.ends_at = r.ends_at?.slice(0, 5) ?? ''
    edit.clearErrors()
}
const saveEdit = (r) => edit.put(route('exam.routine.update', r.id), { preserveScroll: true, onSuccess: () => { editing.value = null } })

// ---- delete -----------------------------------------------------------------------------------------------------
const confirming = ref(null)
const deleting = ref(false)
const remove = () => {
    deleting.value = true
    router.delete(route('exam.routine.destroy', confirming.value.id), {
        preserveScroll: true,
        onSuccess: () => { confirming.value = null },
        onFinish: () => { deleting.value = false },
    })
}
</script>

<template>
    <Shell title="Exam Routine" subtitle="The date and time of each paper. Tick one, some or all classes. Nothing ticked shows every class."
           route="exam.routine" v-bind="{ years, year, exams, examId, classes, classId }" hide-class>
        <template #actions>
            <a v-if="examId" :href="printUrl" target="_blank" rel="noopener" class="btn shrink-0 gap-1.5 whitespace-nowrap" title="Opens each selected class on its own page, to print or save as PDF">
                <PrinterIcon class="h-4 w-4" aria-hidden="true" />View / Print PDF
            </a>
            <button v-if="can.manage && examId" type="button" class="btn shrink-0 gap-1.5 whitespace-nowrap" @click="openAdd"><PlusIcon class="h-4 w-4" aria-hidden="true" />Add one paper</button>
            <Link v-if="can.manage && examId" :href="createUrl()" class="btn btn-primary shrink-0 gap-1.5 whitespace-nowrap"><CalendarDaysIcon class="h-4 w-4" aria-hidden="true" />Create class routine</Link>
        </template>
        <template #picker>
            <label><span class="field-label">Date</span><input v-model="f.date" type="date" class="field" @change="load()" /></label>
        </template>

        <div v-if="!examId" class="panel px-4 py-14 text-center text-sm text-slate-500">There is no exam in this year yet.</div>

        <template v-else>
            <section v-if="classes.length" class="mb-3 rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900" aria-label="Choose classes">
                <div class="mb-2 flex flex-wrap items-center gap-2">
                    <span class="text-sm font-semibold text-slate-800 dark:text-slate-100">Classes</span>
                    <button type="button" class="rounded-md border px-2.5 py-1 text-xs font-medium"
                            :class="allTicked ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-300 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800'" @click="tickAll">
                        {{ allTicked ? '✓ ' : '' }}Select all
                    </button>
                    <button v-if="picked.length" type="button" class="text-xs font-medium text-slate-500 hover:underline" @click="picked = []">Clear</button>
                    <span class="ml-auto flex items-center gap-2">
                        <span class="hidden text-xs text-slate-500 sm:inline">{{ countLabel }}</span>
                        <button type="button" class="btn btn-primary !h-8 shrink-0 whitespace-nowrap" :disabled="!changed" @click="load()">Show routine</button>
                    </span>
                </div>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7">
                    <button v-for="c in classes" :key="c.id" type="button" role="checkbox" :aria-checked="picked.includes(c.id)" :title="c.label"
                            class="flex min-w-0 items-center gap-2 rounded-lg border px-2.5 py-1.5 text-left text-sm transition-colors"
                            :class="picked.includes(c.id) ? 'border-blue-600 bg-blue-50 font-medium text-blue-800 dark:border-blue-500 dark:bg-blue-950/50 dark:text-blue-200' : 'border-slate-300 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800'"
                            @click="toggleClass(c.id)">
                        <span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded border text-[10px] leading-none" :class="picked.includes(c.id) ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-400'">{{ picked.includes(c.id) ? '✓' : '' }}</span>
                        <span class="truncate">{{ c.label }}</span>
                    </button>
                </div>
                <p class="mt-2 text-xs text-slate-500">Tick as many classes as you like, then press “Show routine”. None ticked means all classes.</p>
            </section>

            <div class="mb-3 inline-flex rounded-lg border border-slate-200 bg-white p-0.5 text-sm dark:border-slate-800 dark:bg-slate-900" role="tablist" aria-label="How to show the routine">
                <button v-for="t in [{ k: 'class', n: 'Class-wise routine' }, { k: 'list', n: 'All papers list' }]" :key="t.k" type="button" role="tab" :aria-selected="view === t.k"
                        class="rounded-md px-3 py-1.5 font-medium transition-colors"
                        :class="view === t.k ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'" @click="view !== t.k && setView(t.k)">{{ t.n }}</button>
            </div>

            <div class="mb-3 flex flex-wrap items-center gap-3">
                <input v-model="f.q" type="search" class="field max-w-xs" placeholder="Find a subject" aria-label="Find a subject" />
                <button v-if="f.q || f.date" type="button" class="text-sm font-medium text-blue-700 hover:underline dark:text-blue-400" @click="f.q = ''; f.date = ''; load()">Clear filters</button>
                <p v-if="stats" class="ml-auto text-sm text-slate-600 dark:text-slate-400">
                    {{ stats.scheduled }} paper{{ stats.scheduled === 1 ? '' : 's' }} with a date<template v-if="stats.first">, {{ stats.first }} to {{ stats.last }}</template>
                    <span v-if="stats.missing" class="ml-2 text-amber-700 dark:text-amber-400">· {{ stats.missing }} subject{{ stats.missing === 1 ? '' : 's' }} still without a date</span>
                </p>
            </div>

            <!-- class-wise: the routine of one class on a paper, then add, change or delete from it -->
            <template v-if="view === 'class' && sheets">
                <div v-if="!sheets.data.length" class="panel px-4 py-14 text-center text-sm text-slate-500">No class to show.</div>
                <template v-for="s in sheets.data" :key="s.class_id">
                    <div class="mx-auto mb-3 flex max-w-4xl flex-wrap items-center gap-2">
                        <nav v-if="order.length > 1" class="flex min-w-0 flex-1 items-center gap-1.5 sm:flex-none" aria-label="Choose the class to show">
                            <Link v-if="sheets.prev_page_url" :href="sheets.prev_page_url" preserve-scroll preserve-state class="btn !h-9 !px-2.5" aria-label="Previous class">‹</Link>
                            <span v-else class="btn !h-9 !px-2.5 pointer-events-none opacity-40" aria-hidden="true">‹</span>
                            <select class="field !h-9 min-w-0 flex-1 sm:w-56 sm:flex-none" :value="sheets.current_page" aria-label="Class" @change="goClass($event.target.value)">
                                <option v-for="(name, i) in order" :key="i" :value="i + 1">{{ name }}</option>
                            </select>
                            <Link v-if="sheets.next_page_url" :href="sheets.next_page_url" preserve-scroll preserve-state class="btn !h-9 !px-2.5" aria-label="Next class">›</Link>
                            <span v-else class="btn !h-9 !px-2.5 pointer-events-none opacity-40" aria-hidden="true">›</span>
                        </nav>
                        <div class="ml-auto flex flex-wrap gap-1.5">
                            <a v-if="s.rows.length" :href="printOne(s.class_id)" target="_blank" rel="noopener" class="btn !h-9 gap-1"><PrinterIcon class="h-4 w-4" aria-hidden="true" />Print</a>
                            <Link v-if="can.manage" :href="createUrl(s.class_id)" class="btn btn-primary !h-9">{{ s.dated ? 'Edit whole routine' : 'Create routine' }}</Link>
                            <button v-if="can.manage && s.dated" type="button" class="btn btn-danger !h-9" @click="clearing = s">Clear</button>
                        </div>
                    </div>

                    <article class="mx-auto max-w-4xl rounded-xl bg-white p-2 shadow-md ring-1 ring-slate-200 sm:p-3 dark:bg-slate-900 dark:ring-slate-800" :style="{ '--paper': school?.color || '#1f3a5f' }">
                        <div class="rounded-lg border-2 border-[color:var(--paper)] px-3 py-5 sm:px-8 sm:py-7 dark:border-slate-600">
                            <header class="text-center">
                                <img v-if="school?.logo" :src="school.logo" alt="" class="mx-auto mb-2 h-14 w-14 object-contain sm:h-16 sm:w-16" loading="lazy" decoding="async" />
                                <h2 class="text-lg font-bold leading-tight text-[color:var(--paper)] sm:text-2xl dark:text-white">{{ school?.name }}</h2>
                                <p v-if="school?.address || school?.phone" class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ [school.address, school.phone].filter(Boolean).join(' · ') }}</p>
                                <div class="mx-auto my-3 h-px w-24 bg-[color:var(--paper)] dark:bg-slate-600"></div>
                                <p class="text-sm font-semibold uppercase tracking-[0.25em] text-slate-800 dark:text-slate-100 sm:text-base">Exam Routine</p>
                                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ examName }} · {{ year }}</p>
                                <p class="mt-2 inline-flex flex-wrap items-center justify-center gap-x-3 gap-y-1 rounded-full bg-slate-100 px-4 py-1 text-sm font-medium text-slate-800 dark:bg-slate-800 dark:text-slate-100">
                                    <span>Class: {{ s.class }}</span><span v-if="s.shift" class="text-slate-500 dark:text-slate-400">Shift: {{ s.shift }}</span>
                                </p>
                            </header>

                            <div v-if="!s.rows.length" class="mt-6 rounded-lg border border-dashed border-slate-300 px-4 py-10 text-center text-sm text-slate-500 dark:border-slate-700">
                                No paper of this class has a date{{ f.q || f.date ? ' for these filters' : ' yet' }}.
                                <Link v-if="can.manage && !f.q && !f.date" :href="createUrl(s.class_id)" class="ml-1 font-medium text-blue-700 hover:underline dark:text-blue-400">Create the routine</Link>
                            </div>
                            <div v-else class="mt-5 overflow-x-auto">
                                <table class="w-full min-w-[440px] border-collapse text-sm">
                                    <thead>
                                        <tr class="bg-slate-100 text-left text-xs uppercase tracking-wide text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                            <th scope="col" class="w-8 border border-slate-300 px-2 py-2 text-center dark:border-slate-700">#</th>
                                            <th scope="col" class="border border-slate-300 px-3 py-2 dark:border-slate-700">Date</th>
                                            <th scope="col" class="border border-slate-300 px-3 py-2 dark:border-slate-700">Time</th>
                                            <th scope="col" class="border border-slate-300 px-3 py-2 dark:border-slate-700">Subject</th>
                                            <th v-if="can.manage" scope="col" class="w-px border border-slate-300 px-2 py-2 dark:border-slate-700"><span class="sr-only">Actions</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(r, i) in s.rows" :key="r.id" :class="r.off ? 'bg-red-50 dark:bg-red-950/30' : ''">
                                            <td class="border border-slate-300 px-2 py-2 text-center text-slate-500 dark:border-slate-700">{{ i + 1 }}</td>
                                            <template v-if="editing === r.id">
                                                <td class="border border-slate-300 px-2 py-2 dark:border-slate-700"><input v-model="edit.date" type="date" class="field !h-8" aria-label="Date" required /><p v-if="edit.errors.date" class="mt-1 text-xs text-red-600">{{ edit.errors.date }}</p></td>
                                                <td class="border border-slate-300 px-2 py-2 dark:border-slate-700">
                                                    <div class="flex flex-col gap-1 sm:flex-row sm:items-center"><input v-model="edit.starts_at" type="time" class="field !h-8" aria-label="Starts" /><span class="hidden sm:inline">–</span><input v-model="edit.ends_at" type="time" class="field !h-8" aria-label="Ends" /></div>
                                                    <p v-if="edit.errors.starts_at || edit.errors.ends_at" class="mt-1 text-xs text-red-600">{{ edit.errors.starts_at || edit.errors.ends_at }}</p>
                                                </td>
                                                <td class="border border-slate-300 px-3 py-2 font-semibold dark:border-slate-700">{{ r.subject }}</td>
                                                <td class="whitespace-nowrap border border-slate-300 px-2 py-2 text-right dark:border-slate-700">
                                                    <button type="button" class="btn btn-primary !h-8" :disabled="edit.processing" @click="saveEdit(r)">Save</button>
                                                    <button type="button" class="btn !h-8 ml-1" @click="editing = null">Cancel</button>
                                                </td>
                                            </template>
                                            <template v-else>
                                                <td class="whitespace-nowrap border border-slate-300 px-3 py-2 dark:border-slate-700">
                                                    <span class="font-medium text-slate-900 dark:text-white">{{ r.date_label }}</span>
                                                    <span class="block text-xs text-slate-500">{{ r.weekday }}</span>
                                                    <span v-if="r.off" class="mt-1 block text-[11px] font-semibold text-red-700 dark:text-red-400" :title="`This day is off for the class: ${r.off}`">⚠ Off day: {{ r.off }}</span>
                                                </td>
                                                <td class="whitespace-nowrap border border-slate-300 px-3 py-2 dark:border-slate-700">{{ r.time }}</td>
                                                <td class="border border-slate-300 px-3 py-2 font-semibold text-slate-900 dark:border-slate-700 dark:text-white">{{ r.subject }}</td>
                                                <td v-if="can.manage" class="whitespace-nowrap border border-slate-300 px-2 py-2 text-right dark:border-slate-700">
                                                    <button type="button" class="btn !h-8" @click="startEdit(r)">Edit</button>
                                                    <button type="button" class="btn btn-danger !h-8 ml-1" @click="confirming = { ...r, class: s.class }">Delete</button>
                                                </td>
                                            </template>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p v-if="s.missing.length" class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-950/30 dark:text-amber-300"><b>Date to be announced:</b> {{ s.missing.join(', ') }}</p>

                            <div class="mt-10 grid grid-cols-3 gap-3 text-center text-[11px] text-slate-600 sm:text-xs dark:text-slate-400">
                                <div class="border-t border-slate-400 pt-1 dark:border-slate-600">Class teacher</div>
                                <div class="border-t border-slate-400 pt-1 dark:border-slate-600">Exam controller</div>
                                <div class="border-t border-slate-400 pt-1 dark:border-slate-600">Head of institution</div>
                            </div>
                        </div>
                    </article>
                </template>
            </template>

            <section v-else class="panel overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="data-table w-full min-w-[820px]">
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <th scope="col">Time</th>
                                <th scope="col">Class</th>
                                <th scope="col">Subject</th>
                                <th v-if="can.manage" scope="col" class="text-right"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in rows.data" :key="r.id">
                                <template v-if="editing === r.id">
                                    <td><input v-model="edit.date" type="date" class="field !h-8" aria-label="Date" required /><p v-if="edit.errors.date" class="mt-1 text-xs text-red-600">{{ edit.errors.date }}</p></td>
                                    <td>
                                        <div class="flex items-center gap-1">
                                            <input v-model="edit.starts_at" type="time" class="field !h-8" aria-label="Starts" />
                                            <span>–</span>
                                            <input v-model="edit.ends_at" type="time" class="field !h-8" aria-label="Ends" />
                                        </div>
                                        <p v-if="edit.errors.starts_at || edit.errors.ends_at" class="mt-1 text-xs text-red-600">{{ edit.errors.starts_at || edit.errors.ends_at }}</p>
                                    </td>
                                    <td>{{ r.class }}</td>
                                    <td class="font-medium">{{ r.subject }}</td>
                                    <td class="whitespace-nowrap text-right">
                                        <button type="button" class="btn btn-primary !h-8" :disabled="edit.processing" @click="saveEdit(r)">Save</button>
                                        <button type="button" class="btn !h-8 ml-1" @click="editing = null">Cancel</button>
                                    </td>
                                </template>
                                <template v-else>
                                    <td class="whitespace-nowrap">
                                        <span class="font-medium">{{ r.date_label }}</span>
                                        <span class="block text-xs text-slate-500">{{ r.weekday }}</span>
                                        <span v-if="r.off" class="badge mt-1 border border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300" :title="`This day is off for the class: ${r.off}`">⚠ Off day: {{ r.off }}</span>
                                    </td>
                                    <td class="whitespace-nowrap">{{ r.time }}</td>
                                    <td>{{ r.class }}</td>
                                    <td class="font-medium text-slate-900 dark:text-white">{{ r.subject }}</td>
                                    <td v-if="can.manage" class="whitespace-nowrap text-right">
                                        <button type="button" class="btn !h-8" @click="startEdit(r)">Edit</button>
                                        <button type="button" class="btn btn-danger !h-8 ml-1" @click="confirming = r">Delete</button>
                                    </td>
                                </template>
                            </tr>
                            <tr v-if="!rows.data.length">
                                <td :colspan="can.manage ? 5 : 4" class="py-14 text-center text-sm text-slate-500 dark:text-slate-400">No papers have a date for these filters yet.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Pager :page="rows" />
            </section>
        </template>

        <!-- add a paper -->
        <div v-if="adding" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4 sm:p-8" @mousedown.self="adding = false">
            <form class="w-full max-w-md rounded-lg bg-white shadow-xl dark:bg-slate-900" role="dialog" aria-modal="true" aria-labelledby="add-title" @submit.prevent="saveAdd">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                    <h2 id="add-title" class="text-base font-semibold text-slate-900 dark:text-white">{{ existing ? 'Change a paper' : 'Add a paper' }}</h2>
                    <button type="button" class="text-xl leading-none text-slate-400 hover:text-slate-700" aria-label="Close" @click="adding = false">×</button>
                </div>
                <div class="space-y-3 px-5 py-5 text-sm">
                    <div>
                        <label class="field-label" for="a-class">Class</label>
                        <select id="a-class" v-model="add.class_id" class="field" required>
                            <option value="">Choose a class</option>
                            <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="field-label" for="a-subject">Subject</label>
                        <select id="a-subject" v-model="add.subject_id" class="field" required :disabled="!add.class_id">
                            <option value="">Choose a subject</option>
                            <option v-for="s in addSubjects" :key="s.id" :value="s.id">{{ s.name }}{{ s.existing ? ` ✓ already set (${s.existing.date_label})` : '' }}</option>
                        </select>
                        <p v-if="existing" class="mt-1 rounded border border-amber-300 bg-amber-50 px-2 py-1 text-xs text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                            This subject already has a date in this class. Saving will change it; no second paper is made.
                        </p>
                        <p v-if="add.errors.subject_id" class="mt-1 text-xs text-red-600">{{ add.errors.subject_id }}</p>
                    </div>
                    <div>
                        <label class="field-label" for="a-date">Date</label>
                        <input id="a-date" v-model="add.date" type="date" class="field" required />
                        <p v-if="add.errors.date" class="mt-1 text-xs text-red-600">{{ add.errors.date }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="field-label" for="a-from">Starts</label><input id="a-from" v-model="add.starts_at" type="time" class="field" /></div>
                        <div><label class="field-label" for="a-to">Ends</label><input id="a-to" v-model="add.ends_at" type="time" class="field" /></div>
                    </div>
                    <p v-if="add.errors.starts_at || add.errors.ends_at" class="text-xs text-red-600">{{ add.errors.starts_at || add.errors.ends_at }}</p>
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                    <button type="button" class="btn" @click="adding = false">Cancel</button>
                    <button type="submit" class="btn btn-primary" :disabled="add.processing">{{ add.processing ? 'Saving…' : (existing ? 'Update' : 'Add') }}</button>
                </div>
            </form>
        </div>

        <!-- clear the whole routine of a class -->
        <div v-if="clearing" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-900/50 p-4 sm:p-8" @mousedown.self="clearing = null">
            <div class="w-full max-w-md rounded-lg bg-white shadow-xl dark:bg-slate-900" role="alertdialog" aria-modal="true" aria-labelledby="clr-title">
                <div class="border-b border-slate-200 px-5 py-3 dark:border-slate-800"><h2 id="clr-title" class="text-base font-semibold text-slate-900 dark:text-white">Clear the routine of {{ clearing.class }}?</h2></div>
                <p class="px-5 py-4 text-sm text-slate-700 dark:text-slate-300">All {{ clearing.dated }} dated paper{{ clearing.dated === 1 ? '' : 's' }} of this class are taken off the routine. The subjects stay in the exam.</p>
                <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                    <button type="button" class="btn" @click="clearing = null">Cancel</button>
                    <button type="button" class="btn btn-danger" :disabled="clearBusy" @click="clearClass">{{ clearBusy ? 'Clearing…' : 'Clear routine' }}</button>
                </div>
            </div>
        </div>

        <!-- delete -->
        <div v-if="confirming" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-900/50 p-4 sm:p-8" @mousedown.self="confirming = null">
            <div class="w-full max-w-md rounded-lg bg-white shadow-xl dark:bg-slate-900" role="alertdialog" aria-modal="true" aria-labelledby="del-title">
                <div class="border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                    <h2 id="del-title" class="text-base font-semibold text-slate-900 dark:text-white">Take {{ confirming.subject }} off the routine?</h2>
                </div>
                <p class="px-5 py-4 text-sm text-slate-700 dark:text-slate-300">{{ confirming.class }}, {{ confirming.date_label }}. The subject stays in the exam; only its date and time are removed.</p>
                <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                    <button type="button" class="btn" @click="confirming = null">Cancel</button>
                    <button type="button" class="btn btn-danger" :disabled="deleting" @click="remove">{{ deleting ? 'Deleting…' : 'Delete' }}</button>
                </div>
            </div>
        </div>
    </Shell>
</template>
