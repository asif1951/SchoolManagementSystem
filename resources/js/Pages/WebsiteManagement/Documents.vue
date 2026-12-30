<script setup>
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, empty, field, label, panel, primary } from '@/lib/ui'
import { toast } from '@/toast'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({ kind: String, group: String, kinds: Object, filters: Object, rows: Object })
const [base, menu] = {
    information: ['website-management.information', 'Information'],
    admission: ['website-management.admission-pages', 'Admission'],
    academic: ['website-management.academic-pages', 'Academic'],
    student: ['website-management.student-pages', 'Student'],
    result: ['website-management.result-pages', 'Result'],
}[props.group]

// a Student page is plain writing: it has no issuer, memo number or date of issue
const letters = props.group !== 'student'
// the pages of the menu that fill themselves, and where their figures are kept
const automatic = {
    student: [['Tuition Fees', 'Fee Setup', '/fees/setup'], ['Exam Schedule', 'Exam Module', '/exam']],
    result: [['Exam Result', 'Exam Module (when a result is published)', '/exam'], ['Academic Result', 'the same exams', '/exam'], ['Class Test Result', 'Class Test (when a test is published)', '/class-tests']],
}[props.group]
// what to write on each page
const hints = {
    'mobile-banking': 'bKash (Merchant): 01XXXXXXXXX\nReference: Student ID\n\nMethod | Number | Type\nbKash | 01XXXXXXXXX | Merchant\nNagad | 01XXXXXXXXX | Merchant',
    'daily-activities': 'Time | Activity\n9:45 AM | Assembly\n10:00 AM | Classes begin\n1:00 PM | Tiffin break',
    'student-uniform': '**Boys**\nWhite shirt, navy blue trousers, black shoes\n\n**Girls**\nWhite dress, navy blue belt, black shoes',
    'exam-system': 'How many exams there are in a year, how the marks are divided, the pass mark…\n\nThe grading table is added by itself.',
    'rules-and-regulations': '1. Be at school 15 minutes before the assembly.\n2. Wear the full uniform every day.',
    scholarship: 'Who can apply, how much it is, the last date and the papers needed…',
    'board-exam-result': 'Exam | Appeared | Passed | GPA 5 | Pass rate\nSSC 2026 | 120 | 118 | 35 | 98.33%',
    'evaluation-result': 'Roll | Name | Result\n1 | … | Very good',
    'scholarship-result': 'Roll | Name | Class | Scholarship\n1 | … | 5 | Talentpool',
}

const filters = useFilters(base, props.filters, ['search'], props.kind)
const filtered = computed(() => Object.values(filters).some((v) => v !== ''))
const clear = () => Object.keys(filters).forEach((k) => { filters[k] = '' })

const shown = ref(false)
const editing = ref(null)
const blank = { title: '', body: '', authority: '', memo_no: '', issued_on: '', published: true }
const form = useForm({ ...blank, attachment: null, remove_file: false })

const start = (row = null) => {
    editing.value = row
    form.clearErrors()
    Object.assign(form, Object.fromEntries(Object.entries(blank).map(([k, v]) => [k, row ? (row[k] ?? '') : v])), { attachment: null, remove_file: false })
    shown.value = true
}
const close = () => { shown.value = false }

const pick = (event) => {
    const file = event.target.files[0]
    event.target.value = ''
    if (!file) return
    if (!/\.(pdf|jpe?g|png|webp)$/i.test(file.name)) return toast('The document must be a PDF or a picture.', 'error')
    form.attachment = file
}

const save = () => {
    const url = editing.value ? route(`${base}.update`, [props.kind, editing.value.id]) : route(`${base}.store`, props.kind)
    form.post(url, { forceFormData: true, preserveScroll: true, preserveState: true, onSuccess: close })
}
const remove = (row) => window.confirm(`Delete "${row.title}"?`) && router.delete(route(`${base}.destroy`, [props.kind, row.id]), { preserveScroll: true })
const errors = computed(() => Object.values(form.errors))
const isPdf = (file) => !!file && /\.pdf$/i.test(file)
const date = (value) => new Date(`${value}T00:00:00`).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
</script>

<template>
    <Head :title="kinds[kind]" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <header class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 class="text-lg font-bold text-slate-900 dark:text-white">{{ menu }} Pages</h1>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Shown on the website under {{ menu }} → {{ kinds[kind] }}.</p>
                    </div>
                    <a :href="`/${kind}`" target="_blank" rel="noopener" :class="[button, 'inline-flex items-center']">View page</a>
                </header>

                <nav class="flex gap-2 overflow-x-auto pb-1 lg:flex-wrap" :aria-label="`${menu} pages`">
                    <Link v-for="(name, slug) in kinds" :key="slug" :href="route(base, slug)" :aria-current="slug === kind ? 'page' : undefined" class="shrink-0 rounded-full border px-4 py-2 text-sm font-semibold transition" :class="slug === kind ? 'border-brand-600 bg-brand-600 text-white' : 'border-slate-200 bg-white text-slate-600 hover:border-brand-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300'">{{ name }}</Link>
                </nav>
                <p v-if="automatic" class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200">
                    These pages fill themselves:
                    <template v-for="([name, place, href], i) in automatic" :key="name">{{ i ? ', ' : '' }}<b>{{ name }}</b> from <Link :href="href" class="font-semibold underline">{{ place }}</Link></template>.
                </p>

                <section :class="panel">
                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-[2fr_1fr_auto_auto]">
                        <label class="col-span-2 lg:col-span-1"><span :class="label">Search</span><input v-model="filters.search" type="search" maxlength="100" :placeholder="letters ? 'Name, issued by or memo no…' : 'Name or text…'" :class="field"></label>
                        <label class="col-span-2 lg:col-span-1"><span :class="label">Status</span>
                            <select v-model="filters.status" :class="field"><option value="">All</option><option value="live">On the website</option><option value="draft">Draft</option></select></label>
                        <div class="flex items-end"><button type="button" :class="[button, 'w-full whitespace-nowrap']" :disabled="!filtered" @click="clear">Clear filters</button></div>
                        <div class="flex items-end"><button type="button" :class="[primary, 'w-full whitespace-nowrap']" @click="start()">+ New document</button></div>
                    </div>
                </section>

                <div v-if="rows.data.length" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <article v-for="row in rows.data" :key="row.id" class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <a v-if="row.file" :href="`/storage/${row.file}`" target="_blank" rel="noopener" class="block aspect-[4/3] bg-slate-100 dark:bg-slate-800">
                            <span v-if="isPdf(row.file)" class="flex h-full items-center justify-center text-4xl" aria-label="PDF file">📄</span>
                            <img v-else :src="`/storage/${row.file}`" :alt="row.title" loading="lazy" decoding="async" class="h-full w-full object-cover object-top">
                        </a>
                        <span v-if="!row.file" class="flex aspect-[4/3] items-center justify-center bg-slate-100 text-4xl dark:bg-slate-800" aria-hidden="true">📝</span>
                        <div class="flex flex-1 flex-col p-3">
                            <span class="self-start rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.published ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'">{{ row.published ? 'On the website' : 'Draft' }}</span>
                            <h3 class="mt-2 line-clamp-2 break-words text-sm font-semibold text-slate-900 dark:text-white">{{ row.title }}</h3>
                            <p v-if="row.authority" class="mt-1 truncate text-xs text-slate-600 dark:text-slate-400">{{ row.authority }}</p>
                            <p v-if="row.issued_on" class="mt-1 text-xs text-slate-600 dark:text-slate-400">{{ date(row.issued_on) }}</p>
                            <div class="mt-auto grid grid-cols-2 gap-2 pt-3">
                                <button type="button" :class="button" @click="start(row)">Edit</button>
                                <button type="button" :class="[button, 'text-red-600 dark:text-red-400']" @click="remove(row)">Delete</button>
                            </div>
                        </div>
                    </article>
                </div>
                <p v-else :class="empty">{{ filtered ? 'Nothing matches these filters.' : 'Nothing here yet. Press “New document” to add the first one.' }}</p>

                <Pager :page="rows" />
            </div>
        </div>

        <div v-if="shown" class="fixed inset-0 z-[80] flex items-end justify-center bg-black/60 sm:items-center sm:p-4" role="dialog" aria-modal="true" @keydown.esc="close">
            <form class="flex max-h-[94dvh] w-full max-w-xl flex-col overflow-hidden rounded-t-2xl bg-white text-slate-800 shadow-2xl sm:rounded-2xl dark:bg-slate-900 dark:text-slate-200" @submit.prevent="save">
                <header class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                    <h2 class="font-semibold text-slate-900 dark:text-white">{{ editing ? 'Edit document' : 'New document' }}</h2>
                    <button type="button" class="h-8 w-8 rounded-lg text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="Close" @click="close">✕</button>
                </header>
                <div class="space-y-3 overflow-y-auto p-4 text-slate-800 dark:text-slate-200">
                    <ul v-if="errors.length" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"><li v-for="e in errors" :key="e">{{ e }}</li></ul>
                    <label class="block"><span :class="label">Name *</span><input v-model="form.title" type="text" maxlength="255" required :placeholder="kinds[kind]" :class="field"></label>
                    <label class="block"><span :class="label">Text</span><textarea v-model="form.body" :rows="letters ? 6 : 9" maxlength="20000" :placeholder="hints[kind] ?? 'Write it here, or add a file below'" class="w-full rounded-lg border-slate-300 bg-white text-sm focus:border-brand-600 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950" /><span class="mt-1 block text-xs text-slate-500 dark:text-slate-400">Bold: **like this**. Table: | between the columns, the first row is the heading.</span></label>
                    <label v-if="letters" class="block"><span :class="label">Issued by</span><input v-model="form.authority" type="text" maxlength="255" placeholder="Board of Intermediate and Secondary Education" :class="field"></label>
                    <div v-if="letters" class="grid gap-3 sm:grid-cols-2">
                        <label><span :class="label">Memo no</span><input v-model="form.memo_no" type="text" maxlength="120" :class="field"></label>
                        <label><span :class="label">Date of issue</span><input v-model="form.issued_on" type="date" :class="field"></label>
                    </div>
                    <div>
                        <span :class="label">File (PDF or picture, optional when the text is written)</span>
                        <label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 px-4 py-4 text-center text-sm dark:border-slate-700">
                            <span class="max-w-full break-all font-semibold">📎 {{ form.attachment?.name || (editing ? 'Choose another file to replace the current one' : 'Choose a file') }}</span>
                            <input type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" class="sr-only" @change="pick">
                        </label>
                    </div>
                    <label v-if="editing?.file && !form.attachment" class="flex items-center gap-2 text-sm"><input v-model="form.remove_file" type="checkbox" class="rounded"> Remove the current file</label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.published" type="checkbox" class="rounded"> Publish on the website (untick to keep it as a draft)</label>
                </div>
                <footer class="flex items-center justify-end gap-2 border-t border-slate-200 p-3 dark:border-slate-800">
                    <span v-if="form.progress" class="mr-auto text-sm text-slate-500">Uploading {{ form.progress.percentage }}%</span>
                    <button type="button" :class="button" @click="close">Cancel</button>
                    <button type="submit" :class="primary" :disabled="form.processing || !form.title.trim()">{{ form.processing ? 'Saving…' : 'Save' }}</button>
                </footer>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
