<script setup>
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, empty, field, label, panel, primary } from '@/lib/ui'
import { toast } from '@/toast'
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref } from 'vue'

// the office's screen for a list of people: founders and donors, and the governing body
const props = defineProps({ list: Object, filters: Object, rows: Object, categories: Array, nextPosition: Number })
const base = `website-management.${props.list.route}`

const filters = useFilters(base, props.filters)
const filtered = computed(() => Object.values(filters).some((v) => v !== ''))
const clear = () => Object.keys(filters).forEach((k) => { filters[k] = '' })

const shown = ref(false)
const editing = ref(null)
const form = useForm({ name: '', category: props.categories[0], designation: '', contribution: '', since: '', body: '', position: 1, published: true, remove_photo: false, photo: null })
const preview = ref(null)
const picture = computed(() => preview.value || (editing.value?.photo && !form.remove_photo ? `/storage/${editing.value.photo}` : null))

const forget = () => { if (preview.value) URL.revokeObjectURL(preview.value); preview.value = null }
const start = (row = null) => {
    editing.value = row
    forget()
    form.clearErrors()
    Object.assign(form, {
        name: row?.name ?? '', category: row?.category ?? (filters.category || props.categories[0]), designation: row?.designation ?? '',
        contribution: row?.contribution ?? '', since: row?.since ?? '', body: row?.body ?? '',
        position: row?.position ?? props.nextPosition, published: row?.published ?? true, remove_photo: false, photo: null,
    })
    shown.value = true
}
const close = () => { shown.value = false; forget() }
onBeforeUnmount(forget)

const pick = (event) => {
    const file = event.target.files[0]
    event.target.value = ''
    if (!file) return
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return toast('Only JPG, PNG or WEBP pictures can be added.', 'error')
    forget()
    form.photo = file
    form.remove_photo = false
    preview.value = URL.createObjectURL(file)
}
const unpick = () => { forget(); form.photo = null; form.remove_photo = true }

const save = () => {
    const url = editing.value ? route(`${base}.update`, editing.value.id) : route(`${base}.store`)
    form.post(url, { forceFormData: true, preserveScroll: true, preserveState: true, onSuccess: close })
}
const remove = (row) => window.confirm(`Delete "${row.name}"?`) && router.delete(route(`${base}.destroy`, row.id), { preserveScroll: true })
const errors = computed(() => Object.values(form.errors))
const area = 'w-full rounded-lg border-slate-300 bg-white text-sm focus:border-brand-600 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950'
</script>

<template>
    <Head :title="list.title" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <header class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 class="text-lg font-bold text-slate-900 dark:text-white">{{ list.title }}</h1>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Shown on the website under About → {{ list.title }}.</p>
                    </div>
                    <a :href="list.url" target="_blank" rel="noopener" :class="[button, 'inline-flex items-center']">View page</a>
                </header>

                <section :class="panel">
                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-[2fr_1fr_1fr_auto_auto]">
                        <label class="col-span-2 lg:col-span-1"><span :class="label">Search</span><input v-model="filters.search" type="search" maxlength="100" placeholder="Name, designation or contribution…" :class="field"></label>
                        <label><span :class="label">{{ list.kindLabel }}</span>
                            <select v-model="filters.category" :class="field"><option value="">All</option><option v-for="c in categories" :key="c" :value="c">{{ c }}</option></select></label>
                        <label><span :class="label">Status</span>
                            <select v-model="filters.status" :class="field"><option value="">All</option><option value="published">On the website</option><option value="draft">Hidden</option></select></label>
                        <div class="flex items-end"><button type="button" :class="[button, 'w-full whitespace-nowrap']" :disabled="!filtered" @click="clear">Clear filters</button></div>
                        <div class="flex items-end"><button type="button" :class="[primary, 'w-full whitespace-nowrap']" @click="start()">+ Add person</button></div>
                    </div>
                </section>

                <div v-if="rows.data.length" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                    <article v-for="row in rows.data" :key="row.id" class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <div class="relative aspect-[4/3] bg-slate-100 dark:bg-slate-800">
                            <img v-if="row.photo" :src="`/storage/${row.photo}`" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover object-top">
                            <span v-else class="flex h-full items-center justify-center text-4xl">👤</span>
                            <span class="absolute left-2 top-2 rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.published ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'">{{ row.published ? 'On the website' : 'Hidden' }}</span>
                        </div>
                        <div class="flex flex-1 flex-col p-3">
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ row.category }} · order {{ row.position }}</p>
                            <h3 class="mt-1 line-clamp-2 break-words text-sm font-semibold text-slate-900 dark:text-white">{{ row.name }}</h3>
                            <p v-if="row.designation" class="mt-1 line-clamp-2 break-words text-xs text-slate-600 dark:text-slate-400">{{ row.designation }}</p>
                            <div class="mt-auto grid grid-cols-2 gap-2 pt-3">
                                <button type="button" :class="button" @click="start(row)">Edit</button>
                                <button type="button" :class="[button, 'text-red-600 dark:text-red-400']" @click="remove(row)">Delete</button>
                            </div>
                        </div>
                    </article>
                </div>
                <p v-else :class="empty">{{ filtered ? 'Nothing matches these filters.' : 'Nobody yet. Press “Add person” to add the first one.' }}</p>

                <Pager :page="rows" />
            </div>
        </div>

        <div v-if="shown" class="fixed inset-0 z-[80] flex items-end justify-center bg-black/60 sm:items-center sm:p-4" role="dialog" aria-modal="true" @keydown.esc="close">
            <form class="flex max-h-[94dvh] w-full max-w-2xl flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl dark:bg-slate-900" @submit.prevent="save">
                <header class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                    <h2 class="font-semibold text-slate-900 dark:text-white">{{ editing ? 'Edit person' : 'New person' }}</h2>
                    <button type="button" class="h-8 w-8 rounded-lg text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="Close" @click="close">✕</button>
                </header>
                <div class="space-y-3 overflow-y-auto p-4 text-slate-800 dark:text-slate-200">
                    <ul v-if="errors.length" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"><li v-for="e in errors" :key="e">{{ e }}</li></ul>
                    <label class="block"><span :class="label">Name *</span><input v-model="form.name" type="text" maxlength="255" required placeholder="Full name" :class="field"></label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label><span :class="label">{{ list.kindLabel }} *</span><select v-model="form.category" :class="field"><option v-for="c in categories" :key="c" :value="c">{{ c }}</option></select></label>
                        <label><span :class="label">Designation (optional)</span><input v-model="form.designation" type="text" maxlength="255" :placeholder="list.designationPlaceholder" :class="field"></label>
                        <label v-if="list.contribution"><span :class="label">Contribution (optional)</span><input v-model="form.contribution" type="text" maxlength="255" placeholder="2 acres of land, School building…" :class="field"></label>
                        <label><span :class="label">{{ list.sinceLabel }}</span><input v-model="form.since" type="text" maxlength="50" :placeholder="list.sincePlaceholder" :class="field"></label>
                    </div>
                    <div>
                        <span :class="label">Photo (optional)</span>
                        <div v-if="picture" class="relative aspect-square w-40 overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700">
                            <img :src="picture" alt="" class="h-full w-full object-cover object-top">
                            <button type="button" class="absolute right-1 top-1 h-8 w-8 rounded-full bg-black/70 text-white" aria-label="Remove photo" @click="unpick">✕</button>
                        </div>
                        <label class="mt-2 flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 px-4 py-5 text-center text-sm dark:border-slate-700">
                            <span class="font-semibold">📷 {{ picture ? 'Choose another photo' : 'Choose a photo' }}</span>
                            <span class="mt-1 text-xs text-slate-500 dark:text-slate-400">Any size is fine: large photos are made small automatically.</span>
                            <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pick">
                        </label>
                    </div>
                    <label class="block"><span :class="label">About the person (optional)</span><textarea v-model="form.body" rows="5" maxlength="5000" placeholder="A short biography, or how they helped the school…" :class="area" /></label>
                    <label class="block sm:max-w-[14rem]"><span :class="label">Order (small comes first)</span><input v-model.number="form.position" type="number" min="0" max="65535" :class="field"></label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.published" type="checkbox" class="rounded"> Show on the website</label>
                </div>
                <footer class="flex items-center justify-end gap-2 border-t border-slate-200 p-3 dark:border-slate-800">
                    <span v-if="form.progress" class="mr-auto text-sm text-slate-500">Uploading {{ form.progress.percentage }}%</span>
                    <button type="button" :class="button" @click="close">Cancel</button>
                    <button type="submit" :class="primary" :disabled="form.processing || !form.name.trim()">{{ form.processing ? 'Saving…' : 'Save' }}</button>
                </footer>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
