<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'
import { reactive } from 'vue'

const props = defineProps({ filters: Object, receipts: Object, total: [String, Number], can: Object })
const f = reactive({ ...props.filters })
let timer = null
const go = () => { clearTimeout(timer); timer = setTimeout(() => router.get(route('fee.receipts'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true }), 350) }
</script>

<template>
    <Shell title="Receipts" :subtitle="`Valid receipts listed: ৳ ${total}`">
        <div class="mb-3 flex flex-wrap items-end gap-2">
            <label><span class="field-label">From</span><input v-model="f.from" type="date" class="field !w-40" :disabled="!!f.q" @change="go"></label>
            <label><span class="field-label">To</span><input v-model="f.to" type="date" class="field !w-40" :disabled="!!f.q" @change="go"></label>
            <label><span class="field-label">Receipt no or student (all dates)</span><input v-model="f.q" type="search" class="field !w-64" @input="go"></label>
            <label><span class="field-label">Status</span><select v-model="f.status" class="field !w-36" @change="go"><option value="">All</option><option value="posted">Valid</option><option value="cancelled">Cancelled</option></select></label>
        </div>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[760px]"><thead><tr><th>Receipt</th><th>Date</th><th>Student</th><th class="text-right">Amount</th><th>Collected by</th><th>Status</th></tr></thead>
                <tbody><tr v-for="r in receipts.data" :key="r.id">
                    <td><Link :href="route('fee.receipt', r.id)" class="font-semibold text-brand-700 hover:underline">{{ r.receipt_no }}</Link></td><td>{{ r.date }}</td><td>{{ r.name }}<span class="block text-xs text-slate-500">{{ r.code }}</span></td>
                    <td class="text-right tabular-nums" :class="r.status === 'cancelled' && 'line-through'">{{ r.total }}</td><td>{{ r.collector }}</td>
                    <td><span class="badge" :class="r.status === 'cancelled' ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-900'">{{ r.status === 'cancelled' ? 'Cancelled' : 'Valid' }}</span><span v-if="r.waiting" class="badge ml-1 bg-yellow-100 text-yellow-900">Request waiting</span><span v-if="r.reprints" class="ml-1 text-xs text-slate-500">reprinted {{ r.reprints }}×</span></td></tr>
                    <tr v-if="!receipts.data.length"><td colspan="6" class="py-6 text-center text-slate-500">No receipt here.</td></tr></tbody></table>
        </div>
        <nav v-if="receipts.last_page > 1" class="mt-3 flex flex-wrap gap-1" aria-label="Pages"><component :is="l.url ? Link : 'span'" v-for="(l, i) in receipts.links" :key="i" :href="l.url" class="rounded border px-3 py-1 text-sm" :class="l.active ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-200'" v-html="l.label" /></nav>
    </Shell>
</template>
