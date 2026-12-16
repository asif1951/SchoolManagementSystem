<script setup>
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, empty, field, label, panel, primary } from '@/lib/ui'
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref } from 'vue'

const props = defineProps({
    events: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    mode: { type: String, default: 'posts' },
})

const isUpcoming = computed(() => props.mode === 'upcoming')
const heading = computed(() => (isUpcoming.value ? 'Upcoming Events' : 'News & Events'))
const KINDS = {
    news:     { label: 'News',           hint: 'News shows on the home page and in News & Events', cls: 'bg-sky-100 text-sky-800 dark:bg-sky-900 dark:text-sky-200' },
    event:    { label: 'Event',          hint: 'An event that was held shows in News & Events', cls: 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' },
    upcoming: { label: 'Upcoming Event', hint: 'Shows in Upcoming Events, and moves to News & Events after its day', cls: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' },
}
const badge = (event) => {
    if (event.status === 'cancelled') return { label: 'Cancelled (not on website)', cls: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300' }
    if (event.kind === 'upcoming' && !isUpcoming.value) return KINDS.event
    return KINDS[event.kind] ?? KINDS.event
}

// ---- the list: search and kind are asked of the server ---------------------
const filters = useFilters(
    isUpcoming.value ? 'website-management.upcoming-events' : 'website-management.events',
    { search: props.filters.search ?? '', type: props.filters.type ?? 'all' },
)
const filtered = computed(() => filters.search !== '' || filters.type !== 'all')
const clear = () => Object.assign(filters, { search: '', type: 'all' })

// ---- add and edit ----------------------------------------------------------
const shown = ref(false)
const editing = ref(null)
const form = useForm({ kind: 'event', title: '', event_date: '', event_time: '', location: '', description: '', event_image: null })
const preview = ref(null)
const dragging = ref(false)
const noun = computed(() => KINDS[form.kind]?.label ?? 'Event')
const picture = computed(() => preview.value ?? (editing.value?.event_image ? `/storage/${editing.value.event_image}` : null))

const today = () => {
    const d = new Date()
    return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10)
}

const forget = () => {
    if (preview.value) URL.revokeObjectURL(preview.value)
    preview.value = null
    form.event_image = null
}
const start = (kind, row = null) => {
    editing.value = row
    forget()
    form.clearErrors()
    Object.assign(form, {
        kind,
        title: row?.title ?? '',
        event_date: row ? String(row.event_date ?? '').substring(0, 10) : (kind === 'upcoming' ? '' : today()),
        event_time: row?.event_time ? String(row.event_time).substring(0, 5) : '',
        location: row?.location ?? '',
        description: row?.description ?? '',
    })
    shown.value = true
}
// an upcoming event whose day is over is edited as an event
const edit = (row) => start(row.kind === 'upcoming' && !isUpcoming.value ? 'event' : row.kind, row)
const close = () => { shown.value = false; forget() }
onBeforeUnmount(forget)

const take = (file) => {
    if (!file) return
    forget()
    form.event_image = file
    preview.value = URL.createObjectURL(file)
}
const pick = (e) => { take(e.target.files?.[0]); e.target.value = '' }
const drop = (e) => { dragging.value = false; take(e.dataTransfer?.files?.[0]) }

const save = () => {
    const url = editing.value ? route('website-management.events.update', editing.value.id) : route('website-management.events.store')
    form.post(url, { forceFormData: true, preserveScroll: true, preserveState: true, onSuccess: close })
}
const remove = (row) => window.confirm(`Delete "${row.title}"?`) && router.delete(route('website-management.events.destroy', row.id), { preserveScroll: true })
const errors = computed(() => Object.values(form.errors))

const date = (d) => (d ? new Date(d).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) : '—')
const time = (value) => {
    if (!value) return ''
    const [h, m] = String(value).split(':')
    return `${h % 12 || 12}:${m} ${h >= 12 ? 'PM' : 'AM'}`
}
const area = 'w-full rounded-lg border-slate-300 bg-white text-sm focus:border-brand-600 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950'
</script>

<template>
    <Head :title="heading" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <section :class="panel">
                    <div class="grid grid-cols-2 gap-3" :class="isUpcoming ? 'lg:grid-cols-[1fr_auto_auto]' : 'lg:grid-cols-[2fr_1fr_auto_auto_auto]'">
                        <label class="col-span-2 lg:col-span-1"><span :class="label">Search</span><input v-model="filters.search" type="search" maxlength="100" placeholder="Title or location…" :class="field"></label>
                        <label v-if="!isUpcoming" class="col-span-2 lg:col-span-1"><span :class="label">Kind</span>
                            <select v-model="filters.type" :class="field"><option value="all">All</option><option value="news">News</option><option value="event">Events</option></select></label>
                        <div class="flex items-end" :class="{ 'col-span-2 lg:col-span-1': !isUpcoming }"><button type="button" :class="[button, 'w-full whitespace-nowrap']" :disabled="!filtered" @click="clear">Clear filters</button></div>
                        <div v-for="kind in isUpcoming ? ['upcoming'] : ['news', 'event']" :key="kind" class="flex items-end">
                            <button type="button" :class="[primary, 'w-full whitespace-nowrap']" @click="start(kind)">+ Add {{ KINDS[kind].label }}</button>
                        </div>
                    </div>
                </section>

                <div v-if="events.data.length" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                    <article v-for="row in events.data" :key="row.id" class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <div class="relative aspect-[16/9] bg-slate-100 dark:bg-slate-800">
                            <img v-if="row.event_image" :src="`/storage/${row.event_image}`" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
                            <span v-else class="flex h-full items-center justify-center text-4xl">{{ row.kind === 'news' ? '📰' : '📅' }}</span>
                            <span class="absolute left-2 top-2 rounded-full px-2.5 py-1 text-xs font-semibold" :class="badge(row).cls">{{ badge(row).label }}</span>
                        </div>
                        <div class="flex flex-1 flex-col p-3">
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ [date(row.event_date), time(row.event_time), row.location].filter(Boolean).join(' · ') }}</p>
                            <h3 class="mt-1 line-clamp-2 break-words text-sm font-semibold text-slate-900 dark:text-white">{{ row.title }}</h3>
                            <p v-if="row.description" class="mt-1 line-clamp-2 break-words text-xs text-slate-500 dark:text-slate-400">{{ row.description }}</p>
                            <div class="mt-auto grid grid-cols-2 gap-2 pt-3">
                                <button type="button" :class="button" @click="edit(row)">Edit</button>
                                <button type="button" :class="[button, 'text-red-600 dark:text-red-400']" @click="remove(row)">Delete</button>
                            </div>
                        </div>
                    </article>
                </div>
                <p v-else :class="empty">{{ filtered ? 'Nothing matches these filters.' : isUpcoming ? 'No upcoming event. Press “Add Upcoming Event” to make the first one.' : 'Nothing here yet. Add news, or an event that has been held.' }}</p>

                <Pager :page="events" />
            </div>
        </div>

        <div v-if="shown" class="fixed inset-0 z-[80] flex items-end justify-center bg-black/60 sm:items-center sm:p-4" role="dialog" aria-modal="true" @keydown.esc="close">
            <form class="flex max-h-[94dvh] w-full max-w-2xl flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl dark:bg-slate-900" @submit.prevent="save">
                <header class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                    <div>
                        <h2 class="font-semibold text-slate-900 dark:text-white">{{ editing ? 'Edit' : 'New' }} {{ noun }}</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ KINDS[form.kind]?.hint }}</p>
                    </div>
                    <button type="button" class="h-8 w-8 rounded-lg text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="Close" @click="close">✕</button>
                </header>
                <div class="space-y-3 overflow-y-auto p-4 text-slate-800 dark:text-slate-200">
                    <ul v-if="errors.length" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"><li v-for="e in errors" :key="e">{{ e }}</li></ul>
                    <label class="block"><span :class="label">Title *</span><input v-model="form.title" type="text" maxlength="255" required placeholder="Annual Sports Day…" :class="field"></label>
                    <div class="grid gap-3" :class="form.kind === 'news' ? '' : 'grid-cols-2'">
                        <label><span :class="label">{{ form.kind === 'news' ? 'Date' : 'Event date' }} *</span>
                            <input v-model="form.event_date" type="date" required :min="form.kind === 'upcoming' ? today() : null" :max="form.kind === 'upcoming' ? null : today()" :class="field"></label>
                        <label v-if="form.kind !== 'news'"><span :class="label">Time</span><input v-model="form.event_time" type="time" :class="field"></label>
                    </div>
                    <label v-if="form.kind !== 'news'" class="block"><span :class="label">Location</span><input v-model="form.location" type="text" maxlength="255" placeholder="School main ground…" :class="field"></label>
                    <label class="block"><span :class="label">Details</span><textarea v-model="form.description" rows="4" maxlength="5000" placeholder="Write the details…" :class="area" /></label>
                    <div>
                        <span :class="label">Photo</span>
                        <label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed px-4 py-6 text-center text-sm" :class="dragging ? 'border-brand-600 bg-brand-50 dark:bg-slate-800' : 'border-slate-300 dark:border-slate-700'"
                               @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="drop">
                            <img v-if="picture" :src="picture" alt="" class="mb-2 max-h-48 w-full rounded-lg object-contain">
                            <span class="font-semibold">📷 {{ picture ? 'Choose another photo' : 'Choose a photo or drop it here' }}</span>
                            <span class="mt-1 text-xs text-slate-500 dark:text-slate-400">Any size is fine: large photos are made small automatically.</span>
                            <input type="file" accept="image/*" class="sr-only" @change="pick">
                        </label>
                        <button v-if="preview" type="button" class="mt-2 text-xs font-semibold text-red-600 dark:text-red-400" @click="forget">Remove the new photo</button>
                    </div>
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
