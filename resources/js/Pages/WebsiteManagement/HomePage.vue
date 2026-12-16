<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, field, panel, primary } from '@/lib/ui'
import { toast } from '@/toast'
import { Head, router } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref, watch } from 'vue'

const props = defineProps({ slides: Array, welcomePhoto: String, max: Number })

// everything here is only on the screen until Save is pressed: new photos, changed photos, order, captions, removals
const list = ref([])
let next = 0
const forget = (row) => row.preview && URL.revokeObjectURL(row.preview)
const reset = () => {
    list.value.forEach(forget)
    list.value = props.slides.map((s) => ({ key: ++next, path: s.path, caption: s.caption ?? '', file: null, preview: null }))
}
watch(() => props.slides, reset, { immediate: true })

const saving = ref('')
const photo = ref(null)          // the Welcome photo waiting for Save: { file, preview }
const src = (path) => `/storage/${path}`
const shape = (rows) => JSON.stringify(rows.map((s) => [s.path, s.caption || '', !!s.file]))
const changed = computed(() => shape(list.value) !== shape(props.slides))
const images = (files) => [...files].filter((f) => /^image\/(jpeg|png|webp)$/.test(f.type))

const add = (files) => {
    const room = props.max - list.value.length
    const photos = images(files)
    if (photos.length > room) toast(`The slider holds ${props.max} photos.`, 'error')
    for (const file of photos.slice(0, Math.max(0, room))) list.value.push({ key: ++next, path: null, caption: '', file, preview: URL.createObjectURL(file) })
}
const change = (row, files) => {
    const file = images(files)[0]
    if (!file) return
    forget(row)
    Object.assign(row, { path: null, file, preview: URL.createObjectURL(file) })
}
const move = (i, by) => {
    const rows = [...list.value]
    ;[rows[i], rows[i + by]] = [rows[i + by], rows[i]]
    list.value = rows
}
const remove = (i) => forget(list.value.splice(i, 1)[0])

const save = () => {
    if (saving.value) return
    const slides = list.value.map((s) => (s.file ? { photo: s.file, caption: s.caption || null } : { path: s.path, caption: s.caption || null }))
    saving.value = 'slides'
    router.post(route('website-management.home-page.slides.save'), { slides }, { forceFormData: true, preserveScroll: true, preserveState: true, onFinish: () => { saving.value = '' } })
}

const chooseWelcome = (files) => {
    const file = images(files)[0]
    if (!file) return
    cancelWelcome()
    photo.value = { file, preview: URL.createObjectURL(file) }
}
function cancelWelcome() {
    if (photo.value) URL.revokeObjectURL(photo.value.preview)
    photo.value = null
}
const saveWelcome = () => {
    if (saving.value || !photo.value) return
    saving.value = 'welcome'
    router.post(route('website-management.home-page.welcome.set'), { photo: photo.value.file }, { forceFormData: true, preserveScroll: true, preserveState: true, onSuccess: cancelWelcome, onFinish: () => { saving.value = '' } })
}
const removeWelcome = () => window.confirm('Remove the Welcome photo?') && router.delete(route('website-management.home-page.welcome.remove'), { preserveScroll: true, preserveState: true })

const picked = (event, handler) => { handler([...event.target.files]); event.target.value = '' }
const over = ref(false)
const drop = (event) => { over.value = false; add(event.dataTransfer.files) }

const dirty = () => changed.value || !!photo.value
const leaving = router.on('before', (e) => {
    if (e.detail.visit.method === 'get' && dirty() && !window.confirm('Some photos are not saved. Leave without saving them?')) e.preventDefault()
})
const unload = (e) => { if (dirty()) e.preventDefault() }
window.addEventListener('beforeunload', unload)
onBeforeUnmount(() => {
    leaving()
    window.removeEventListener('beforeunload', unload)
    list.value.forEach(forget)
    cancelWelcome()
})

const small = [button, '!h-9 !px-0 flex items-center justify-center']
</script>

<template>
    <Head title="Slider & Welcome Photos" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <section :class="panel">
                    <div class="mb-3">
                        <h2 class="text-sm font-semibold text-slate-900 dark:text-white">1. Slider photos <span class="font-normal text-slate-400">({{ list.length }} / {{ max }})</span></h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">The big photos at the top of the home page, shown in this order. While this is empty, photos from the Gallery are shown.</p>
                    </div>

                    <label v-if="list.length < max" :class="['flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed px-4 py-8 text-center transition', over ? 'border-brand-600 bg-brand-50 dark:bg-slate-800' : 'border-slate-300 hover:border-brand-600 dark:border-slate-700', saving && 'pointer-events-none opacity-50']"
                           @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="drop">
                        <span class="text-3xl" aria-hidden="true">📷</span>
                        <span class="text-sm font-semibold text-slate-900 dark:text-white">Click to choose photos, or drop them here</span>
                        <span class="text-xs text-slate-500 dark:text-slate-400">One or many, any size. They are compressed automatically and saved when you press Save.</span>
                        <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="picked($event, add)" />
                    </label>

                    <ul v-if="list.length" class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        <li v-for="(s, i) in list" :key="s.key" class="flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                            <div class="relative aspect-[16/9] bg-slate-100 dark:bg-slate-800">
                                <img :src="s.preview || src(s.path)" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover" />
                                <span class="absolute left-2 top-2 rounded-full bg-black/70 px-2 py-0.5 text-xs font-semibold text-white">{{ i + 1 }}</span>
                                <span v-if="s.file" class="absolute right-2 top-2 rounded-full bg-amber-500 px-2 py-0.5 text-xs font-semibold text-white">Not saved</span>
                            </div>
                            <div class="space-y-2 p-3">
                                <input v-model="s.caption" type="text" maxlength="200" placeholder="Caption (optional)" :aria-label="`Caption of photo ${i + 1}`" :class="field" :disabled="!!saving" />
                                <div class="grid grid-cols-[2.5rem_2.5rem_1fr_1fr] gap-2">
                                    <button type="button" :class="small" :disabled="!i || !!saving" aria-label="Move earlier" @click="move(i, -1)">←</button>
                                    <button type="button" :class="small" :disabled="i === list.length - 1 || !!saving" aria-label="Move later" @click="move(i, 1)">→</button>
                                    <label :class="[small, 'cursor-pointer text-brand-700 dark:text-brand-300', saving && 'pointer-events-none opacity-40']">
                                        Change
                                        <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="picked($event, (files) => change(s, files))" />
                                    </label>
                                    <button type="button" :class="[small, 'text-red-600 dark:text-red-400']" :disabled="!!saving" @click="remove(i)">Delete</button>
                                </div>
                            </div>
                        </li>
                    </ul>

                    <div v-if="changed" class="sticky bottom-0 mt-4 flex flex-col gap-2 border-t border-slate-200 bg-white py-3 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800 dark:bg-slate-900">
                        <span class="text-sm text-amber-700 dark:text-amber-300">You have changes that are not saved yet.</span>
                        <div class="grid grid-cols-2 gap-2 sm:flex">
                            <button type="button" :class="button" :disabled="!!saving" @click="reset">Cancel</button>
                            <button type="button" :class="primary" :disabled="!!saving" @click="save">{{ saving === 'slides' ? 'Saving…' : 'Save' }}</button>
                        </div>
                    </div>
                </section>

                <section :class="panel">
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white">2. Welcome section photo</h2>
                    <p class="mb-3 text-xs text-slate-500 dark:text-slate-400">Shown in the "Welcome to …" box of the home page. Any size, compressed automatically.</p>
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <div v-if="photo || welcomePhoto" class="relative w-full sm:w-80">
                            <img :src="photo ? photo.preview : src(welcomePhoto)" alt="" class="h-44 w-full rounded-xl object-cover" />
                            <span v-if="photo" class="absolute right-2 top-2 rounded-full bg-amber-500 px-2 py-0.5 text-xs font-semibold text-white">Not saved</span>
                        </div>
                        <div v-else class="flex h-44 w-full items-center justify-center rounded-xl border-2 border-dashed border-slate-300 text-sm text-slate-400 sm:w-80 dark:border-slate-700">No photo yet</div>
                        <div class="grid grid-cols-2 gap-2 sm:flex">
                            <template v-if="photo">
                                <button type="button" :class="primary" :disabled="!!saving" @click="saveWelcome">{{ saving === 'welcome' ? 'Saving…' : 'Save' }}</button>
                                <button type="button" :class="button" :disabled="!!saving" @click="cancelWelcome">Cancel</button>
                            </template>
                            <template v-else>
                                <label :class="[primary, 'flex cursor-pointer items-center justify-center']">
                                    {{ welcomePhoto ? 'Change photo' : 'Choose photo' }}
                                    <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="picked($event, chooseWelcome)" />
                                </label>
                                <button v-if="welcomePhoto" type="button" :class="[button, 'text-red-600 dark:text-red-400']" @click="removeWelcome">Delete</button>
                            </template>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
