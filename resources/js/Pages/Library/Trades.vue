<script setup>
import Frame from '@/Components/Library/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useLibFilters } from '@/library/filters'
import { input, label, money, panel, primary, select } from '@/library/ui'

const props = defineProps({ kind: String, tab: String, rows: Object, filters: Object, can: Object })
const sale = computed(() => props.kind === 'sale')
const f = useLibFilters('lib.trades', { kind: props.kind }, props.filters)
const tabs = computed(() => [{ label: sale.value ? 'Sales' : 'Purchases', href: route('lib.trades', { kind: props.kind }), active: props.tab === 'invoices' }, { label: sale.value ? 'Sales returns' : 'Purchase returns', href: route('lib.trades', { kind: props.kind, tab: 'returns' }), active: props.tab === 'returns' }])
</script>

<template>
    <Frame scope="business" :title="sale ? 'Book Sales' : 'Book Purchases'" :subtitle="sale ? 'Sell books to students, teachers, guardians and others. Stock goes down by itself.' : 'Buy books from suppliers. Stock goes up by itself.'" :tabs="tabs">
        <template #actions><Link v-if="can.manage" :href="route('lib.trades.create', kind)" :class="primary">+ New {{ sale ? 'sale' : 'purchase' }}</Link></template>
        <section :class="[panel, 'mb-3 grid grid-cols-2 gap-3 p-4 md:grid-cols-5']">
            <div class="col-span-2"><label :class="label" for="ts">Search invoice or {{ sale ? 'customer' : 'supplier' }}</label><input id="ts" v-model="f.search" type="search" :class="input" /></div>
            <div v-if="tab === 'invoices'"><label :class="label" for="tst">Payment</label><select id="tst" v-model="f.status" :class="select"><option value="">All</option><option value="due">Has due</option><option value="paid">Fully paid</option></select></div>
            <div><label :class="label" for="tf">From</label><input id="tf" v-model="f.from" type="date" :class="input" /></div><div><label :class="label" for="tt">To</label><input id="tt" v-model="f.to" type="date" :class="input" /></div>
        </section>
        <div :class="[panel, 'overflow-x-auto']">
            <table v-if="tab === 'invoices'" class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800/50"><tr><th class="px-3 py-2">Invoice</th><th class="px-3 py-2">Date</th><th class="px-3 py-2">{{ sale ? 'Customer' : 'Supplier' }}</th><th class="px-3 py-2 text-right">Total</th><th class="px-3 py-2 text-right">Returned</th><th class="px-3 py-2 text-right">Paid</th><th class="px-3 py-2 text-right">Due</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800"><tr v-for="t in rows.data" :key="t.id" class="whitespace-nowrap">
                    <td class="px-3 py-2"><Link :href="route('lib.trades.show', t.id)" class="font-mono text-xs text-brand-700 hover:underline dark:text-brand-300">{{ t.no }}</Link></td><td class="px-3 py-2 text-slate-500">{{ t.date }}</td><td class="px-3 py-2">{{ t.party || (sale ? 'Walk-in' : '—') }}</td>
                    <td class="px-3 py-2 text-right tabular-nums">{{ money(t.total) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ money(t.returned) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ money(t.paid) }}</td>
                    <td :class="['px-3 py-2 text-right font-semibold tabular-nums', t.due > 0 ? 'text-amber-600' : 'text-emerald-600']">{{ money(t.due) }}</td></tr></tbody>
            </table>
            <table v-else class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800/50"><tr><th class="px-3 py-2">Return</th><th class="px-3 py-2">Date</th><th class="px-3 py-2">Invoice</th><th class="px-3 py-2">{{ sale ? 'Customer' : 'Supplier' }}</th><th class="px-3 py-2 text-right">Value</th><th class="px-3 py-2 text-right">Money given back</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800"><tr v-for="r in rows.data" :key="r.id" class="whitespace-nowrap"><td class="px-3 py-2 font-mono text-xs">{{ r.no }}</td><td class="px-3 py-2 text-slate-500">{{ r.date }}</td>
                    <td class="px-3 py-2"><Link :href="route('lib.trades.show', r.trade_id)" class="font-mono text-xs text-brand-700 hover:underline">{{ r.trade_no }}</Link></td><td class="px-3 py-2">{{ r.party || '—' }}</td><td class="px-3 py-2 text-right tabular-nums">{{ money(r.total) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ money(r.refunded) }}</td></tr></tbody>
            </table>
            <p v-if="!rows.data.length" class="px-4 py-10 text-center text-sm text-slate-500">Nothing matches.</p>
        </div>
        <Pager :page="rows" />
    </Frame>
</template>
