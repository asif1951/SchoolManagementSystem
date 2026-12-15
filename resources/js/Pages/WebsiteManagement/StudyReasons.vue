<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, field, panel, primary } from '@/lib/ui'
import { Head, useForm } from '@inertiajs/vue3'
import { computed, nextTick, ref } from 'vue'

const props = defineProps({ items: { type: Array, default: () => [] }, max: { type: Number, default: 12 } })

const form = useForm({ items: [...props.items] })
const saved = ref([...props.items])
const inputs = ref([])

const full = computed(() => form.items.length >= props.max)
const blank = computed(() => form.items.some((line) => !line.trim()))
const changed = computed(() => JSON.stringify(form.items) !== JSON.stringify(saved.value))
const canSave = computed(() => changed.value && !blank.value && !form.processing)
const shown = computed(() => form.items.map((l) => l.trim()).filter(Boolean))

// ideas the office can add with one press; the ones already written are not offered again
const ideas = [
    'Experienced and dedicated teachers', 'Modern learning facilities', 'Safe and friendly environment',
    'Small classes with personal attention', 'Well-equipped science and ICT labs', 'Rich library and reading room',
    'Strong results in board examinations', 'Sports, cultural and extra-curricular activities', 'Affordable fees and scholarships',
    'Regular parent-teacher meetings',
]
const offered = computed(() => ideas.filter((idea) => !form.items.some((l) => l.trim().toLowerCase() === idea.toLowerCase())).slice(0, 6))

const add = async (text = '') => {
    if (full.value) return
    form.items.push(text)
    await nextTick()
    if (!text) inputs.value[form.items.length - 1]?.focus()
}
const remove = (i) => form.items.splice(i, 1)
const move = (i, by) => {
    const j = i + by
    if (j < 0 || j >= form.items.length) return
    const [line] = form.items.splice(i, 1)
    form.items.splice(j, 0, line)
}
const discard = () => { form.items = [...saved.value]; form.clearErrors() }
const save = () => {
    if (!canSave.value) return
    form.post(route('website-management.why-study-here.update'), {
        preserveScroll: true,
        onSuccess: () => { saved.value = form.items.map((l) => l.trim()); form.items = [...saved.value] },
    })
}
const errors = computed(() => Object.values(form.errors))
</script>

<template>
    <Head title="Why Study Here" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <form class="mx-auto max-w-[1100px] space-y-4 px-3 pb-24 pt-4 sm:px-6 lg:px-8 lg:py-6 lg:pb-6" @submit.prevent="save">
                <!-- title and actions -->
                <section :class="panel" class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-xl text-brand-700 dark:bg-slate-800 dark:text-brand-300" aria-hidden="true">✓</span>
                        <div class="min-w-0">
                            <h1 class="text-lg font-bold leading-tight text-slate-900 dark:text-white">Why Study Here</h1>
                            <p class="text-sm text-slate-500 dark:text-slate-400">The points visitors read in the "Why Study Here" box of the home page.</p>
                        </div>
                    </div>
                    <div class="hidden items-center gap-2 sm:flex">
                        <span v-if="changed" class="mr-1 inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400"><span class="h-2 w-2 rounded-full bg-amber-500" />Unsaved changes</span>
                        <a href="/" target="_blank" rel="noopener" :class="button" class="flex items-center whitespace-nowrap">View home ↗</a>
                        <button v-if="changed" type="button" :class="button" :disabled="form.processing" @click="discard">Discard</button>
                        <button type="submit" :class="primary" class="whitespace-nowrap" :disabled="!canSave">{{ form.processing ? 'Saving…' : 'Save' }}</button>
                    </div>
                </section>

                <ul v-if="errors.length" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"><li v-for="e in errors" :key="e">{{ e }}</li></ul>

                <div class="grid items-start gap-4 lg:grid-cols-[1fr_20rem]">
                    <!-- the editor -->
                    <section :class="panel" class="min-w-0 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Points</h2>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ form.items.length }} of {{ max }}</span>
                        </div>

                        <div v-if="!form.items.length" class="rounded-xl border-2 border-dashed border-slate-300 px-4 py-10 text-center dark:border-slate-700">
                            <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">No points yet</p>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Add your first point, or pick one of the ideas below.</p>
                        </div>

                        <TransitionGroup tag="ul" name="row" class="space-y-2">
                            <li v-for="(line, i) in form.items" :key="i" class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50/60 p-2 focus-within:border-brand-600 focus-within:ring-1 focus-within:ring-brand-600 dark:border-slate-800 dark:bg-slate-950/40">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-700 text-xs font-bold text-white" aria-hidden="true">{{ i + 1 }}</span>
                                <input :ref="(el) => (inputs[i] = el)" v-model="form.items[i]" type="text" maxlength="200" :aria-label="`Point ${i + 1}`" placeholder="Write a point…"
                                       :class="[field, '!border-0 !bg-transparent !px-1 !shadow-none !ring-0']" class="min-w-0 flex-1" @keydown.enter.prevent="add()">
                                <div class="flex shrink-0 items-center">
                                    <button type="button" class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-200 disabled:opacity-30 dark:hover:bg-slate-800" :disabled="i === 0" aria-label="Move up" @click="move(i, -1)">↑</button>
                                    <button type="button" class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-200 disabled:opacity-30 dark:hover:bg-slate-800" :disabled="i === form.items.length - 1" aria-label="Move down" @click="move(i, 1)">↓</button>
                                    <button type="button" class="flex h-8 w-8 items-center justify-center rounded-lg text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/40" aria-label="Remove point" @click="remove(i)">✕</button>
                                </div>
                            </li>
                        </TransitionGroup>

                        <button type="button" class="flex h-11 w-full items-center justify-center gap-2 rounded-xl border-2 border-dashed border-slate-300 text-sm font-semibold text-slate-600 transition hover:border-brand-600 hover:text-brand-700 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:text-slate-300 dark:hover:border-brand-400 dark:hover:text-brand-300" :disabled="full" @click="add()">
                            <span class="text-lg leading-none">+</span> Add a point
                        </button>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Press <kbd class="rounded border border-slate-300 px-1 dark:border-slate-600">Enter</kbd> in a line to add the next one. Keep each point short: one line reads best.</p>

                        <div v-if="offered.length && !full" class="border-t border-slate-200 pt-3 dark:border-slate-800">
                            <p class="mb-2 text-xs font-semibold text-slate-500 dark:text-slate-400">Ideas: press to add</p>
                            <div class="flex flex-wrap gap-2">
                                <button v-for="idea in offered" :key="idea" type="button" class="max-w-full rounded-full border border-slate-300 bg-white px-3 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:border-brand-600 hover:bg-brand-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:border-brand-400 dark:hover:bg-slate-800" @click="add(idea)">+ {{ idea }}</button>
                            </div>
                        </div>
                    </section>

                    <!-- how it looks on the home page, and the Bangla note -->
                    <aside class="space-y-4 lg:sticky lg:top-4">
                        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <p class="border-b border-slate-100 px-4 py-2 text-xs font-semibold uppercase tracking-wider text-slate-400 dark:border-slate-800">Preview</p>
                            <h3 class="border-b-2 border-[#e8b949] bg-[#12306b] px-4 py-2.5 text-sm font-bold text-white">Why Study Here</h3>
                            <ul v-if="shown.length" class="space-y-1.5 p-4 text-xs text-slate-600 dark:text-slate-300">
                                <li v-for="(r, i) in shown" :key="i" class="flex gap-1.5"><span class="text-[#12306b] dark:text-[#9dbbf5]">✓</span><span class="min-w-0 break-words">{{ r }}</span></li>
                            </ul>
                            <p v-else class="p-4 text-xs italic text-slate-500 dark:text-slate-400">The box stays empty until you add a point.</p>
                        </section>
                        <p class="rounded-xl bg-slate-100 p-3 text-xs leading-5 text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
                            <strong class="text-slate-800 dark:text-slate-100">Write in English.</strong> When a visitor chooses BNG, each point is shown in Bangla automatically. To correct a line, open
                            <a href="/website-management/translations" class="font-semibold text-brand-700 underline dark:text-brand-300">Bangla Translations</a>.
                        </p>
                    </aside>
                </div>
            </form>

            <!-- phone: the actions stay within reach -->
            <div class="fixed inset-x-0 bottom-0 z-30 flex items-center gap-2 border-t border-slate-200 bg-white/95 p-3 backdrop-blur sm:hidden dark:border-slate-800 dark:bg-slate-900/95">
                <a href="/" target="_blank" rel="noopener" :class="button" class="flex items-center">View ↗</a>
                <button v-if="changed" type="button" :class="button" :disabled="form.processing" @click="discard">Discard</button>
                <button type="button" :class="primary" class="flex-1" :disabled="!canSave" @click="save">{{ form.processing ? 'Saving…' : changed ? 'Save changes' : 'Saved' }}</button>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.row-enter-active, .row-leave-active { transition: opacity .18s ease, transform .18s ease; }
.row-enter-from, .row-leave-to { opacity: 0; transform: translateY(-6px); }
.row-move { transition: transform .18s ease; }
@media (prefers-reduced-motion: reduce) {
    .row-enter-active, .row-leave-active, .row-move { transition: none; }
}
</style>
