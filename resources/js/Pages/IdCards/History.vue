<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { TYPES } from '@/idcards/core'

const props = defineProps({
    cards: { type: Object, required: true },
    filters: { type: Object, required: true },
    can: { type: Object, default: () => ({}) },
})

const flash = computed(() => usePage().props.flash?.success)
const f = reactive({ ...props.filters })
let timer = null
const load = () => {
    const query = Object.fromEntries(Object.entries(f).filter(([, v]) => v))
    router.get(route('idcards.history'), query, { preserveState: true, preserveScroll: true, replace: true })
}
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(load, 350) })
onBeforeUnmount(() => clearTimeout(timer))

const voiding = ref(null)
const reason = ref('')
const doVoid = () => router.post(route('idcards.void', voiding.value.id), { reason: reason.value }, { preserveScroll: true, onSuccess: () => { voiding.value = null; reason.value = '' } })

const badge = { valid: 'border-green-300 text-green-700', expired: 'border-amber-300 text-amber-700', void: 'border-red-300 text-red-700' }
const word = { valid: 'Valid', expired: 'Expired', void: 'Cancelled' }
const input = 'h-9 w-full rounded-md border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'
const label = 'mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400'
const small = 'rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800'
</script>

<template>
    <Head title="ID Card History" />

    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:py-7">
                <nav class="mb-2 text-xs text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">ID Card / <span class="font-medium text-slate-700 dark:text-slate-200">ID Card History</span></nav>
                <header class="mb-4 border-b border-slate-200 pb-4 dark:border-slate-800">
                    <h1 class="text-xl font-semibold text-slate-900 dark:text-white">ID Card History</h1>
                    <p class="mt-1 text-sm text-slate-500">Every card that was issued. View or reprint it as it was, or cancel a lost or wrong one.</p>
                </header>

                <div v-if="flash" class="mb-4 rounded-md border border-l-4 border-slate-200 border-l-green-600 bg-white px-4 py-3 text-sm dark:border-slate-700 dark:border-l-green-500 dark:bg-slate-900" role="status">{{ flash }}</div>

                <section class="mb-3 grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-3 dark:border-slate-800 dark:bg-slate-900">
                    <div><label :class="label" for="q">Search serial, ID or name</label><input id="q" v-model="f.q" type="search" :class="input" /></div>
                    <div><label :class="label" for="type">For</label><select id="type" v-model="f.type" :class="input" @change="load"><option value="">Everyone</option><option v-for="(n, k) in TYPES" :key="k" :value="k">{{ n }}</option></select></div>
                    <div><label :class="label" for="status">Status</label><select id="status" v-model="f.status" :class="input" @change="load"><option value="">All</option><option v-for="(n, k) in word" :key="k" :value="k">{{ n }}</option></select></div>
                </section>

                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                    <ul class="divide-y divide-slate-200 md:hidden dark:divide-slate-800">
                        <li v-for="c in cards.data" :key="c.id" :class="['space-y-2 p-3 text-sm', c.status === 'void' ? 'opacity-60' : '']">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0"><div class="font-medium">{{ c.name }}</div><div class="text-xs text-slate-500">{{ c.code }} · {{ c.detail }}</div></div>
                                <span :class="['flex-none rounded border px-1.5 text-xs', badge[c.status]]">{{ word[c.status] }}</span>
                            </div>
                            <div class="text-xs text-slate-500"><span class="font-mono">{{ c.serial }}</span> · {{ TYPES[c.type] }} · {{ c.issued }}<template v-if="c.valid_until"> – {{ c.valid_until }}</template></div>
                            <div v-if="c.status !== 'void'" class="flex flex-wrap items-center gap-2">
                                <Link :href="route('idcards.print', { batch: c.batch_id, card: c.id })" :class="small">View / Print</Link>
                                <Link :href="route('idcards.print', c.batch_id)" :class="small">Batch</Link>
                                <button v-if="can.issue" type="button" class="ml-auto text-xs font-medium text-red-700" @click="voiding = c; reason = ''">Cancel</button>
                            </div>
                        </li>
                        <li v-if="!cards.data.length" class="px-4 py-10 text-center text-sm text-slate-500">No ID card found.</li>
                    </ul>
                    <div class="hidden overflow-x-auto md:block">
                        <table class="w-full min-w-[900px] text-sm">
                            <thead class="bg-slate-100 text-left text-xs font-semibold uppercase tracking-wide text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                <tr><th class="px-3 py-2.5">Serial</th><th class="px-3 py-2.5">Person</th><th class="px-3 py-2.5">For</th><th class="px-3 py-2.5">Design</th><th class="px-3 py-2.5">Issued</th><th class="px-3 py-2.5">Valid until</th><th class="px-3 py-2.5 text-right">Prints</th><th class="px-3 py-2.5">Status</th><th class="px-3 py-2.5"></th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                                <tr v-for="c in cards.data" :key="c.id" :class="c.status === 'void' ? 'opacity-60' : ''">
                                    <td class="px-3 py-2 font-mono text-xs">{{ c.serial }}</td>
                                    <td class="px-3 py-2"><div class="font-medium">{{ c.name }}</div><div class="text-xs text-slate-500">{{ c.code }} · {{ c.detail }}</div></td>
                                    <td class="px-3 py-2">{{ TYPES[c.type] }}</td>
                                    <td class="px-3 py-2">{{ c.design }}</td>
                                    <td class="px-3 py-2"><div>{{ c.issued }}</div><div class="text-xs text-slate-500">{{ c.by }}</div></td>
                                    <td class="px-3 py-2">{{ c.valid_until || '—' }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums">{{ c.prints }}</td>
                                    <td class="px-3 py-2"><span :class="['rounded border px-1.5 text-xs', badge[c.status]]" :title="c.void_reason || ''">{{ word[c.status] }}</span></td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right">
                                        <template v-if="c.status !== 'void'">
                                            <Link :href="route('idcards.print', { batch: c.batch_id, card: c.id })" :class="small">View / Print</Link>
                                            <Link :href="route('idcards.print', c.batch_id)" :class="[small, 'ml-1']" title="All cards issued together with this one">Batch</Link>
                                            <button v-if="can.issue" type="button" class="ml-2 text-xs font-medium text-red-700 hover:underline" @click="voiding = c; reason = ''">Cancel</button>
                                        </template>
                                    </td>
                                </tr>
                                <tr v-if="!cards.data.length"><td colspan="9" class="px-4 py-10 text-center text-slate-500">No ID card found.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-if="voiding" class="border-t border-slate-200 p-3 dark:border-slate-800">
                        <label :class="label" for="vr">Why is {{ voiding.serial }} ({{ voiding.name }}) being cancelled?</label>
                        <div class="flex flex-wrap gap-2 sm:flex-nowrap">
                            <input id="vr" v-model="reason" type="text" maxlength="255" placeholder="Lost, wrong information…" :class="input" />
                            <button type="button" :disabled="!reason.trim()" class="h-9 flex-none rounded-md bg-red-700 px-3 text-sm font-semibold text-white disabled:opacity-50" @click="doVoid">Cancel card</button>
                            <button type="button" class="h-9 flex-none rounded-md border border-slate-300 px-3 text-sm dark:border-slate-700" @click="voiding = null">Close</button>
                        </div>
                    </div>
                    <div v-if="cards.links && cards.links.length > 3" class="flex flex-wrap justify-center gap-1 border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                        <template v-for="(link, i) in cards.links" :key="i">
                            <span v-if="link.url === null" class="rounded-md border border-slate-200 px-3 py-1.5 text-sm text-slate-300 dark:border-slate-800" v-html="link.label"></span>
                            <Link v-else :href="link.url" preserve-scroll preserve-state :class="['rounded-md border px-3 py-1.5 text-sm font-medium', link.active ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-300 dark:border-slate-700']" v-html="link.label" />
                        </template>
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
