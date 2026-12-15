<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, field, label, panel, primary } from '@/lib/ui'
import { toast } from '@/toast'
import { Head, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref } from 'vue'

const props = defineProps({ leader: Object, kind: Object })
const who = props.kind.person.toLowerCase()
const postTo = props.kind.person === 'Principal' ? 'website-management.principal.update' : 'website-management.chairman.update'

const form = useForm({
    name: props.leader?.name ?? '',
    designation: props.leader?.designation ?? '',
    message: props.leader?.message ?? '',
    photo: null,
    remove_photo: false,
})

// ---- the photo ------------------------------------------------------------
const preview = ref(null)
const dragging = ref(false)
const shown = computed(() => preview.value ?? (!form.remove_photo && props.leader?.photo ? `/storage/${props.leader.photo}` : null))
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

const save = () => form.post(route(postTo), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => { forget(); form.photo = null; form.remove_photo = false; form.defaults() },
})
const errors = computed(() => Object.values(form.errors))
</script>

<template>
    <Head :title="kind.title" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <form class="max-w-[1100px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6" @submit.prevent="save">
                <section :class="panel" class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h1 class="text-lg font-bold text-slate-900 dark:text-white">{{ kind.title }}</h1>
                        <p class="text-sm text-slate-500 dark:text-slate-400">Shown on the website under About → {{ kind.title }}, and on the home page. Write in English: the Bangla is made for you.</p>
                    </div>
                    <div class="flex w-full gap-2 sm:w-auto">
                        <a :href="kind.url" target="_blank" rel="noopener" :class="button" class="flex flex-1 items-center justify-center whitespace-nowrap sm:flex-none">View page ↗</a>
                        <button type="submit" :class="primary" class="flex-1 whitespace-nowrap sm:flex-none" :disabled="form.processing || !form.isDirty || !form.name.trim()">{{ form.processing ? 'Saving…' : 'Save' }}</button>
                    </div>
                </section>

                <ul v-if="errors.length" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"><li v-for="e in errors" :key="e">{{ e }}</li></ul>

                <div class="grid items-start gap-4 md:grid-cols-[16rem_1fr]">
                    <section :class="panel">
                        <span :class="label">Photo</span>
                        <label class="relative flex aspect-[4/5] cursor-pointer flex-col items-center justify-center overflow-hidden rounded-xl border-2 border-dashed text-center text-sm" :class="dragging ? 'border-brand-600 bg-brand-50 dark:bg-slate-800' : 'border-slate-300 dark:border-slate-700'"
                               @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="drop">
                            <img v-if="shown" :src="shown" alt="" decoding="async" class="absolute inset-0 h-full w-full object-cover">
                            <span v-else class="px-3 font-semibold">📷 Choose a photo or drop it here</span>
                            <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pick">
                        </label>
                        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Any size is fine: a large photo is made small automatically. Press the photo to change it.</p>
                        <button v-if="shown" type="button" :class="[button, 'mt-2 w-full text-red-600 dark:text-red-400']" @click="removePhoto">Remove photo</button>
                    </section>

                    <section :class="panel" class="min-w-0 space-y-3">
                        <label class="block"><span :class="label">Name *</span><input v-model="form.name" type="text" maxlength="150" required :placeholder="`The ${who}'s full name`" :class="field"></label>
                        <label class="block"><span :class="label">Designation</span><input v-model="form.designation" type="text" maxlength="200" :placeholder="kind.person === 'Principal' ? 'Principal' : 'Chairman, Governing Body'" :class="field"></label>
                        <label class="block"><span :class="label">Message ({{ form.message.length }} of 10000)</span>
                            <textarea v-model="form.message" rows="14" maxlength="10000" :placeholder="`Write the ${who}'s message…`" class="w-full rounded-lg border-slate-300 bg-white text-sm leading-6 text-slate-900 focus:border-brand-600 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100" />
                            <span class="mt-1 block text-xs text-slate-500 dark:text-slate-400">Leave an empty line between paragraphs. Bold: **like this**.</span></label>
                        <p class="rounded-lg bg-slate-50 p-3 text-xs text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">When a visitor chooses BNG, the name, designation and message are shown in Bangla automatically. To correct a line, open <a href="/website-management/translations" class="font-semibold text-brand-600 underline dark:text-brand-400">Bangla Translations</a>.</p>
                        <button type="submit" :class="primary" class="w-full sm:w-auto" :disabled="form.processing || !form.isDirty || !form.name.trim()">{{ form.processing ? 'Saving…' : 'Save' }}</button>
                    </section>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
