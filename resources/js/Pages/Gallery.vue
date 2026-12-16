<script setup>
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, empty, field, label, panel, primary } from '@/lib/ui'
import { toast } from '@/toast'
import { Head, router } from '@inertiajs/vue3'
import axios from 'axios'
import { computed, onBeforeUnmount, ref } from 'vue'

const props = defineProps({ filters: Object, rows: Object, other: Object, albums: Array })

const filters = useFilters('galleries.index', props.filters)
// photos that are in no album are one more card, after the last album
const cards = computed(() => (props.other && props.rows.current_page === props.rows.last_page
    ? [...props.rows.data, { id: 0, title: 'Other photos', ...props.other }]
    : props.rows.data))

// ---- add and edit ---------------------------------------------------------
const shown = ref(false)
const editing = ref(null)
const name = ref('')
const kept = ref([])
const removed = ref([])
const picked = ref([])
const loading = ref(false)
const saving = ref(false)
const done = ref(0)
const error = ref('')
const dragging = ref(false)
const total = computed(() => kept.value.length + picked.value.length)
const loose = computed(() => editing.value?.id === 0)
const canSave = computed(() => !saving.value && !loading.value
    && (loose.value || name.value.trim())
    && (editing.value ? true : picked.value.length > 0))

const forget = () => { picked.value.forEach((p) => URL.revokeObjectURL(p.url)); picked.value = [] }
onBeforeUnmount(forget)

const start = async (row = null) => {
    forget()
    editing.value = row
    name.value = row && row.id ? row.title : ''
    kept.value = []
    removed.value = []
    error.value = ''
    shown.value = true
    if (!row) return
    loading.value = true
    try {
        kept.value = (await axios.get(route('galleries.albums.photos', row.id))).data.photos
    } catch {
        shown.value = false
        toast('The photos could not be loaded. Please try again.', 'error')
    } finally {
        loading.value = false
    }
}
const close = () => {
    if (saving.value) return
    shown.value = false
    forget()
}

const add = (list) => {
    if (saving.value) return
    const pictures = [...list].filter((f) => /^image\/(jpeg|png|webp)$/.test(f.type))
    if (pictures.length < list.length) toast('Only JPG, PNG or WEBP pictures can be added.', 'error')
    picked.value.push(...pictures.map((file) => ({ file, url: URL.createObjectURL(file) })))
}
const pick = (event) => { add(event.target.files); event.target.value = '' }
const drop = (event) => { dragging.value = false; add(event.dataTransfer.files) }
const unpick = (i) => { URL.revokeObjectURL(picked.value[i].url); picked.value.splice(i, 1) }
const drop_kept = (i) => { removed.value.push(kept.value.splice(i, 1)[0].id) }

const save = async () => {
    if (!canSave.value) return
    saving.value = true
    error.value = ''
    done.value = 0
    const album = loose.value ? '' : name.value.trim()
    try {
        const row = editing.value
        if (row && row.id && album !== row.title) {
            const taken = props.albums.some((n) => n !== row.title && n.toLowerCase() === album.toLowerCase())
            if (taken) throw new Error('There is already an album with this name.')
            await axios.put(route('galleries.albums.update', row.id), { name: album })
            row.title = album
        }
        if (removed.value.length) {
            await axios.delete(route('galleries.albums.photos.remove', row.id), { data: { ids: removed.value } })
            removed.value = []
        }
        // ten at a time: the server takes at most twenty files in one request
        while (picked.value.length) {
            const batch = picked.value.slice(0, 10)
            const data = new FormData()
            batch.forEach((p) => data.append('images[]', p.file))
            if (album) data.append('album', album)
            await axios.post(route('galleries.store'), data, { headers: { Accept: 'application/json' } })
            picked.value.splice(0, batch.length).forEach((p) => URL.revokeObjectURL(p.url))
            done.value += batch.length
        }
        saving.value = false
        close()
        toast('Saved.')
    } catch (e) {
        error.value = e.response?.data?.message || e.message || 'It could not be saved. Please try again.'
        saving.value = false
    }
    router.reload({ only: ['rows', 'other', 'albums'] })
}

const remove = (row) => window.confirm(`Delete the album "${row.title}" and its ${row.count} photos?`)
    && router.delete(route('galleries.albums.destroy', row.id), { preserveScroll: true })
</script>

<template>
    <Head title="Gallery" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <section :class="panel">
                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-[1fr_auto_auto]">
                        <label class="col-span-2 lg:col-span-1"><span :class="label">Search</span><input v-model="filters.search" type="search" maxlength="100" placeholder="Album name…" :class="field"></label>
                        <div class="flex items-end"><button type="button" :class="[button, 'w-full whitespace-nowrap']" :disabled="!filters.search" @click="filters.search = ''">Clear filter</button></div>
                        <div class="flex items-end"><button type="button" :class="[primary, 'w-full whitespace-nowrap']" @click="start()">+ Add album</button></div>
                    </div>
                </section>

                <div v-if="cards.length" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                    <article v-for="row in cards" :key="row.id" class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <div class="relative aspect-[16/9] bg-slate-100 dark:bg-slate-800">
                            <img v-if="row.image" :src="`/storage/${row.image}`" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
                            <span v-else class="flex h-full items-center justify-center text-4xl">🖼️</span>
                            <span class="absolute right-2 top-2 rounded-full bg-black/70 px-2.5 py-1 text-xs font-semibold text-white">{{ row.count }} {{ row.count === 1 ? 'photo' : 'photos' }}</span>
                        </div>
                        <div class="flex flex-1 flex-col p-3">
                            <h3 class="line-clamp-2 break-words text-sm font-semibold text-slate-900 dark:text-white">{{ row.title }}</h3>
                            <div class="mt-auto grid gap-2 pt-3" :class="row.id ? 'grid-cols-2' : ''">
                                <button type="button" :class="button" @click="start(row)">Edit</button>
                                <button v-if="row.id" type="button" :class="[button, 'text-red-600 dark:text-red-400']" @click="remove(row)">Delete</button>
                            </div>
                        </div>
                    </article>
                </div>
                <p v-else :class="empty">{{ filters.search ? 'No album matches this search.' : 'No album yet. Press “Add album” to make the first one.' }}</p>

                <Pager :page="rows" />
            </div>
        </div>

        <div v-if="shown" class="fixed inset-0 z-[80] flex items-end justify-center bg-black/60 sm:items-center sm:p-4" role="dialog" aria-modal="true" @keydown.esc="close">
            <form class="flex max-h-[94dvh] w-full max-w-2xl flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl dark:bg-slate-900" @submit.prevent="save">
                <header class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                    <h2 class="font-semibold text-slate-900 dark:text-white">{{ editing ? 'Edit album' : 'New album' }}</h2>
                    <button type="button" class="h-8 w-8 rounded-lg text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="Close" @click="close">✕</button>
                </header>
                <div class="space-y-3 overflow-y-auto p-4 text-slate-800 dark:text-slate-200">
                    <p v-if="error" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300">{{ error }}</p>
                    <label v-if="!loose" class="block"><span :class="label">Album name *</span><input v-model="name" type="text" maxlength="191" required placeholder="e.g. ICPC 2026, Sports Day, Science Fair" :disabled="saving" :class="field"></label>
                    <div>
                        <span :class="label">Photos ({{ total }})</span>
                        <label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed px-4 py-6 text-center text-sm" :class="dragging ? 'border-brand-600 bg-brand-50 dark:bg-slate-800' : 'border-slate-300 dark:border-slate-700'"
                               @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="drop">
                            <span class="font-semibold">📷 Choose photos or drop them here</span>
                            <span class="mt-1 text-xs text-slate-500 dark:text-slate-400">Choose as many as you like. Large photos are made small automatically.</span>
                            <input type="file" multiple accept="image/jpeg,image/png,image/webp" class="sr-only" :disabled="saving" @change="pick">
                        </label>
                        <p v-if="loading" class="mt-3 text-center text-sm text-slate-500">Loading photos…</p>
                        <div v-if="total" class="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-4">
                            <div v-for="(p, i) in picked" :key="p.url" class="relative aspect-[4/3] overflow-hidden rounded-lg border border-brand-600">
                                <img :src="p.url" alt="" class="h-full w-full object-cover">
                                <button type="button" class="absolute right-1 top-1 h-7 w-7 rounded-full bg-black/70 text-white" aria-label="Remove photo" :disabled="saving" @click="unpick(i)">✕</button>
                                <span class="absolute bottom-1 left-1 rounded bg-black/70 px-1.5 py-0.5 text-[10px] font-bold text-white">New</span>
                            </div>
                            <div v-for="(p, i) in kept" :key="p.id" class="relative aspect-[4/3] overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700">
                                <img :src="`/storage/${p.image}`" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
                                <button type="button" class="absolute right-1 top-1 h-7 w-7 rounded-full bg-black/70 text-white" aria-label="Remove photo" :disabled="saving" @click="drop_kept(i)">✕</button>
                            </div>
                        </div>
                        <p v-if="removed.length" class="mt-2 text-xs text-amber-700 dark:text-amber-300">{{ removed.length }} photo(s) will be deleted when you press Save.</p>
                    </div>
                </div>
                <footer class="flex items-center justify-end gap-2 border-t border-slate-200 p-3 dark:border-slate-800">
                    <span v-if="saving && picked.length" class="mr-auto text-sm text-slate-500">Uploading… {{ done }} of {{ done + picked.length }}</span>
                    <button type="button" :class="button" :disabled="saving" @click="close">Cancel</button>
                    <button type="submit" :class="primary" :disabled="!canSave">{{ saving ? 'Saving…' : 'Save' }}</button>
                </footer>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
