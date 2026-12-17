<script setup>
import AboutTabs from '@/Components/Website/AboutTabs.vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { field, label, panel, primary } from '@/lib/ui'
import { toast } from '@/toast'
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref } from 'vue'

const props = defineProps({ about: { type: Object, default: () => ({}) } })

// mission, vision and core values have their own page: Website Management → Vision & Mission
const names = ['about_title', 'about_subtitle', 'about_description', 'school_history']
const form = useForm({ ...Object.fromEntries(names.map((n) => [n, props.about[n] ?? ''])), about_image: null })

const preview = ref(null)
const picture = computed(() => preview.value || (props.about.about_image ? `/storage/${props.about.about_image}` : null))
const forget = () => { if (preview.value) URL.revokeObjectURL(preview.value); preview.value = null }
onBeforeUnmount(forget)

const dragging = ref(false)
const take = (file) => {
    if (!file) return
    if (!file.type.startsWith('image/')) return toast('Only a picture can be added.', 'error')
    forget()
    form.about_image = file
    preview.value = URL.createObjectURL(file)
}
const pick = (event) => { take(event.target.files[0]); event.target.value = '' }
const drop = (event) => { dragging.value = false; take(event.dataTransfer.files[0]) }
const unpick = () => { forget(); form.about_image = null }

// switching tab or menu must not silently throw away what was typed
const stopGuard = router.on('before', (event) => {
    if (form.isDirty && event.detail.visit.method === 'get' && !window.confirm('Your changes are not saved. Leave this page?')) return false
})
onBeforeUnmount(stopGuard)

const save = () => form.post(route('website-management.about-us.update'), {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => { unpick(); form.defaults() },
    onError: (errors) => toast(Object.values(errors)[0] || 'Please check the form.', 'error'),
})

const area = 'w-full rounded-lg border-slate-300 bg-white text-sm focus:border-brand-600 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950'
const title = 'text-sm font-semibold text-slate-900 dark:text-white'
const note = 'mt-1 block text-xs text-slate-500 dark:text-slate-400'
const wrong = 'mt-1 block text-xs font-medium text-red-600 dark:text-red-400'
</script>

<template>
    <Head title="About Us" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <form class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6" @submit.prevent="save">
                <AboutTabs active="content" />

                <div class="grid items-start gap-4 xl:grid-cols-12">
                    <section :class="panel" class="space-y-4 xl:col-span-7">
                        <h2 :class="title">Introduction</h2>
                        <label class="block"><span :class="label">Title *</span>
                            <input v-model="form.about_title" type="text" maxlength="255" required placeholder="About our school" :class="field">
                            <span v-if="form.errors.about_title" :class="wrong">{{ form.errors.about_title }}</span></label>
                        <label class="block"><span :class="label">Subtitle</span>
                            <input v-model="form.about_subtitle" type="text" maxlength="255" placeholder="Building a better future through quality education" :class="field">
                            <span v-if="form.errors.about_subtitle" :class="wrong">{{ form.errors.about_subtitle }}</span></label>
                        <label class="block"><span :class="label">Description</span>
                            <textarea v-model="form.about_description" rows="9" maxlength="5000" placeholder="Introduce your school…" :class="area" />
                            <span :class="note">{{ form.about_description.length }} / 5000</span>
                            <span v-if="form.errors.about_description" :class="wrong">{{ form.errors.about_description }}</span></label>
                    </section>

                    <section :class="panel" class="space-y-3 xl:col-span-5">
                        <h2 :class="title">Photo</h2>
                        <div v-if="picture" class="relative aspect-[4/3] overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700">
                            <img :src="picture" alt="" class="h-full w-full object-cover">
                            <button v-if="preview" type="button" class="absolute right-2 top-2 h-8 w-8 rounded-full bg-black/70 text-white" aria-label="Undo the new photo" @click="unpick">✕</button>
                        </div>
                        <label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed px-4 py-6 text-center text-sm" :class="dragging ? 'border-brand-600 bg-brand-50 dark:bg-slate-800' : 'border-slate-300 dark:border-slate-700'"
                               @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="drop">
                            <span class="font-semibold">📷 {{ picture ? 'Choose another photo or drop it here' : 'Choose a photo or drop it here' }}</span>
                            <span :class="note">Any size is fine: large photos are made small automatically.</span>
                            <input type="file" accept="image/*" class="sr-only" @change="pick">
                        </label>
                        <span v-if="form.errors.about_image" :class="wrong">{{ form.errors.about_image }}</span>
                    </section>
                </div>

                <section :class="panel">
                    <label class="block"><span :class="title">School history</span>
                        <span :class="note" class="mb-2">How the school was founded and how it has grown.</span>
                        <textarea v-model="form.school_history" rows="8" maxlength="5000" :class="area" />
                        <span :class="note">{{ form.school_history.length }} / 5000</span>
                        <span v-if="form.errors.school_history" :class="wrong">{{ form.errors.school_history }}</span></label>
                </section>

                <div class="sticky bottom-0 flex items-center justify-end gap-3 rounded-xl border border-slate-200 bg-white/95 p-3 shadow-sm backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
                    <span v-if="form.progress" class="mr-auto text-sm text-slate-500">Uploading {{ form.progress.percentage }}%</span>
                    <span v-else-if="form.isDirty" class="mr-auto text-sm text-amber-700 dark:text-amber-400">You have changes that are not saved.</span>
                    <button type="submit" :class="primary" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Save changes' }}</button>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
