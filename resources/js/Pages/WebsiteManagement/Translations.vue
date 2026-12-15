<script setup>
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, empty, field, label, panel, primary } from '@/lib/ui'
import { Head, router, useForm } from '@inertiajs/vue3'
import { toast } from '@/toast'
import { computed, onMounted, ref } from 'vue'

const props = defineProps({ filters: Object, rows: Object, waiting: Number, problem: String })

const filters = useFilters('website-management.translations', props.filters)
const filtered = computed(() => Object.values(filters).some((v) => v !== ''))
const clear = () => Object.keys(filters).forEach((k) => { filters[k] = '' })

const editing = ref(null)
const form = useForm({ bn: '' })
const start = (row) => { editing.value = row.id; form.clearErrors(); form.bn = row.bn ?? '' }
const save = (row) => form.put(route('website-management.translations.update', row.id), { preserveScroll: true, preserveState: true, onSuccess: () => { editing.value = null } })
const reset = (row) => window.confirm('Replace your Bangla with the automatic translation?')
    && router.delete(route('website-management.translations.reset', row.id), { preserveScroll: true })

const running = ref(false)

// Google answers a browser even where it refuses the server, so this browser translates what the server could not and sends it back
const viaBrowser = async () => {
    const ask = async (text) => {
        const r = await fetch('https://translate.googleapis.com/translate_a/single?client=gtx&sl=en&tl=bn&dt=t&q=' + encodeURIComponent(text.replace(/(\p{L})\1{3,}/gu, ' $& ').replace(/ {2,}/g, ' ').trim()))
        const d = await r.json()
        return (d[0] || []).map((p) => p[0] || '').join('').trim()
    }
    let saved = 0
    for (let round = 0; round < 12; round++) {
        const { data: rows } = await window.axios.get(route('website-management.translations.pending'))
        if (!rows.length) break
        const items = []
        for (let i = 0; i < rows.length; i += 6) {
            const part = await Promise.all(rows.slice(i, i + 6).map((row) => ask(row.source).then((bn) => ({ id: row.id, bn })).catch(() => null)))
            items.push(...part.filter((x) => x && x.bn))
        }
        if (!items.length) break
        const { data } = await window.axios.post(route('website-management.translations.fill'), { items })
        saved += data.saved
        if (!data.left) break
    }
    return saved
}

const run = async () => {
    running.value = true
    try {
        const saved = await viaBrowser()
        if (saved) toast(`${saved} line(s) translated.`)
        router.reload({ only: ['rows', 'waiting', 'problem'] })
    } catch (e) {
        toast('Translation did not finish. Try again in a minute.', 'error')
    } finally {
        running.value = false
    }
}

// opening this page is enough: what is waiting is translated at once
onMounted(() => { if (props.waiting) run() })
</script>

<template>
    <Head title="Bangla Translations" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <section :class="panel">
                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-[2fr_1fr_auto_auto]">
                        <label class="col-span-2 lg:col-span-1"><span :class="label">Search</span><input v-model="filters.search" type="search" maxlength="100" placeholder="English or বাংলা…" :class="field"></label>
                        <label class="col-span-2 lg:col-span-1"><span :class="label">Show</span>
                            <select v-model="filters.status" :class="field"><option value="">All</option><option value="auto">Automatic</option><option value="manual">Corrected by us</option><option value="waiting">Waiting</option></select></label>
                        <div class="flex items-end"><button type="button" :class="[button, 'w-full whitespace-nowrap']" :disabled="!filtered" @click="clear">Clear filters</button></div>
                        <div class="flex items-end"><button type="button" :class="[primary, 'w-full whitespace-nowrap']" :disabled="running" @click="run">{{ running ? 'Translating…' : 'Translate new writing' }}</button></div>
                    </div>
                    <p v-if="waiting && problem" class="mt-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">Google Translate did not answer from this server: {{ problem }}</p>
                    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">What visitors see when they press BNG on the website. New writing is translated on its own; correct a line here and your words are kept. {{ waiting }} waiting.</p>
                </section>

                <ul v-if="rows.data.length" class="space-y-2">
                    <li v-for="row in rows.data" :key="row.id" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm md:grid-cols-[1fr_1fr_auto] dark:border-slate-800 dark:bg-slate-900">
                        <p class="min-w-0 break-words text-sm text-slate-600 dark:text-slate-400">{{ row.source }}</p>
                        <form v-if="editing === row.id" class="min-w-0 md:col-span-2" @submit.prevent="save(row)">
                            <textarea v-model="form.bn" rows="3" maxlength="10000" required lang="bn" class="w-full rounded-lg border-slate-300 bg-white text-sm focus:border-brand-600 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950" @keydown.esc="editing = null" />
                            <p v-if="form.errors.bn" class="text-sm text-red-600 dark:text-red-400">{{ form.errors.bn }}</p>
                            <div class="mt-2 flex justify-end gap-2">
                                <button type="button" :class="button" @click="editing = null">Cancel</button>
                                <button type="submit" :class="primary" :disabled="form.processing || !form.bn.trim()">{{ form.processing ? 'Saving…' : 'Save' }}</button>
                            </div>
                        </form>
                        <template v-else>
                            <p class="min-w-0 break-words text-sm font-medium text-slate-900 dark:text-white" lang="bn">{{ row.bn ?? '—' }}</p>
                            <div class="flex flex-wrap items-start justify-end gap-2 md:w-72">
                                <span class="mr-auto rounded-full px-2.5 py-1 text-xs font-semibold md:mr-0" :class="row.manual ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' : row.bn ? 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'">{{ row.manual ? 'Corrected' : row.bn ? 'Automatic' : 'Waiting' }}</span>
                                <button type="button" :class="button" @click="start(row)">Edit</button>
                                <button v-if="row.manual" type="button" :class="button" @click="reset(row)">Automatic</button>
                            </div>
                        </template>
                    </li>
                </ul>
                <p v-else :class="empty">{{ filtered ? 'Nothing matches these filters.' : 'Nothing yet. Press “Translate new writing”.' }}</p>

                <Pager :page="rows" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
