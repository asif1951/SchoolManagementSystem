<script setup>
/** Mark Entry (one subject) and Class Wise Mark Entry (every subject side by side). Only changed rows are sent. */
import Shell from '@/Components/Exams/Shell.vue'
import { router } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'

const props = defineProps({ years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number, mode: String, subjects: Array, subjectId: Number, sheet: Object })
const cells = reactive({})               // `${student}-${subject}` => { absent, marks: {component: value} }
const original = {}
const key = (st, su) => `${st}-${su}`
const load = () => {
    Object.keys(cells).forEach((k) => delete cells[k])
    for (const k of Object.keys(original)) delete original[k]
    for (const su of props.sheet?.subjects ?? []) {
        for (const id of su.takers) {
            const c = { absent: !!props.sheet.absent[su.id]?.[id], marks: Object.fromEntries(su.parts.map((p) => [p.component, props.sheet.marks[su.id]?.[id]?.[p.component] ?? ''])) }
            cells[key(id, su.id)] = c
            original[key(id, su.id)] = JSON.stringify(c)
        }
    }
}
watch(() => props.sheet, load, { immediate: true })

const bad = (su, c) => su.parts.some((p) => { const v = c.marks[p.component]; return v !== '' && v !== null && (Number.isNaN(Number(v)) || Number(v) < 0 || Number(v) > p.full) })
const changed = computed(() => {
    const out = []
    for (const su of props.sheet?.subjects ?? []) {
        const rows = su.takers.filter((id) => JSON.stringify(cells[key(id, su.id)]) !== original[key(id, su.id)]).map((id) => {
            const c = cells[key(id, su.id)]
            return { student_id: id, absent: c.absent, marks: Object.fromEntries(Object.entries(c.marks).map(([k, v]) => [k, v === '' ? null : v])) }
        })
        if (rows.length) out.push({ id: su.id, revision: su.revision, rows })
    }
    return out
})
const invalid = computed(() => (props.sheet?.subjects ?? []).some((su) => su.takers.some((id) => cells[key(id, su.id)] && !cells[key(id, su.id)].absent && bad(su, cells[key(id, su.id)]))))
const count = computed(() => changed.value.reduce((n, s) => n + s.rows.length, 0))
const total = (su, id) => { const c = cells[key(id, su.id)]; if (!c) return ''; if (c.absent) return 'AB'; const v = Object.values(c.marks); return v.every((x) => x === '' || x === null) ? '' : Math.round(v.reduce((n, x) => n + (Number(x) || 0), 0) * 100) / 100 }
const entered = (su) => su.takers.filter((id) => { const c = cells[key(id, su.id)]; return c && (c.absent || Object.values(c.marks).every((x) => x !== '' && x !== null)) }).length

const search = ref('')
const students = computed(() => {
    const takers = new Set((props.sheet?.subjects ?? []).flatMap((s) => s.takers))
    const q = search.value.trim().toLowerCase()
    return (props.sheet?.students ?? []).filter((s) => takers.has(s.id) && (!q || s.name.toLowerCase().includes(q) || String(s.roll) === q))
})
const saving = ref(false)
const leaving = ref(false)
const save = () => {
    leaving.value = true
    router.post(route('exam.marks.save'), { _method: 'put', exam: props.examId, class: props.classId, subjects: changed.value },
        { preserveScroll: true, preserveState: true, onStart: () => { saving.value = true }, onFinish: () => { saving.value = false; leaving.value = false } })
}
const lock = (ids, value) => {
    if (count.value) return window.alert('Save your changes first.')
    if (window.confirm(value ? 'Lock these marks? They cannot be changed until unlocked.' : 'Unlock these marks?')) router.post(route('exam.marks.lock'), { exam: props.examId, class: props.classId, subjects: ids, lock: value }, { preserveScroll: true })
}
const lockable = computed(() => (props.sheet?.subjects ?? []).filter((s) => !s.locked && s.can_lock))
const unlockable = computed(() => (props.sheet?.subjects ?? []).filter((s) => s.locked && s.can_unlock))
// Enter and the arrow keys move down a column, like a spreadsheet
const move = (e, step) => {
    const column = e.target.dataset.col
    const inputs = [...document.querySelectorAll(`input[data-col="${column}"]:not(:disabled)`)]
    const next = inputs[inputs.indexOf(e.target) + step]
    if (next) { next.focus(); next.select() }
}
const stop = router.on('before', (e) => { if (count.value && !leaving.value && e.detail.visit.method === 'get' && !window.confirm('Your marks are not saved. Leave this page?')) e.preventDefault() })
const warn = (e) => { if (count.value) { e.preventDefault(); e.returnValue = '' } }
onMounted(() => window.addEventListener('beforeunload', warn))
onBeforeUnmount(() => { stop(); window.removeEventListener('beforeunload', warn) })
const pickSubject = (id) => router.get(route('exam.marks.entry'), { exam: props.examId, class: props.classId, ...(id ? { subject: id } : {}) }, { preserveScroll: true })
</script>

<template>
    <Shell :title="mode === 'single' ? 'Mark Entry' : 'Class Wise Mark Entry'" :subtitle="mode === 'single' ? 'One subject of a class. Enter moves to the next student.' : 'All subjects of a class side by side.'"
           :route="mode === 'single' ? 'exam.marks.entry' : 'exam.marks.class'" v-bind="{ years, year, exams, examId, classes, classId }" need-class>
        <template #picker>
            <label v-if="mode === 'single'"><span class="field-label">Subject</span><select class="field" :value="subjectId ?? ''" :disabled="!classId" @change="pickSubject($event.target.value)"><option value="">Choose a subject</option><option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.locked ? '🔒 ' : '' }}{{ s.name }}</option></select></label>
        </template>

        <p v-if="mode === 'single' && !sheet" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">{{ subjects.length ? 'Choose a subject.' : 'No subject of this class is available to you.' }}</p>
        <template v-else-if="sheet">
            <p v-if="sheet.closed" class="mb-3 rounded-md border border-orange-300 bg-orange-50 px-4 py-2.5 text-sm text-orange-950" role="status">{{ sheet.closed }}</p>
            <div class="mb-2 flex flex-wrap items-center gap-2">
                <input v-model="search" type="search" class="field !w-56" placeholder="Search name or roll" aria-label="Search students">
                <span class="flex-1" />
                <button v-if="lockable.length" type="button" class="btn" @click="lock(lockable.map((s) => s.id), true)">🔒 Lock {{ lockable.length === 1 ? lockable[0].name : `${lockable.length} subjects` }}</button>
                <button v-if="unlockable.length" type="button" class="btn" @click="lock(unlockable.map((s) => s.id), false)">Unlock {{ unlockable.length === 1 ? unlockable[0].name : `${unlockable.length} subjects` }}</button>
            </div>
            <p v-if="!students.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No student takes this.</p>
            <div v-else class="max-h-[68vh] overflow-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <table class="w-full border-collapse text-sm">
                    <thead class="sticky top-0 z-10 bg-slate-100 dark:bg-slate-800">
                        <tr>
                            <th rowspan="2" class="sticky left-0 z-20 min-w-[12rem] bg-slate-100 px-3 py-2 text-left dark:bg-slate-800">Roll · Name</th>
                            <th v-for="su in sheet.subjects" :key="su.id" :colspan="su.parts.length + 1 + (su.parts.length > 1 ? 1 : 0)" class="border-l border-slate-300 px-2 py-1.5 dark:border-slate-700">
                                {{ su.locked ? '🔒 ' : '' }}{{ su.name }} <span class="block whitespace-nowrap text-xs font-normal normal-case tracking-normal text-slate-500">{{ entered(su) }}/{{ su.takers.length }} entered<template v-if="su.locked_by"> · locked by {{ su.locked_by }}</template></span></th>
                        </tr>
                        <tr class="text-xs">
                            <template v-for="su in sheet.subjects" :key="su.id">
                                <th v-for="p in su.parts" :key="p.component" class="border-l border-slate-200 px-1 py-1 font-medium dark:border-slate-700">{{ p.code }} <span class="text-slate-500">/{{ p.full }}</span></th>
                                <th v-if="su.parts.length > 1" class="px-1">Total</th><th class="px-1" title="Absent">AB</th>
                            </template>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="s in students" :key="s.id" class="border-t border-slate-100 dark:border-slate-800">
                            <th class="sticky left-0 max-w-[16rem] truncate bg-white px-3 py-1 text-left font-medium dark:bg-slate-900"><span class="mr-2 tabular-nums text-slate-500">{{ s.roll || '—' }}</span>{{ s.name }}</th>
                            <template v-for="su in sheet.subjects" :key="su.id">
                                <template v-if="cells[`${s.id}-${su.id}`]">
                                    <td v-for="p in su.parts" :key="p.component" class="border-l border-slate-100 px-1 py-1 text-center dark:border-slate-800">
                                        <input v-model="cells[`${s.id}-${su.id}`].marks[p.component]" :data-col="`${su.id}-${p.component}`" type="text" inputmode="decimal" autocomplete="off" class="field !h-8 !w-16 !px-1 text-center tabular-nums"
                                               :class="bad(su, cells[`${s.id}-${su.id}`]) && '!border-red-600 !bg-red-50'" :disabled="!su.editable || cells[`${s.id}-${su.id}`].absent" :aria-label="`${s.name}, ${su.name} ${p.code}`"
                                               @keydown.enter.prevent="move($event, 1)" @keydown.down.prevent="move($event, 1)" @keydown.up.prevent="move($event, -1)">
                                    </td>
                                    <td v-if="su.parts.length > 1" class="px-1 text-center font-semibold tabular-nums">{{ total(su, s.id) }}</td>
                                    <td class="px-1 text-center"><input v-model="cells[`${s.id}-${su.id}`].absent" type="checkbox" :disabled="!su.editable" :aria-label="`${s.name} absent in ${su.name}`"></td>
                                </template>
                                <td v-else :colspan="su.parts.length + 1 + (su.parts.length > 1 ? 1 : 0)" class="border-l border-slate-100 bg-slate-50 text-center text-slate-400 dark:border-slate-800 dark:bg-slate-800/50">—</td>
                            </template>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="sticky bottom-0 z-20 mt-3 flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 bg-white/95 p-3 shadow-lg dark:border-slate-700 dark:bg-slate-900/95">
                <span class="text-sm">{{ count ? `${count} change(s) not saved` : 'Nothing to save' }}</span><span v-if="invalid" class="text-sm font-semibold text-red-700">Correct the red marks.</span><span class="flex-1" />
                <button v-if="count" type="button" class="btn" @click="load">Undo changes</button>
                <button type="button" class="btn btn-primary" :disabled="saving || invalid || !count" @click="save">Save marks</button>
            </div>
        </template>
    </Shell>
</template>
