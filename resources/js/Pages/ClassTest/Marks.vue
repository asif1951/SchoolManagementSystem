<script setup>
import Pager from '@/Components/Pager.vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PublishButton from '@/Components/ClassTest/PublishButton.vue'
import { button, empty, field, label, panel, primary } from '@/lib/ui'
import { toast } from '@/toast'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref, watch } from 'vue'

const props = defineProps({ test: Object, search: String, stats: Object, students: Object })

// ---- the sheet ---------------------------------------------------------
const value = (m) => (m === '' || m === null ? null : Number(m))
const rows = ref([])
const stats = ref(props.stats)
// a reload of the same page (the test was edited) keeps what was typed and not yet saved
watch(() => props.students, () => {
    const typed = new Map(rows.value.filter((r) => value(r.mark) !== r.was.mark || r.absent !== r.was.absent).map((r) => [r.id, r]))
    rows.value = props.students.data.map((s) => ({ ...s, ...(typed.has(s.id) ? { mark: typed.get(s.id).mark, absent: typed.get(s.id).absent } : {}), was: { mark: s.mark, absent: s.absent } }))
}, { immediate: true })
watch(() => props.stats, (v) => { stats.value = v })

const wrong = (r) => !r.absent && value(r.mark) !== null && (value(r.mark) < 0 || value(r.mark) > props.test.full)
const changed = computed(() => rows.value.filter((r) => value(r.mark) !== r.was.mark || r.absent !== r.was.absent))
const busy = ref(false)

const absent = (r) => { r.absent = !r.absent; if (r.absent) r.mark = null }
// Enter and the arrow keys walk down the list, so marks can be typed without the mouse
const go = (event, step) => {
    const boxes = [...document.querySelectorAll('input[data-mark]:not(:disabled)')]
    const next = boxes[boxes.indexOf(event.target) + step]
    next?.focus()
    next?.select()
}

const save = async () => {
    if (busy.value || !changed.value.length) return
    const bad = changed.value.find(wrong)
    if (bad) { toast(`${bad.name}: the mark must be between 0 and ${props.test.full}.`, 'error'); return }
    busy.value = true
    const sent = changed.value.map((r) => ({ student_id: r.id, mark: value(r.mark), absent: r.absent }))
    try {
        const { data } = await window.axios.put(route('class-tests.marks', props.test.id), { rows: sent })
        for (const s of sent) {
            const row = rows.value.find((r) => r.id === s.student_id)
            if (row) row.was = { mark: s.mark, absent: s.absent }
        }
        stats.value = data.stats
        toast('Marks saved.')
    } catch (e) {
        toast(Object.values(e.response?.data?.errors ?? {})[0]?.[0] ?? e.response?.data?.message ?? 'Could not reach the server. Check the connection and try again.', 'error')
    } finally {
        busy.value = false
    }
}

// typed marks are not lost by walking away without saving
const leaving = router.on('before', (e) => {
    if (e.detail.visit.method === 'get' && changed.value.length && !window.confirm('Some marks are not saved. Leave without saving them?')) e.preventDefault()
})
const unload = (e) => { if (changed.value.length) e.preventDefault() }
window.addEventListener('beforeunload', unload)
onBeforeUnmount(() => { leaving(); window.removeEventListener('beforeunload', unload) })

// ---- search ------------------------------------------------------------
const term = ref(props.search)
let timer
watch(term, (v) => {
    clearTimeout(timer)
    timer = setTimeout(() => router.get(route('class-tests.show', props.test.id), v.trim() ? { search: v.trim() } : {}, { preserveState: true, preserveScroll: true, replace: true }), 350)
})
onBeforeUnmount(() => clearTimeout(timer))

// ---- the details of the test --------------------------------------------
const editing = ref(false)
const form = useForm({ title: props.test.title, date: props.test.date, full_marks: props.test.full })
const update = () => form.put(route('class-tests.update', props.test.id), { preserveScroll: true, preserveState: true, onSuccess: () => { editing.value = false } })
const remove = () => window.confirm(`Delete "${props.test.title}" and its marks?`) && router.delete(route('class-tests.destroy', props.test.id))
const day = (d) => new Date(`${d}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })

const cards = computed(() => [
    ['Marks entered', `${stats.value.entered} / ${stats.value.students}`],
    ['Absent', stats.value.absent],
    ['Average', stats.value.average ?? '—'],
    ['Highest', stats.value.highest ?? '—'],
])
</script>

<template>
    <Head :title="test.title" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <section :class="panel">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <Link :href="route('class-tests')" class="text-xs font-semibold text-brand-700 hover:underline dark:text-brand-300">‹ All class tests</Link>
                            <h2 class="truncate text-lg font-semibold text-slate-900 dark:text-white">{{ test.title }}</h2>
                            <p class="text-sm text-slate-500 dark:text-slate-400">{{ test.subject }} · {{ test.class }} · {{ day(test.date) }} · full marks {{ test.full }}</p>
                        </div>
                        <div class="grid grid-cols-2 gap-2 sm:flex">
                            <PublishButton :test="test" :entered="stats.entered" />
                            <Link :href="route('class-tests.result', test.id)" :class="[primary, 'flex items-center justify-center !px-3 sm:!px-5']">Result</Link>
                            <button type="button" :class="button" @click="editing = !editing">{{ editing ? 'Close' : 'Edit test' }}</button>
                            <button type="button" :class="[button, 'text-red-600 dark:text-red-400']" @click="remove">Delete</button>
                        </div>
                    </div>
                    <form v-if="editing" class="mt-3 grid gap-3 border-t border-slate-100 pt-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto] dark:border-slate-800" @submit.prevent="update">
                        <label><span :class="label">Name of the test</span><input v-model="form.title" type="text" maxlength="150" :class="field" /></label>
                        <label><span :class="label">Date</span><input v-model="form.date" type="date" :class="field" /></label>
                        <label><span :class="label">Full marks</span><input v-model="form.full_marks" type="number" min="1" max="1000" step="any" :class="field" /></label>
                        <div class="flex items-end"><button type="submit" :class="[primary, 'w-full']" :disabled="form.processing">Save test</button></div>
                    </form>
                </section>

                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <div v-for="[name, figure] in cards" :key="name" :class="panel">
                        <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ name }}</p>
                        <p class="text-xl font-semibold tabular-nums text-slate-900 dark:text-white">{{ figure }}</p>
                    </div>
                </div>

                <section class="rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex flex-col gap-2 border-b border-slate-100 p-3 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                        <input v-model="term" type="search" maxlength="60" placeholder="Find a student: name, ID or roll" aria-label="Find a student" :class="[field, 'sm:max-w-xs']" />
                        <p class="text-xs text-slate-500 dark:text-slate-400">Type a mark and press Enter to go to the next student.</p>
                    </div>

                    <ul v-if="rows.length" class="divide-y divide-slate-100 dark:divide-slate-800">
                        <li v-for="r in rows" :key="r.id" :class="['flex items-center gap-3 px-3 py-2', r.absent ? 'bg-red-50 dark:bg-red-950/30' : '']">
                            <span class="w-9 shrink-0 text-center text-sm font-semibold tabular-nums text-slate-500 dark:text-slate-400">{{ r.roll || '—' }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-slate-900 dark:text-white" :title="r.name">{{ r.name }}</span>
                                <span class="block truncate text-xs text-slate-400">{{ r.code }}</span>
                            </span>
                            <input v-model="r.mark" data-mark type="number" inputmode="decimal" min="0" :max="test.full" step="any" :disabled="r.absent" :placeholder="r.absent ? '—' : `/ ${test.full}`" :aria-label="`Mark of ${r.name}`"
                                   :class="[field, '!w-20 shrink-0 text-right tabular-nums sm:!w-28', wrong(r) ? '!border-red-500 !ring-1 !ring-red-500' : '']"
                                   @keydown.enter.prevent="go($event, 1)" @keydown.down.prevent="go($event, 1)" @keydown.up.prevent="go($event, -1)" @wheel="$event.target.blur()" />
                            <button type="button" :aria-pressed="r.absent" :class="['h-10 w-20 shrink-0 rounded-lg border text-xs font-semibold', r.absent ? 'border-red-600 bg-red-600 text-white' : 'border-slate-300 text-slate-500 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800']" @click="absent(r)">Absent</button>
                        </li>
                    </ul>
                    <p v-else class="px-4 py-12 text-center text-sm text-slate-500 dark:text-slate-400">{{ search ? 'No student matches.' : 'This class has no active student.' }}</p>

                    <!-- always in reach while typing down a long class -->
                    <div v-if="rows.length" class="sticky bottom-0 flex items-center justify-between gap-3 rounded-b-xl border-t border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                        <span class="text-sm text-slate-500 dark:text-slate-400">{{ changed.length ? `${changed.length} not saved` : 'All saved' }}</span>
                        <button type="button" :class="primary" :disabled="busy || !changed.length" @click="save">{{ busy ? 'Saving…' : 'Save marks' }}</button>
                    </div>
                </section>

                <Pager :page="students" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
