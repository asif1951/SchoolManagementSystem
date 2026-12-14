<script setup>
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, empty, field, label, panel, primary } from '@/lib/ui'
import { toast } from '@/toast'
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref } from 'vue'

const props = defineProps({ filters: Object, rows: Object, categories: Array, maxPhotos: Number, nextPosition: Number })

const filters = useFilters('website-management.campus-tour', props.filters)
const filtered = computed(() => Object.values(filters).some((v) => v !== ''))
const clear = () => Object.keys(filters).forEach((k) => { filters[k] = '' })

// ---- add and edit ---------------------------------------------------------
const shown = ref(false)
const editing = ref(null)
const form = useForm({ title: '', category: 'Campus', body: '', video: '', position: 1, published: true, keep: [], photos: [] })
const previews = ref([])
const dragging = ref(false)
const total = computed(() => form.keep.length + form.photos.length)

const forget = () => { previews.value.forEach((u) => URL.revokeObjectURL(u)); previews.value = [] }
const start = (row = null) => {
    editing.value = row
    forget()
    form.clearErrors()
    Object.assign(form, {
        title: row?.title ?? '', category: row?.category ?? (filters.category || 'Campus'), body: row?.body ?? '',
        video: row?.video ? `https://youtu.be/${row.video}` : '', position: row?.position ?? props.nextPosition,
        published: row?.published ?? true, keep: [...(row?.photos ?? [])], photos: [],
    })
    shown.value = true
}
const close = () => { shown.value = false; forget() }
onBeforeUnmount(forget)

const add = (list) => {
    const pictures = [...list].filter((f) => /^image\/(jpeg|png|webp)$/.test(f.type))
    if (pictures.length < list.length) toast('Only JPG, PNG or WEBP pictures can be added.', 'error')
    const room = props.maxPhotos - total.value
    if (pictures.length > room) toast(`At most ${props.maxPhotos} photos.`, 'error')
    for (const file of pictures.slice(0, Math.max(0, room))) {
        form.photos.push(file)
        previews.value.push(URL.createObjectURL(file))
    }
}
const pick = (event) => { add(event.target.files); event.target.value = '' }
const drop = (event) => { dragging.value = false; add(event.dataTransfer.files) }
const unpick = (i) => { URL.revokeObjectURL(previews.value[i]); previews.value.splice(i, 1); form.photos.splice(i, 1) }
const cover = (i) => { form.keep.unshift(...form.keep.splice(i, 1)) }

const save = () => {
    const url = editing.value ? route('website-management.campus-tour.update', editing.value.id) : route('website-management.campus-tour.store')
    form.post(url, { forceFormData: true, preserveScroll: true, preserveState: true, onSuccess: close })
}
const remove = (row) => window.confirm(`Delete "${row.title}"?`) && router.delete(route('website-management.campus-tour.destroy', row.id), { preserveScroll: true })
const errors = computed(() => Object.values(form.errors))
const area = 'w-full rounded-lg border-slate-300 bg-white text-sm focus:border-brand-600 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950'
</script>

<template>
    <Head title="Campus Tour" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <section :class="panel">
                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-[2fr_1fr_1fr_auto_auto]">
                        <label class="col-span-2 lg:col-span-1"><span :class="label">Search</span><input v-model="filters.search" type="search" maxlength="100" placeholder="Name or text…" :class="field"></label>
                        <label><span :class="label">Kind of place</span>
                            <select v-model="filters.category" :class="field"><option value="">All</option><option v-for="c in categories" :key="c" :value="c">{{ c }}</option></select></label>
                        <label><span :class="label">Status</span>
                            <select v-model="filters.status" :class="field"><option value="">All</option><option value="published">On the website</option><option value="draft">Hidden</option></select></label>
                        <div class="flex items-end"><button type="button" :class="[button, 'w-full whitespace-nowrap']" :disabled="!filtered" @click="clear">Clear filters</button></div>
                        <div class="flex items-end"><button type="button" :class="[primary, 'w-full whitespace-nowrap']" @click="start()">+ Add place</button></div>
                    </div>
                </section>

                <div v-if="rows.data.length" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                    <article v-for="row in rows.data" :key="row.id" class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <div class="relative aspect-[16/9] bg-slate-100 dark:bg-slate-800">
                            <img v-if="row.photos.length" :src="`/storage/${row.photos[0]}`" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
                            <span v-else class="flex h-full items-center justify-center text-4xl">🏫</span>
                            <span class="absolute left-2 top-2 rounded-full px-2.5 py-1 text-xs font-semibold" :class="row.published ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'">{{ row.published ? 'On the website' : 'Hidden' }}</span>
                            <span v-if="row.photos.length > 1" class="absolute right-2 top-2 rounded-full bg-black/70 px-2.5 py-1 text-xs font-semibold text-white">{{ row.photos.length }} photos</span>
                        </div>
                        <div class="flex flex-1 flex-col p-3">
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ row.category }} · order {{ row.position }}<span v-if="row.video"> · video</span></p>
                            <h3 class="mt-1 line-clamp-2 break-words text-sm font-semibold text-slate-900 dark:text-white">{{ row.title }}</h3>
                            <div class="mt-auto grid grid-cols-2 gap-2 pt-3">
                                <button type="button" :class="button" @click="start(row)">Edit</button>
                                <button type="button" :class="[button, 'text-red-600 dark:text-red-400']" @click="remove(row)">Delete</button>
                            </div>
                        </div>
                    </article>
                </div>
                <p v-else :class="empty">{{ filtered ? 'Nothing matches these filters.' : 'No place yet. Press “Add place” to make the first one.' }}</p>

                <Pager :page="rows" />
            </div>
        </div>

        <div v-if="shown" class="fixed inset-0 z-[80] flex items-end justify-center bg-black/60 sm:items-center sm:p-4" role="dialog" aria-modal="true" @keydown.esc="close">
            <form class="flex max-h-[94dvh] w-full max-w-2xl flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl dark:bg-slate-900" @submit.prevent="save">
                <header class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                    <h2 class="font-semibold text-slate-900 dark:text-white">{{ editing ? 'Edit place' : 'New place' }}</h2>
                    <button type="button" class="h-8 w-8 rounded-lg text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="Close" @click="close">✕</button>
                </header>
                <div class="space-y-3 overflow-y-auto p-4 text-slate-800 dark:text-slate-200">
                    <ul v-if="errors.length" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"><li v-for="e in errors" :key="e">{{ e }}</li></ul>
                    <label class="block"><span :class="label">Name of the place *</span><input v-model="form.title" type="text" maxlength="255" required placeholder="Science laboratory, Main building…" :class="field"></label>
                    <div class="grid grid-cols-2 gap-3">
                        <label><span :class="label">Kind of place *</span><select v-model="form.category" :class="field"><option v-for="c in categories" :key="c" :value="c">{{ c }}</option></select></label>
                        <label><span :class="label">Order (small comes first)</span><input v-model.number="form.position" type="number" min="0" max="65535" :class="field"></label>
                    </div>
                    <div>
                        <span :class="label">Photos ({{ total }} of {{ maxPhotos }}) — the first one is the cover</span>
                        <label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed px-4 py-6 text-center text-sm" :class="dragging ? 'border-brand-600 bg-brand-50 dark:bg-slate-800' : 'border-slate-300 dark:border-slate-700'"
                               @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="drop">
                            <span class="font-semibold">📷 Choose photos or drop them here</span>
                            <span class="mt-1 text-xs text-slate-500 dark:text-slate-400">Any size is fine: large photos are made small automatically.</span>
                            <input type="file" multiple accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pick">
                        </label>
                        <div v-if="total" class="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-4">
                            <div v-for="(p, i) in form.keep" :key="p" class="relative aspect-[4/3] overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700">
                                <img :src="`/storage/${p}`" alt="" class="h-full w-full object-cover">
                                <button type="button" class="absolute right-1 top-1 h-7 w-7 rounded-full bg-black/70 text-white" aria-label="Remove photo" @click="form.keep.splice(i, 1)">✕</button>
                                <span v-if="i === 0" class="absolute bottom-1 left-1 rounded bg-brand-700 px-1.5 py-0.5 text-[10px] font-bold text-white">Cover</span>
                                <button v-else type="button" class="absolute bottom-1 left-1 rounded bg-black/70 px-1.5 py-0.5 text-[10px] font-bold text-white" @click="cover(i)">Make cover</button>
                            </div>
                            <div v-for="(u, i) in previews" :key="u" class="relative aspect-[4/3] overflow-hidden rounded-lg border border-brand-600">
                                <img :src="u" alt="" class="h-full w-full object-cover">
                                <button type="button" class="absolute right-1 top-1 h-7 w-7 rounded-full bg-black/70 text-white" aria-label="Remove photo" @click="unpick(i)">✕</button>
                                <span class="absolute bottom-1 left-1 rounded bg-black/70 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ i === 0 && !form.keep.length ? 'Cover' : 'New' }}</span>
                            </div>
                        </div>
                    </div>
                    <label class="block"><span :class="label">About the place</span><textarea v-model="form.body" rows="4" maxlength="5000" placeholder="What is here and what students do…" :class="area" /></label>
                    <label class="block"><span :class="label">YouTube video (optional)</span><input v-model="form.video" type="text" maxlength="255" placeholder="https://youtu.be/…" :class="field"></label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.published" type="checkbox" class="rounded"> Show on the website</label>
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
