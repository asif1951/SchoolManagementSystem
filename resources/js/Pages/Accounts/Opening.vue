<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'

const props = defineProps({ years: Array, yearId: Number, closed: Boolean, opening: Object, accounts: Array, can: Object })
const types = { asset: 'Assets', liability: 'Liabilities', equity: 'Fund / Equity', income: 'Income', expense: 'Expenses' }
const values = reactive({})
const original = ref('')
const snapshot = () => JSON.stringify(Object.fromEntries(Object.entries(values).filter(([, v]) => v.debit || v.credit)))
watch(() => [props.yearId, props.opening], () => {
    Object.keys(values).forEach((k) => delete values[k])
    for (const a of props.accounts) values[a.id] = { debit: props.opening.lines[a.id]?.debit ?? '', credit: props.opening.lines[a.id]?.credit ?? '' }
    original.value = snapshot()
}, { immediate: true })
const readonly = computed(() => !props.can.setup || props.closed || props.opening.source === 'carried')
const paisa = (v) => { const t = String(v ?? '').trim(); return t === '' ? 0 : /^\d{1,13}(\.\d{1,2})?$/.test(t) ? Math.round(Number(t) * 100) : NaN }
const totals = computed(() => Object.values(values).reduce((s, v) => ({ debit: s.debit + paisa(v.debit), credit: s.credit + paisa(v.credit) }), { debit: 0, credit: 0 }))
const invalid = computed(() => Number.isNaN(totals.value.debit + totals.value.credit) || Object.values(values).some((v) => paisa(v.debit) > 0 && paisa(v.credit) > 0))
const difference = computed(() => totals.value.debit - totals.value.credit)
const money = (p) => (Number.isNaN(p) ? '—' : (p / 100).toLocaleString('en-IN', { minimumFractionDigits: 2 }))
const hideEmpty = ref(false)
const shown = (type) => props.accounts.filter((a) => a.type === type && (!hideEmpty.value || values[a.id]?.debit || values[a.id]?.credit))
const busy = ref(false)
const save = () => {
    if (!window.confirm(props.opening.source === 'entered' ? 'Replace the opening balances? The earlier entry is reversed and a new one posted.' : 'Post these opening balances?')) return
    const rows = Object.entries(values).filter(([, v]) => v.debit || v.credit).map(([id, v]) => ({ account: Number(id), debit: v.debit || null, credit: v.credit || null }))
    router.post(route('acc.opening.save'), { _method: 'put', year: props.yearId, rows }, { preserveScroll: true, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false } })
}
</script>

<template>
    <Shell title="Opening Balances" subtitle="What each account held on the first day of the year. Debits must equal credits.">
        <template #actions><label><span class="field-label">Fiscal year</span><select class="field !w-48" :value="yearId ?? ''" @change="router.get(route('acc.opening'), { year: $event.target.value })"><option v-for="y in years" :key="y.id" :value="y.id">{{ y.name }}</option></select></label></template>
        <p v-if="!yearId" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">Add a fiscal year first under <Link :href="route('acc.years')" class="font-medium text-brand-700 underline">Fiscal Years</Link>.</p>
        <template v-else>
            <p v-if="opening.source === 'carried'" class="mb-3 rounded-md border border-brand-200 bg-brand-50 px-4 py-2.5 text-sm text-brand-900">Brought forward by closing the year before ({{ opening.voucher }}). They cannot be typed over.</p>
            <p v-else-if="closed" class="mb-3 rounded-md border border-slate-300 bg-slate-100 px-4 py-2.5 text-sm text-slate-700">This year is closed.</p>
            <p v-else-if="opening.source === 'entered'" class="mb-3 text-sm text-slate-600">Posted as <b>{{ opening.voucher }}</b>.</p>
            <label class="mb-2 flex items-center gap-2 text-sm"><input v-model="hideEmpty" type="checkbox"> Show only accounts with a balance</label>
            <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <table class="data-table"><thead><tr><th>Account</th><th class="text-right">Debit (৳)</th><th class="text-right">Credit (৳)</th></tr></thead>
                    <tbody v-for="(label, type) in types" :key="type">
                        <tr v-if="shown(type).length"><th colspan="3" class="bg-slate-50 px-3 py-1.5 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:bg-slate-800">{{ label }}</th></tr>
                        <tr v-for="a in shown(type)" :key="a.id"><td><span class="mr-2 font-mono text-xs text-slate-500">{{ a.code }}</span>{{ a.name_en }}<span class="ml-2 hidden text-xs text-slate-500 sm:inline">{{ a.name_bn }}</span></td>
                            <td v-for="side in ['debit', 'credit']" :key="side" class="!px-1.5 text-right sm:!px-3"><input v-if="values[a.id]" v-model="values[a.id][side]" type="text" inputmode="decimal" class="field ml-auto !h-8 !w-24 !px-1.5 !text-xs text-right tabular-nums sm:!w-36 sm:!px-3 sm:!text-sm" :class="Number.isNaN(paisa(values[a.id][side])) && '!border-red-600'" :disabled="readonly" :aria-label="`${a.name_en} ${side}`"></td></tr>
                    </tbody>
                </table>
            </div>
            <div class="sticky bottom-0 mt-3 flex flex-wrap items-center gap-x-6 gap-y-2 rounded-lg border border-slate-200 bg-white p-3 text-sm shadow-lg dark:border-slate-700 dark:bg-slate-900">
                <span>Debit <b class="tabular-nums">{{ money(totals.debit) }}</b></span><span>Credit <b class="tabular-nums">{{ money(totals.credit) }}</b></span>
                <span class="font-semibold" :class="difference || invalid ? 'text-red-700' : 'text-green-800'" role="status">{{ invalid ? 'Check the red or two-sided amounts' : difference ? `Difference ${money(Math.abs(difference))} on the ${difference > 0 ? 'debit' : 'credit'} side` : 'Balanced ✓' }}</span>
                <span class="flex-1" /><button v-if="!readonly" type="button" class="btn btn-primary" :disabled="busy || invalid || difference !== 0 || snapshot() === original" @click="save">Save opening balances</button>
            </div>
        </template>
    </Shell>
</template>
