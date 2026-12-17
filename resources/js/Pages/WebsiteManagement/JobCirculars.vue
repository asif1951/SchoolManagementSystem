<script setup>
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, empty, field, label, panel, primary } from '@/lib/ui'
import { toast } from '@/toast'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({ filters: Object, rows: Object, types: Array, genders: Array, today: String, newApplications: Number })
const base = 'website-management.jobs'

const filters = useFilters(base, props.filters)
const filtered = computed(() => Object.values(filters).some((v) => v !== ''))
const clear = () => Object.keys(filters).forEach((k) => { filters[k] = '' })

const shown = ref(false)
const editing = ref(null)
const blank = {
    title: '', department: '', job_type: props.types[0], vacancy: '', gender: props.genders[0], age_limit: '', experience: '', salary: '', location: '', fee: '',
    interview: '', education: '', responsibilities: '', requirements: '', how_to_apply: '', deadline: '', online_apply: true, published: true,
}
const form = useForm({ ...blank, remove_file: false, attachment: null })

const start = (row = null) => {
    editing.value = row
    form.clearErrors()
    const values = Object.fromEntries(Object.entries(blank).map(([k, v]) => [k, row ? (row[k] ?? '') : v]))
    Object.assign(form, values, { remove_file: false, attachment: null })
    shown.value = true
}
const close = () => { shown.value = false }

const pick = (event) => {
    const file = event.target.files[0]
    event.target.value = ''
    if (!file) return
    if (!/\.(pdf|jpe?g|png|webp)$/i.test(file.name)) return toast('The circular file must be a PDF or a picture.', 'error')
    form.attachment = file
    form.remove_file = false
}
const unpick = () => { form.attachment = null; form.remove_file = true }
const fileName = computed(() => form.attachment?.name || (editing.value?.file && !form.remove_file ? 'Current circular file' : null))

const save = () => {
    const url = editing.value ? route(`${base}.update`, editing.value.id) : route(`${base}.store`)
    form.post(url, { forceFormData: true, preserveScroll: true, preserveState: true, onSuccess: close })
}
const remove = (row) => window.confirm(`Delete "${row.title}"?`) && router.delete(route(`${base}.destroy`, row.id), { preserveScroll: true })
const errors = computed(() => Object.values(form.errors))

const state = (row) => !row.published
    ? ['Draft', 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300']
    : row.deadline < props.today
        ? ['Last date over', 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300']
        : ['On the website', 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200']
const date = (value) => new Date(`${value}T00:00:00`).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
const area = 'w-full rounded-lg border-slate-300 bg-white text-sm focus:border-brand-600 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950'
</script>

<template>
    <Head title="Job Circular" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <header class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 class="text-lg font-bold text-slate-900 dark:text-white">Job Circular</h1>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Shown on the website under Others → Job Circular, until the last date to apply is over.</p>
                    </div>
                    <a href="/jobs" target="_blank" rel="noopener" :class="[button, 'inline-flex items-center']">View page</a>
                </header>

                <nav class="flex gap-1 border-b border-slate-200 dark:border-slate-800">
                    <span class="border-b-2 border-brand-600 px-4 py-2 text-sm font-semibold text-slate-900 dark:text-white">Circulars</span>
                    <Link :href="route('website-management.job-applications')" class="px-4 py-2 text-sm font-semibold text-slate-500 hover:text-slate-900 dark:hover:text-white">
                        Applications <span v-if="newApplications" class="ml-1 rounded-full bg-red-600 px-2 py-0.5 text-[11px] text-white">{{ newApplications }} new</span>
                    </Link>
                </nav>

                <section :class="panel">
                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-[2fr_1fr_1fr_auto_auto]">
                        <label class="col-span-2 lg:col-span-1"><span :class="label">Search</span><input v-model="filters.search" type="search" maxlength="100" placeholder="Post or department…" :class="field"></label>
                        <label><span :class="label">Job type</span>
                            <select v-model="filters.type" :class="field"><option value="">All</option><option v-for="c in types" :key="c" :value="c">{{ c }}</option></select></label>
                        <label><span :class="label">Status</span>
                            <select v-model="filters.status" :class="field"><option value="">All</option><option value="live">On the website</option><option value="draft">Draft</option><option value="expired">Last date over</option></select></label>
                        <div class="flex items-end"><button type="button" :class="[button, 'w-full whitespace-nowrap']" :disabled="!filtered" @click="clear">Clear filters</button></div>
                        <div class="flex items-end"><button type="button" :class="[primary, 'w-full whitespace-nowrap']" @click="start()">+ New circular</button></div>
                    </div>
                </section>

                <div v-if="rows.data.length" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <article v-for="row in rows.data" :key="row.id" class="flex min-w-0 flex-col rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex items-center justify-between gap-2">
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="state(row)[1]">{{ state(row)[0] }}</span>
                            <span class="text-xs text-slate-500 dark:text-slate-400">{{ row.job_type }}</span>
                        </div>
                        <h3 class="mt-3 line-clamp-2 break-words text-sm font-semibold text-slate-900 dark:text-white">{{ row.title }}</h3>
                        <p v-if="row.department" class="mt-1 truncate text-xs text-slate-600 dark:text-slate-400">{{ row.department }}</p>
                        <p class="mt-2 text-xs text-slate-600 dark:text-slate-400">Last date: {{ date(row.deadline) }}<template v-if="row.vacancy"> · Vacancy: {{ row.vacancy }}</template></p>
                        <Link :href="route('website-management.job-applications', { job: row.id })" class="mt-2 text-xs font-semibold text-brand-600 hover:underline">{{ row.applications_count }} {{ row.applications_count === 1 ? 'application' : 'applications' }} →</Link>
                        <div class="mt-auto grid grid-cols-2 gap-2 pt-3">
                            <button type="button" :class="button" @click="start(row)">Edit</button>
                            <button type="button" :class="[button, 'text-red-600 dark:text-red-400']" @click="remove(row)">Delete</button>
                        </div>
                    </article>
                </div>
                <p v-else :class="empty">{{ filtered ? 'Nothing matches these filters.' : 'No circular yet. Press “New circular” to add the first one.' }}</p>

                <Pager :page="rows" />
            </div>
        </div>

        <div v-if="shown" class="fixed inset-0 z-[80] flex items-end justify-center bg-black/60 sm:items-center sm:p-4" role="dialog" aria-modal="true" @keydown.esc="close">
            <form class="flex max-h-[94dvh] w-full max-w-3xl flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl dark:bg-slate-900" @submit.prevent="save">
                <header class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                    <h2 class="font-semibold text-slate-900 dark:text-white">{{ editing ? 'Edit circular' : 'New circular' }}</h2>
                    <button type="button" class="h-8 w-8 rounded-lg text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="Close" @click="close">✕</button>
                </header>
                <div class="space-y-3 overflow-y-auto p-4 text-slate-800 dark:text-slate-200">
                    <ul v-if="errors.length" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"><li v-for="e in errors" :key="e">{{ e }}</li></ul>
                    <label class="block"><span :class="label">Post *</span><input v-model="form.title" type="text" maxlength="255" required placeholder="Assistant Teacher (English)" :class="field"></label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label><span :class="label">Department</span><input v-model="form.department" type="text" maxlength="255" placeholder="Secondary section" :class="field"></label>
                        <label><span :class="label">Last date to apply *</span><input v-model="form.deadline" type="date" required :class="field"></label>
                        <label><span :class="label">Job type *</span><select v-model="form.job_type" :class="field"><option v-for="c in types" :key="c" :value="c">{{ c }}</option></select></label>
                        <label><span :class="label">Vacancy</span><input v-model="form.vacancy" type="number" min="1" max="65535" placeholder="2" :class="field"></label>
                        <label><span :class="label">Gender *</span><select v-model="form.gender" :class="field"><option v-for="c in genders" :key="c" :value="c">{{ c }}</option></select></label>
                        <label><span :class="label">Age limit</span><input v-model="form.age_limit" type="text" maxlength="100" placeholder="22–35 years" :class="field"></label>
                        <label><span :class="label">Experience</span><input v-model="form.experience" type="text" maxlength="255" placeholder="2 years, or fresher" :class="field"></label>
                        <label><span :class="label">Salary</span><input v-model="form.salary" type="text" maxlength="255" placeholder="18,000–25,000 tk or Negotiable" :class="field"></label>
                        <label><span :class="label">Location</span><input v-model="form.location" type="text" maxlength="255" placeholder="School campus" :class="field"></label>
                        <label><span :class="label">Application fee</span><input v-model="form.fee" type="text" maxlength="100" placeholder="Leave empty if free" :class="field"></label>
                        <label class="sm:col-span-2"><span :class="label">Interview</span><input v-model="form.interview" type="text" maxlength="255" placeholder="20 January 2027, 10:00 AM" :class="field"></label>
                    </div>
                    <label class="block"><span :class="label">Education</span><textarea v-model="form.education" rows="3" maxlength="5000" placeholder="Honours or Masters in English…" :class="area" /></label>
                    <label class="block"><span :class="label">Responsibilities</span><textarea v-model="form.responsibilities" rows="4" maxlength="5000" placeholder="One per line" :class="area" /></label>
                    <label class="block"><span :class="label">Requirements and documents</span><textarea v-model="form.requirements" rows="4" maxlength="5000" placeholder="CV, photo, NID copy, certificates… one per line" :class="area" /></label>
                    <label class="block"><span :class="label">How to apply</span><textarea v-model="form.how_to_apply" rows="3" maxlength="5000" placeholder="Apply online with the form, or send your CV to the school office…" :class="area" /></label>
                    <div>
                        <span :class="label">Signed circular (PDF or picture, optional)</span>
                        <div v-if="fileName" class="mb-2 flex items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-700">
                            <span class="min-w-0 truncate">📎 {{ fileName }}</span>
                            <button type="button" class="shrink-0 text-red-600 dark:text-red-400" @click="unpick">Remove</button>
                        </div>
                        <label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 px-4 py-4 text-center text-sm dark:border-slate-700">
                            <span class="font-semibold">📎 {{ fileName ? 'Choose another file' : 'Choose a file' }}</span>
                            <input type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" class="sr-only" @change="pick">
                        </label>
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.online_apply" type="checkbox" class="rounded"> Take applications online (shows the apply form)</label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.published" type="checkbox" class="rounded"> Publish on the website (untick to keep it as a draft)</label>
                </div>
                <footer class="flex items-center justify-end gap-2 border-t border-slate-200 p-3 dark:border-slate-800">
                    <span v-if="form.progress" class="mr-auto text-sm text-slate-500">Uploading {{ form.progress.percentage }}%</span>
                    <button type="button" :class="button" @click="close">Cancel</button>
                    <button type="submit" :class="primary" :disabled="form.processing || !form.title.trim() || !form.deadline">{{ form.processing ? 'Saving…' : 'Save' }}</button>
                </footer>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
