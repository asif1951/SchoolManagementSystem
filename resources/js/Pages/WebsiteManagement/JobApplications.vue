<script setup>
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, empty, field, label, panel, primary } from '@/lib/ui'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({ filters: Object, rows: Object, statuses: Array, jobs: Array })
const base = 'website-management.job-applications'

const filters = useFilters(base, props.filters)
const filtered = computed(() => Object.values(filters).some((v) => v !== ''))
const clear = () => Object.keys(filters).forEach((k) => { filters[k] = '' })

const names = { new: 'New', shortlisted: 'Shortlisted', interview: 'Interview', selected: 'Selected', rejected: 'Rejected' }
const colors = {
    new: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300',
    shortlisted: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    interview: 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-300',
    selected: 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200',
    rejected: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
}

const open = ref(null)
const form = useForm({ status: 'new', note: '' })
const start = (row) => {
    open.value = row
    form.clearErrors()
    Object.assign(form, { status: row.status, note: row.note ?? '' })
}
const close = () => { open.value = null }
const save = () => form.put(route(`${base}.review`, open.value.id), { preserveScroll: true, preserveState: true, onSuccess: close })
const remove = (row) => window.confirm(`Delete the application of "${row.name}"? The CV is deleted with it.`)
    && router.delete(route(`${base}.destroy`, row.id), { preserveScroll: true, preserveState: true, onSuccess: close })
const file = (row, kind) => route(`${base}.file`, { application: row.id, kind })
</script>

<template>
    <Head title="Job applications" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <header>
                    <h1 class="text-lg font-bold text-slate-900 dark:text-white">Job applications</h1>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Sent in from the website. CVs and photos are private: only people who manage the website can open them.</p>
                </header>

                <nav class="flex gap-1 border-b border-slate-200 dark:border-slate-800">
                    <Link :href="route('website-management.jobs')" class="px-4 py-2 text-sm font-semibold text-slate-500 hover:text-slate-900 dark:hover:text-white">Circulars</Link>
                    <span class="border-b-2 border-brand-600 px-4 py-2 text-sm font-semibold text-slate-900 dark:text-white">Applications</span>
                </nav>

                <section :class="panel">
                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-[2fr_1.5fr_1fr_auto]">
                        <label class="col-span-2 lg:col-span-1"><span :class="label">Search</span><input v-model="filters.search" type="search" maxlength="100" placeholder="Name, mobile, email or application no…" :class="field"></label>
                        <label class="col-span-2 lg:col-span-1"><span :class="label">Job</span>
                            <select v-model="filters.job" :class="field"><option value="">All jobs</option><option v-for="j in jobs" :key="j.id" :value="String(j.id)">{{ j.title }}</option></select></label>
                        <label><span :class="label">Status</span>
                            <select v-model="filters.status" :class="field"><option value="">All</option><option v-for="s in statuses" :key="s" :value="s">{{ names[s] }}</option></select></label>
                        <div class="flex items-end"><button type="button" :class="[button, 'w-full whitespace-nowrap']" :disabled="!filtered" @click="clear">Clear filters</button></div>
                    </div>
                </section>

                <div v-if="rows.data.length" class="space-y-2">
                    <article v-for="row in rows.data" :key="row.id" class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:flex-row sm:items-center dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex min-w-0 flex-1 items-center gap-3">
                            <img v-if="row.has_photo" :src="file(row, 'photo')" alt="" loading="lazy" decoding="async" class="h-12 w-12 shrink-0 rounded-full object-cover object-top">
                            <span v-else class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-slate-100 text-lg font-bold text-slate-500 dark:bg-slate-800">{{ row.name.charAt(0) }}</span>
                            <div class="min-w-0">
                                <p class="flex flex-wrap items-center gap-2"><span class="min-w-0 truncate text-sm font-semibold text-slate-900 dark:text-white">{{ row.name }}</span><span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="colors[row.status]">{{ names[row.status] }}</span></p>
                                <p class="mt-0.5 truncate text-xs text-slate-600 dark:text-slate-400">{{ row.job }} · {{ row.phone }}</p>
                                <p class="mt-0.5 text-[11px] text-slate-500">{{ row.no }} · {{ row.date }}</p>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2 sm:flex">
                            <a :href="file(row, 'cv')" :class="[button, 'inline-flex items-center justify-center']">Download CV</a>
                            <button type="button" :class="primary" @click="start(row)">View</button>
                        </div>
                    </article>
                </div>
                <p v-else :class="empty">{{ filtered ? 'Nothing matches these filters.' : 'No application yet. They appear here as people apply on the website.' }}</p>

                <Pager :page="rows" />
            </div>
        </div>

        <div v-if="open" class="fixed inset-0 z-[80] flex items-end justify-center bg-black/60 sm:items-center sm:p-4" role="dialog" aria-modal="true" @keydown.esc="close">
            <form class="flex max-h-[94dvh] w-full max-w-2xl flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl dark:bg-slate-900" @submit.prevent="save">
                <header class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                    <div class="min-w-0"><h2 class="truncate font-semibold text-slate-900 dark:text-white">{{ open.name }}</h2><p class="text-xs text-slate-500">{{ open.no }} · {{ open.date }}</p></div>
                    <button type="button" class="h-8 w-8 rounded-lg text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="Close" @click="close">✕</button>
                </header>
                <div class="space-y-4 overflow-y-auto p-4 text-slate-800 dark:text-slate-200">
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        <div class="sm:col-span-2"><dt :class="label">Applied for</dt><dd class="break-words">{{ open.job }}</dd></div>
                        <div><dt :class="label">Mobile</dt><dd><a :href="`tel:${open.phone}`" class="text-brand-600 hover:underline">{{ open.phone }}</a></dd></div>
                        <div v-if="open.email"><dt :class="label">Email</dt><dd class="break-all"><a :href="`mailto:${open.email}`" class="text-brand-600 hover:underline">{{ open.email }}</a></dd></div>
                        <div v-if="open.address" class="sm:col-span-2"><dt :class="label">Address</dt><dd class="break-words">{{ open.address }}</dd></div>
                        <div class="sm:col-span-2"><dt :class="label">Education</dt><dd class="whitespace-pre-line break-words">{{ open.education }}</dd></div>
                        <div v-if="open.experience" class="sm:col-span-2"><dt :class="label">Experience</dt><dd class="whitespace-pre-line break-words">{{ open.experience }}</dd></div>
                        <div v-if="open.message" class="sm:col-span-2"><dt :class="label">Message</dt><dd class="whitespace-pre-line break-words">{{ open.message }}</dd></div>
                    </dl>
                    <a :href="file(open, 'cv')" :class="[button, 'inline-flex items-center']">📄 Download CV</a>
                    <label class="block"><span :class="label">Status</span><select v-model="form.status" :class="field"><option v-for="s in statuses" :key="s" :value="s">{{ names[s] }}</option></select></label>
                    <label class="block"><span :class="label">Office note (the applicant never sees this)</span><textarea v-model="form.note" rows="3" maxlength="3000" class="w-full rounded-lg border-slate-300 bg-white text-sm focus:border-brand-600 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950" /></label>
                </div>
                <footer class="flex items-center gap-2 border-t border-slate-200 p-3 dark:border-slate-800">
                    <button type="button" :class="[button, 'mr-auto text-red-600 dark:text-red-400']" @click="remove(open)">Delete</button>
                    <button type="button" :class="button" @click="close">Cancel</button>
                    <button type="submit" :class="primary" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Save' }}</button>
                </footer>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
