<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, field, panel, primary } from '@/lib/ui'
import { Head, useForm } from '@inertiajs/vue3'
import { computed, nextTick, ref } from 'vue'

const props = defineProps({ items: { type: Array, default: () => [] }, max: { type: Number, default: 12 } })

const form = useForm({ items: [...props.items] })
const inputs = ref([])

const full = computed(() => form.items.length >= props.max)
const blank = computed(() => form.items.some((line) => !line.trim()))
const changed = computed(() => JSON.stringify(form.items) !== JSON.stringify(props.items))

const add = async () => {
    if (full.value) return
    form.items.push('')
    await nextTick()
    inputs.value[form.items.length - 1]?.focus()
}
const remove = (i) => form.items.splice(i, 1)
const move = (i, by) => {
    const j = i + by
    if (j < 0 || j >= form.items.length) return
    const [line] = form.items.splice(i, 1)
    form.items.splice(j, 0, line)
}
const save = () => form.post(route('website-management.why-study-here.update'), {
    preserveScroll: true,
    onSuccess: () => form.defaults({ items: [...form.items] }),
})
const errors = computed(() => Object.values(form.errors))
</script>

<template>
    <Head title="Why Study Here" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <form class="max-w-[800px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6" @submit.prevent="save">
                <section :class="panel" class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h1 class="text-lg font-bold text-slate-900 dark:text-white">Why Study Here</h1>
                        <p class="text-sm text-slate-500 dark:text-slate-400">The ticked points in the "Why Study Here" box of the home page. Write in English: the Bangla is made for you.</p>
                    </div>
                    <div class="flex w-full gap-2 sm:w-auto">
                        <a href="/" target="_blank" rel="noopener" :class="button" class="flex flex-1 items-center justify-center whitespace-nowrap sm:flex-none">View home ↗</a>
                        <button type="submit" :class="primary" class="flex-1 whitespace-nowrap sm:flex-none" :disabled="form.processing || !changed || blank">{{ form.processing ? 'Saving…' : 'Save' }}</button>
                    </div>
                </section>

                <ul v-if="errors.length" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"><li v-for="e in errors" :key="e">{{ e }}</li></ul>

                <section :class="panel" class="space-y-2">
                    <p v-if="!form.items.length" class="rounded-lg border border-dashed border-slate-300 px-4 py-8 text-center text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400">No points yet. The box on the home page stays empty until you add one.</p>

                    <div v-for="(line, i) in form.items" :key="i" class="flex items-center gap-2">
                        <span class="w-5 shrink-0 text-center text-sm font-semibold text-emerald-600 dark:text-emerald-400" aria-hidden="true">✓</span>
                        <input :ref="(el) => (inputs[i] = el)" v-model="form.items[i]" type="text" maxlength="200" placeholder="For example: Experienced and dedicated teachers" :class="field" class="min-w-0 flex-1" @keydown.enter.prevent="add">
                        <div class="flex shrink-0 gap-1">
                            <button type="button" :class="button" class="!px-2" :disabled="i === 0" aria-label="Move up" @click="move(i, -1)">↑</button>
                            <button type="button" :class="button" class="!px-2" :disabled="i === form.items.length - 1" aria-label="Move down" @click="move(i, 1)">↓</button>
                            <button type="button" :class="button" class="!px-2 text-red-600 dark:text-red-400" aria-label="Remove" @click="remove(i)">✕</button>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-3 pt-2">
                        <button type="button" :class="button" :disabled="full" @click="add">+ Add a point</button>
                        <span class="text-xs text-slate-500 dark:text-slate-400">{{ form.items.length }} of {{ max }}. Press Enter in a line to add the next one.</span>
                    </div>
                </section>

                <p class="rounded-lg bg-slate-50 p-3 text-xs text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">When a visitor chooses BNG, each point is shown in Bangla automatically. To correct a line, open <a href="/website-management/translations" class="font-semibold text-brand-600 underline dark:text-brand-400">Bangla Translations</a>.</p>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
