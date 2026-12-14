<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { points } from '@/lib/points'
import { button, label, panel, primary } from '@/lib/ui'
import { toast } from '@/toast'
import { Head, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref } from 'vue'

const props = defineProps({ content: Object })

const form = useForm({
    vision: props.content.vision ?? '',
    mission: props.content.mission ?? '',
    core_values: props.content.core_values ?? '',
    photo: null,
    remove_photo: false,
})
const boxes = [
    { key: 'vision', title: '👁 Our Vision', hint: 'Where the school wants to be, in a few sentences.', rows: 4 },
    { key: 'mission', title: '🎯 Our Mission', hint: 'One point on each line. The website numbers them by itself.', rows: 7, list: true },
    { key: 'core_values', title: '💎 Core Values', hint: 'One value on each line, for example: Honesty', rows: 5, list: true },
]

// ---- the photo ------------------------------------------------------------
const preview = ref(null)
const dragging = ref(false)
const shown = computed(() => preview.value ?? (!form.remove_photo && props.content.photo ? `/storage/${props.content.photo}` : null))
const forget = () => { if (preview.value) URL.revokeObjectURL(preview.value); preview.value = null }
const take = (file) => {
    if (!file) return
    if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return toast('Only JPG, PNG or WEBP pictures can be added.', 'error')
    forget()
    form.photo = file
    form.remove_photo = false
    preview.value = URL.createObjectURL(file)
}
const pick = (event) => { take(event.target.files[0]); event.target.value = '' }
const drop = (event) => { dragging.value = false; take(event.dataTransfer.files[0]) }
const removePhoto = () => { forget(); form.photo = null; form.remove_photo = true }
onBeforeUnmount(forget)

const save = () => form.post(route('website-management.vision-mission.update'), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => { forget(); form.photo = null; form.remove_photo = false; form.defaults() },
})
const errors = computed(() => Object.values(form.errors))
</script>

<template>
    <Head title="Vision & Mission" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <form class="max-w-[1100px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6" @submit.prevent="save">
                <section :class="panel" class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h1 class="text-lg font-bold text-slate-900 dark:text-white">Our Vision &amp; Mission</h1>
                        <p class="text-sm text-slate-500 dark:text-slate-400">Shown on the website under About → Our Vision &amp; Mission.</p>
                    </div>
                    <div class="flex w-full gap-2 sm:w-auto">
                        <a href="/vision-mission" target="_blank" rel="noopener" :class="button" class="flex flex-1 items-center justify-center whitespace-nowrap sm:flex-none">View page ↗</a>
                        <button type="submit" :class="primary" class="flex-1 whitespace-nowrap sm:flex-none" :disabled="form.processing || !form.isDirty">{{ form.processing ? 'Saving…' : 'Save' }}</button>
                    </div>
                </section>

                <ul v-if="errors.length" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"><li v-for="e in errors" :key="e">{{ e }}</li></ul>

                <section :class="panel">
                    <span :class="label">Photo at the top of the page (optional)</span>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="flex min-h-[9rem] cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed px-4 py-6 text-center text-sm" :class="dragging ? 'border-brand-600 bg-brand-50 dark:bg-slate-800' : 'border-slate-300 dark:border-slate-700'"
                               @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="drop">
                            <span class="font-semibold">📷 {{ shown ? 'Choose another photo' : 'Choose a photo or drop it here' }}</span>
                            <span class="mt-1 text-xs text-slate-500 dark:text-slate-400">Any size is fine: a large photo is made small automatically.</span>
                            <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pick">
                        </label>
                        <div v-if="shown" class="relative aspect-[16/9] overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                            <img :src="shown" alt="" decoding="async" class="h-full w-full object-cover">
                            <button type="button" class="absolute right-2 top-2 rounded-lg bg-black/70 px-3 py-1.5 text-xs font-semibold text-white hover:bg-red-600" @click="removePhoto">Remove</button>
                        </div>
                    </div>
                </section>

                <section v-for="box in boxes" :key="box.key" :class="panel">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <label :for="box.key" class="font-semibold text-slate-900 dark:text-white">{{ box.title }}</label>
                        <span v-if="box.list" class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ points(form[box.key]).length }} points</span>
                    </div>
                    <p class="mb-2 text-xs text-slate-500 dark:text-slate-400">{{ box.hint }}</p>
                    <textarea :id="box.key" v-model="form[box.key]" :rows="box.rows" maxlength="5000" class="w-full rounded-lg border-slate-300 bg-white text-sm leading-6 text-slate-900 focus:border-brand-600 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100" />
                </section>

                <button type="submit" :class="primary" class="w-full sm:w-auto" :disabled="form.processing || !form.isDirty">{{ form.processing ? 'Saving…' : 'Save' }}</button>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
