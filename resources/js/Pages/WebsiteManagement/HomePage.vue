<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, field, panel, primary } from '@/lib/ui'
import { toast } from '@/toast'
import { Head, router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({ slides: Array, welcomePhoto: String, max: Number })

const list = ref([])
watch(() => props.slides, (v) => { list.value = v.map((s) => ({ ...s, caption: s.caption ?? '' })) }, { immediate: true })

const busy = ref('')
const src = (path) => `/storage/${path}`
const clean = (rows) => rows.map((s) => ({ path: s.path, caption: s.caption || null }))
const changed = computed(() => JSON.stringify(clean(list.value)) !== JSON.stringify(clean(props.slides)))

// one photo per request, so any number of large phone photos goes through
const send = (url, file) => new Promise((done) => {
    let ok = false
    router.post(url, { photo: file }, { forceFormData: true, preserveScroll: true, preserveState: true, onSuccess: (p) => { ok = !Object.keys(p.props.errors ?? {}).length }, onFinish: () => done(ok) })
})

const addSlides = async (files) => {
    const photos = [...files].filter((f) => f.type.startsWith('image/'))
    if (!photos.length || busy.value) return
    if (changed.value && !(await save())) return
    let added = 0
    for (const [i, file] of photos.entries()) {
        busy.value = `Uploading ${i + 1} of ${photos.length}…`
        if (!(await send(route('website-management.home-page.slides.add'), file))) break
        added++
    }
    busy.value = ''
    if (added) toast(added === 1 ? 'Photo added to the slider.' : `${added} photos added to the slider.`)
}

const save = () => new Promise((done) => {
    let ok = false
    busy.value = 'Saving…'
    router.put(route('website-management.home-page.slides.update'), { slides: clean(list.value) }, { preserveScroll: true, preserveState: true, onSuccess: () => { ok = true }, onFinish: () => { busy.value = ''; done(ok) } })
})

const move = (i, by) => {
    const rows = [...list.value]
    ;[rows[i], rows[i + by]] = [rows[i + by], rows[i]]
    list.value = rows
    save()
}
const remove = (i) => {
    if (!window.confirm('Remove this photo from the slider?')) return
    list.value = list.value.filter((_, n) => n !== i)
    save()
}

const welcome = async (files) => {
    if (!files[0] || busy.value) return
    busy.value = 'Uploading…'
    await send(route('website-management.home-page.welcome.set'), files[0])
    busy.value = ''
}
const removeWelcome = () => window.confirm('Remove the Welcome photo?') && router.delete(route('website-management.home-page.welcome.remove'), { preserveScroll: true })

const picked = (event, handler) => { handler([...event.target.files]); event.target.value = '' }
const over = ref(false)
const drop = (event) => { over.value = false; addSlides(event.dataTransfer.files) }
const small = [button, '!h-9 !px-0 flex items-center justify-center']
</script>

<template>
    <Head title="Home Page Photos" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <p v-if="busy" role="status" class="rounded-lg bg-brand-50 px-3 py-2 text-sm font-medium text-brand-700 dark:bg-slate-800 dark:text-brand-300">{{ busy }}</p>

                <section :class="panel">
                    <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900 dark:text-white">1. Slider photos <span class="font-normal text-slate-400">({{ list.length }} / {{ max }})</span></h2>
                            <p class="text-xs text-slate-500 dark:text-slate-400">The big photos at the top of the home page, shown in this order. While this is empty, photos from the Gallery are shown.</p>
                        </div>
                    </div>

                    <label v-if="list.length < max" :class="['flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed px-4 py-8 text-center transition', over ? 'border-brand-600 bg-brand-50 dark:bg-slate-800' : 'border-slate-300 hover:border-brand-600 dark:border-slate-700', busy && 'pointer-events-none opacity-50']"
                           @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="drop">
                        <span class="text-3xl" aria-hidden="true">📷</span>
                        <span class="text-sm font-semibold text-slate-900 dark:text-white">Click to choose photos, or drop them here</span>
                        <span class="text-xs text-slate-500 dark:text-slate-400">Several at once is fine, any size. They are compressed automatically. Wide photos look best.</span>
                        <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="picked($event, addSlides)" />
                    </label>

                    <ul v-if="list.length" class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        <li v-for="(s, i) in list" :key="s.path" class="flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                            <div class="relative aspect-[16/9] bg-slate-100 dark:bg-slate-800">
                                <img :src="src(s.path)" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover" />
                                <span class="absolute left-2 top-2 rounded-full bg-black/70 px-2 py-0.5 text-xs font-semibold text-white">{{ i + 1 }}</span>
                            </div>
                            <div class="space-y-2 p-3">
                                <input v-model="s.caption" type="text" maxlength="200" placeholder="Caption (optional)" :aria-label="`Caption of photo ${i + 1}`" :class="field" />
                                <div class="grid grid-cols-3 gap-2">
                                    <button type="button" :class="small" :disabled="!i || !!busy" aria-label="Move earlier" @click="move(i, -1)">←</button>
                                    <button type="button" :class="small" :disabled="i === list.length - 1 || !!busy" aria-label="Move later" @click="move(i, 1)">→</button>
                                    <button type="button" :class="[small, 'text-red-600 dark:text-red-400']" :disabled="!!busy" @click="remove(i)">Remove</button>
                                </div>
                            </div>
                        </li>
                    </ul>

                    <div v-if="changed" class="mt-4 flex justify-end">
                        <button type="button" :class="primary" :disabled="!!busy" @click="save">Save captions</button>
                    </div>
                </section>

                <section :class="panel">
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white">2. Welcome section photo</h2>
                    <p class="mb-3 text-xs text-slate-500 dark:text-slate-400">Shown in the "Welcome to …" box of the home page. Any size, compressed automatically.</p>
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <img v-if="welcomePhoto" :src="src(welcomePhoto)" alt="" class="h-44 w-full rounded-xl object-cover sm:w-80" />
                        <div v-else class="flex h-44 w-full items-center justify-center rounded-xl border-2 border-dashed border-slate-300 text-sm text-slate-400 sm:w-80 dark:border-slate-700">No photo yet</div>
                        <div class="grid grid-cols-2 gap-2 sm:flex">
                            <label :class="[primary, 'flex cursor-pointer items-center justify-center', busy && 'pointer-events-none opacity-50']">
                                {{ welcomePhoto ? 'Change photo' : 'Choose photo' }}
                                <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="picked($event, welcome)" />
                            </label>
                            <button v-if="welcomePhoto" type="button" :class="[button, 'text-red-600 dark:text-red-400']" :disabled="!!busy" @click="removeWelcome">Remove</button>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
