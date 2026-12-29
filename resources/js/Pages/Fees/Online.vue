<script setup>
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { button, empty, field, label, panel, primary } from '@/lib/ui'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({ filters: Object, statuses: Object, rows: Object, sum: Object, attention: Number, setup: Object, can: Object })

const filters = useFilters('fee.online', props.filters)
const filtered = computed(() => Object.values(filters).some((v) => v !== ''))
const clear = () => Object.keys(filters).forEach((k) => { filters[k] = '' })
const money = (v) => `৳ ${Number(v ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`

// the gateway's settings: open at once while nothing is switched on
const settings = ref(props.setup?.mode === 'off')
const form = useForm({ mode: props.setup?.mode ?? 'off', test_id: props.setup?.test_id ?? '', test_password: '', live_id: props.setup?.live_id ?? '', live_password: '' })
const save = () => form.put(route('fee.online.setup'), { preserveScroll: true, onSuccess: () => { form.test_password = ''; form.live_password = '' } })
const MODES = [['off', 'Off', 'Students cannot pay online.'], ['test', 'Test', 'Only you see the page. No real money.'], ['live', 'Live', 'Every student can pay.']]
const mode = computed(() => ({ off: ['Off', 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200'], test: ['Test', 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'], live: ['Live', 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200'] })[props.setup?.mode])

const COLOURS = { paid: 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200', attention: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300', checking: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' }
const colour = (s) => COLOURS[s] ?? 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200'

const open = ref(null)
const fix = useForm({ how: 'retry', note: '' })
const start = (row) => { open.value = row; fix.reset(); fix.clearErrors() }
const HOW = [['retry', 'Make the receipt', 'For the fees the student chose. Use this after the cause is put right.'], ['place', 'Put it on the present dues', 'Oldest first; anything left over is kept as an advance.'], ['refund', 'It was refunded', 'Give the money back in the SSLCommerz panel first, then mark it here.']]
const resolve = () => fix.post(route('fee.online.resolve', open.value.id), { preserveScroll: true, preserveState: true, onSuccess: () => { open.value = null } })
const problems = computed(() => Object.values(fix.errors))
</script>

<template>
    <Head title="Online Payments" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <header class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 class="flex items-center gap-2 text-lg font-bold text-slate-900 dark:text-white">Online Payments <span v-if="mode" class="rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="mode[1]">{{ mode[0] }}</span></h1>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Fees students paid on the website through SSLCommerz. Receipts are made by themselves.</p>
                    </div>
                    <div v-if="setup" class="flex gap-2">
                        <a :href="setup.page" target="_blank" rel="noopener" :class="[button, 'inline-flex items-center']">View page</a>
                        <button type="button" :class="button" :aria-expanded="settings" @click="settings = !settings">⚙ Gateway settings</button>
                    </div>
                </header>

                <form v-if="setup && settings" :class="[panel, 'space-y-4']" @submit.prevent="save">
                    <p v-if="!setup.year" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300">No fiscal year is open for today, so no receipt can be made. Open one under Accounts → Fiscal Years first.</p>
                    <fieldset class="grid gap-2 sm:grid-cols-3">
                        <legend :class="label">Online payment</legend>
                        <label v-for="[key, name, about] in MODES" :key="key" class="flex cursor-pointer items-start gap-3 rounded-lg border p-3" :class="form.mode === key ? 'border-brand-600 bg-brand-50 dark:bg-slate-800' : 'border-slate-200 dark:border-slate-700'">
                            <input v-model="form.mode" type="radio" :value="key" class="mt-0.5 text-brand-700 focus:ring-brand-600"><span><span class="block text-sm font-semibold">{{ name }}</span><span class="text-xs text-slate-500 dark:text-slate-400">{{ about }}</span></span>
                        </label>
                    </fieldset>
                    <div class="grid gap-4 lg:grid-cols-2">
                        <fieldset v-for="[kind, title, about] in [['live', 'Live store', 'From SSLCommerz once the merchant account is approved.'], ['test', 'Test store (sandbox)', 'Free, from developer.sslcommerz.com.']]" :key="kind" class="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                            <legend class="px-1 text-sm font-semibold">{{ title }}</legend>
                            <p class="mb-3 text-xs text-slate-500 dark:text-slate-400">{{ about }}</p>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label><span :class="label">Store ID</span><input v-model="form[`${kind}_id`]" type="text" maxlength="100" autocomplete="off" :class="field"><span v-if="form.errors[`${kind}_id`]" class="text-xs text-red-600 dark:text-red-400">{{ form.errors[`${kind}_id`] }}</span></label>
                                <label><span :class="label">Store password</span><input v-model="form[`${kind}_password`]" type="password" maxlength="200" autocomplete="new-password" :placeholder="setup[`has_${kind}_password`] ? 'Saved (type to change)' : ''" :class="field"><span v-if="form.errors[`${kind}_password`]" class="text-xs text-red-600 dark:text-red-400">{{ form.errors[`${kind}_password`] }}</span></label>
                            </div>
                        </fieldset>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs text-slate-500 dark:text-slate-400">The store password is not the password of the SSLCommerz panel. It is kept encrypted and checked with SSLCommerz when you save.</p>
                        <button type="submit" :class="primary" :disabled="form.processing">{{ form.processing ? 'Checking…' : 'Save' }}</button>
                    </div>
                </form>

                <button v-if="attention" type="button" class="w-full rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-left text-sm font-semibold text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300" @click="filters.status = 'attention'">{{ attention }} payment(s) arrived but have no receipt yet. Show them →</button>

                <dl class="grid gap-3 sm:grid-cols-3">
                    <div :class="panel"><dt :class="label">Paid</dt><dd class="text-lg font-bold tabular-nums">{{ Number(sum.n).toLocaleString('en-IN') }}</dd></div>
                    <div :class="panel"><dt :class="label">Amount received</dt><dd class="text-lg font-bold tabular-nums">{{ money(sum.amount) }}</dd></div>
                    <div :class="panel"><dt :class="label">Kept by the gateway (enter it as an expense)</dt><dd class="text-lg font-bold tabular-nums">{{ money(sum.charge) }}</dd></div>
                </dl>

                <section :class="panel">
                    <div class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-[2fr_1fr_1fr_1fr_auto]">
                        <label class="col-span-2 md:col-span-4 xl:col-span-1"><span :class="label">Search</span><input v-model="filters.search" type="search" maxlength="60" placeholder="Student, ID or transaction no…" :class="field"></label>
                        <label><span :class="label">From</span><input v-model="filters.from" type="date" :class="field"></label>
                        <label><span :class="label">To</span><input v-model="filters.to" type="date" :class="field"></label>
                        <label><span :class="label">Status</span><select v-model="filters.status" :class="field"><option value="">All</option><option v-for="(name, key) in statuses" :key="key" :value="key">{{ name }}</option></select></label>
                        <div class="flex items-end"><button type="button" :class="[button, 'w-full whitespace-nowrap']" :disabled="!filtered" @click="clear">Clear filters</button></div>
                    </div>
                </section>

                <section v-if="rows.data.length" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                        <li v-for="row in rows.data" :key="row.id" class="grid gap-x-4 gap-y-2 p-3 text-sm sm:px-4 md:grid-cols-[minmax(0,1.3fr)_minmax(0,1.4fr)_8rem_9rem_8rem] md:items-center">
                            <div class="min-w-0"><p class="break-words font-semibold text-slate-900 dark:text-white">{{ row.student }}</p><p class="text-xs text-slate-500 dark:text-slate-400">{{ row.code }} · {{ row.class }}</p></div>
                            <div class="min-w-0 text-xs text-slate-500 dark:text-slate-400"><p>{{ row.at }}<template v-if="row.card"> · {{ row.card }}</template></p><p class="break-all font-mono">{{ row.tran_id }}</p><p v-if="row.problem || row.note" class="mt-0.5 text-red-700 dark:text-red-400">{{ [row.problem, row.note].filter(Boolean).join(' · ') }}</p></div>
                            <div class="md:text-right"><p class="font-bold tabular-nums">{{ money(row.amount) }}</p><p v-if="Number(row.charge)" class="text-xs text-slate-500 dark:text-slate-400">charge {{ money(row.charge) }}</p></div>
                            <div class="flex flex-wrap gap-1"><span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="colour(row.status)">{{ statuses[row.status] }}</span><span v-if="row.test" class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-950 dark:text-amber-300">Test</span></div>
                            <div class="md:text-right"><Link v-if="row.receipt" :href="route('fee.receipt', row.receipt.id)" class="font-semibold text-brand-700 hover:underline dark:text-brand-300">{{ row.receipt.receipt_no }}</Link><button v-else-if="row.status === 'attention' && !row.test && can.resolve" type="button" :class="[button, 'w-full']" @click="start(row)">Resolve</button></div>
                        </li>
                    </ul>
                </section>
                <p v-else :class="empty">{{ filtered ? 'Nothing matches these filters.' : 'No online payment yet.' }}</p>
                <Pager :page="rows" />
            </div>
        </div>

        <div v-if="open" class="fixed inset-0 z-[80] flex items-end justify-center bg-black/60 sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-label="Resolve payment" @keydown.esc="open = null">
            <form class="w-full max-w-lg space-y-4 rounded-t-2xl bg-white p-4 text-slate-800 shadow-2xl sm:rounded-2xl dark:bg-slate-900 dark:text-slate-200" @submit.prevent="resolve">
                <div><h2 class="font-semibold text-slate-900 dark:text-white">{{ open.student }} · {{ money(open.amount) }}</h2><p class="mt-1 text-sm text-red-700 dark:text-red-400">{{ open.problem }}</p></div>
                <ul v-if="problems.length" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"><li v-for="e in problems" :key="e">{{ e }}</li></ul>
                <label v-for="[key, name, about] in HOW" :key="key" class="flex cursor-pointer items-start gap-3 rounded-lg border p-3" :class="fix.how === key ? 'border-brand-600 bg-brand-50 dark:bg-slate-800' : 'border-slate-200 dark:border-slate-700'">
                    <input v-model="fix.how" type="radio" :value="key" class="mt-0.5 text-brand-700 focus:ring-brand-600"><span><span class="block text-sm font-semibold">{{ name }}</span><span class="text-xs text-slate-500 dark:text-slate-400">{{ about }}</span></span>
                </label>
                <label class="block"><span :class="label">Note{{ fix.how === 'refund' ? ' *' : '' }}</span><input v-model="fix.note" type="text" maxlength="255" :required="fix.how === 'refund'" :class="field"></label>
                <footer class="flex justify-end gap-2"><button type="button" :class="button" @click="open = null">Cancel</button><button type="submit" :class="primary" :disabled="fix.processing">{{ fix.processing ? 'Saving…' : 'Save' }}</button></footer>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
