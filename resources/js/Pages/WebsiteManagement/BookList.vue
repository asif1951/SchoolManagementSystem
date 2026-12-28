<script setup>
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, empty, field, label, panel, primary } from '@/lib/ui'
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({ filters: Object, rows: Object, classNames: Array, years: Array, thisYear: String, maxRows: Number })

const filters = useFilters('website-management.book-list', props.filters)
const filtered = computed(() => Object.values(filters).some((v) => v !== ''))
const clear = () => Object.keys(filters).forEach((k) => { filters[k] = '' })

const shown = ref(false)
const editing = ref(null)
const book = (row = {}) => ({ title: row.title ?? '', subject: row.subject ?? '', author: row.author ?? '', publisher: row.publisher ?? '' })
const form = useForm({ academic_year: '', class_name: '', published: true, books: [book()] })

// a new list starts with the class and session being looked at
const start = (row = null) => {
    editing.value = row
    form.clearErrors()
    form.academic_year = row?.academic_year ?? (props.filters.year || props.thisYear)
    form.class_name = row?.class_name ?? props.filters.class
    form.published = row ? !!row.published : true
    form.books = row ? [book(row)] : [book(), book(), book()]
    shown.value = true
}
const close = () => { shown.value = false }
const written = computed(() => form.books.filter((b) => Object.values(b).some((v) => v.trim())))

const save = () => {
    const options = { preserveScroll: true, preserveState: true, onSuccess: close }
    if (editing.value) form.transform(({ books, ...d }) => ({ ...d, ...books[0] })).put(route('website-management.book-list.update', editing.value.id), options)
    else form.transform((d) => ({ ...d, books: written.value })).post(route('website-management.book-list.store'), options)
}
const remove = (row) => window.confirm(`Delete "${row.title}"?`) && router.delete(route('website-management.book-list.destroy', row.id), { preserveScroll: true })
const errors = computed(() => [...new Set(Object.values(form.errors))])
</script>

<template>
    <Head title="Book List" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <header class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 class="text-lg font-bold text-slate-900 dark:text-white">Book List</h1>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">The books of each class. Shown on the website under Academic → Book List.</p>
                    </div>
                    <a href="/book-list" target="_blank" rel="noopener" :class="[button, 'inline-flex items-center']">View page</a>
                </header>

                <section :class="panel">
                    <div class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-[2fr_1fr_1fr_1fr_auto_auto]">
                        <label class="col-span-2 md:col-span-4 xl:col-span-1"><span :class="label">Search</span><input v-model="filters.search" type="search" maxlength="100" placeholder="Book, subject, author or publisher…" :class="field"></label>
                        <label><span :class="label">Session</span><select v-model="filters.year" :class="field"><option value="">All</option><option v-for="y in years" :key="y">{{ y }}</option></select></label>
                        <label><span :class="label">Class</span><select v-model="filters.class" :class="field"><option value="">All</option><option v-for="c in classNames" :key="c">{{ c }}</option></select></label>
                        <label class="col-span-2 md:col-span-2 xl:col-span-1"><span :class="label">Status</span><select v-model="filters.status" :class="field"><option value="">All</option><option value="live">On the website</option><option value="draft">Draft</option></select></label>
                        <div class="flex items-end md:col-span-2 xl:col-span-1"><button type="button" :class="[button, 'w-full whitespace-nowrap']" :disabled="!filtered" @click="clear">Clear filters</button></div>
                        <div class="flex items-end md:col-span-2 xl:col-span-1"><button type="button" :class="[primary, 'w-full whitespace-nowrap']" @click="start()">+ Add books</button></div>
                    </div>
                </section>

                <section v-if="rows.data.length" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                        <li v-for="row in rows.data" :key="row.id" class="grid gap-x-4 gap-y-2 p-3 text-sm sm:px-4 md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_8rem_auto] md:items-center">
                            <div class="min-w-0">
                                <h3 class="break-words font-semibold text-slate-900 dark:text-white">{{ row.title }}</h3>
                                <p v-if="row.author || row.publisher" class="break-words text-xs text-slate-500 dark:text-slate-400">{{ [row.author, row.publisher].filter(Boolean).join(' · ') }}</p>
                            </div>
                            <p class="min-w-0 break-words text-slate-600 dark:text-slate-300">{{ row.class_name }} · {{ row.academic_year }}<span v-if="row.subject" class="block text-xs text-slate-500 dark:text-slate-400">{{ row.subject }}</span></p>
                            <span class="justify-self-start rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.published ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'">{{ row.published ? 'On the website' : 'Draft' }}</span>
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" :class="button" @click="start(row)">Edit</button>
                                <button type="button" :class="[button, 'text-red-600 dark:text-red-400']" @click="remove(row)">Delete</button>
                            </div>
                        </li>
                    </ul>
                </section>
                <p v-else :class="empty">{{ filtered ? 'Nothing matches these filters.' : 'Nothing here yet. Press “Add books” to write the list of a class.' }}</p>

                <Pager :page="rows" />
            </div>
        </div>

        <div v-if="shown" class="fixed inset-0 z-[80] flex items-end justify-center bg-black/60 sm:items-center sm:p-4" role="dialog" aria-modal="true" :aria-label="editing ? 'Edit book' : 'Add books'" @keydown.esc="close">
            <form class="flex max-h-[94dvh] w-full max-w-4xl flex-col overflow-hidden rounded-t-2xl bg-white text-slate-800 shadow-2xl sm:rounded-2xl dark:bg-slate-900 dark:text-slate-200" @submit.prevent="save">
                <header class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                    <h2 class="font-semibold text-slate-900 dark:text-white">{{ editing ? 'Edit book' : 'Add books' }}</h2>
                    <button type="button" class="h-8 w-8 rounded-lg text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="Close" @click="close">✕</button>
                </header>
                <div class="space-y-4 overflow-y-auto p-4 text-slate-800 dark:text-slate-200">
                    <ul v-if="errors.length" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"><li v-for="e in errors" :key="e">{{ e }}</li></ul>
                    <div class="grid grid-cols-2 gap-3">
                        <label><span :class="label">Class *</span><select v-model="form.class_name" required :class="field"><option value="" disabled>Choose…</option><option v-for="c in classNames" :key="c">{{ c }}</option></select></label>
                        <label><span :class="label">Session *</span><select v-model="form.academic_year" required :class="field"><option v-for="y in years" :key="y">{{ y }}</option></select></label>
                    </div>
                    <fieldset v-for="(b, i) in form.books" :key="i" class="grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1.2fr_1.2fr] dark:border-slate-700">
                        <label><span :class="label">Book {{ editing ? '' : i + 1 }} *</span><input v-model="b.title" type="text" maxlength="255" :class="field"></label>
                        <label><span :class="label">Subject</span><input v-model="b.subject" type="text" maxlength="120" :class="field"></label>
                        <label><span :class="label">Author</span><input v-model="b.author" type="text" maxlength="255" :class="field"></label>
                        <label><span :class="label">Publisher</span><input v-model="b.publisher" type="text" maxlength="255" placeholder="NCTB" :class="field"></label>
                    </fieldset>
                    <button v-if="!editing && form.books.length < maxRows" type="button" :class="button" @click="form.books.push(book())">+ One more book</button>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.published" type="checkbox" class="rounded"> Publish on the website (untick to keep as a draft)</label>
                </div>
                <footer class="flex items-center justify-end gap-2 border-t border-slate-200 p-3 dark:border-slate-800">
                    <button type="button" :class="button" @click="close">Cancel</button>
                    <button type="submit" :class="primary" :disabled="form.processing || !written.length || !form.class_name">{{ form.processing ? 'Saving…' : 'Save' }}</button>
                </footer>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
