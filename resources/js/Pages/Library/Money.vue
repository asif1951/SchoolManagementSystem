<script setup>
import Frame from '@/Components/Library/Frame.vue'
import Modal from '@/Components/Library/Modal.vue'
import Pager from '@/Components/Pager.vue'
import { Link, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { act, useLibFilters } from '@/library/filters'
import { input, label, money, panel, plain, primary, select, small } from '@/library/ui'

const props = defineProps({ tab: String, filters: Object, kinds: Object, totals: Object, balances: Array, methods: Array, heads: Array, rows: Object, can: Object })
const f = useLibFilters('lib.money', {}, props.filters)
const tabs = computed(() => [['all', 'Cash book'], ['income', 'Income'], ['expense', 'Expenses']].map(([k, n]) => ({ label: n, href: route('lib.money', { tab: k }), active: props.tab === k })))
const today = new Date().toISOString().slice(0, 10)
const adding = ref(null)
const form = useForm({ kind: 'income', term_id: '', amount: '', paid_on: today, method_id: props.methods[0]?.id ?? '', note: '' })
const myHeads = computed(() => props.heads.filter((h) => h.kind === (adding.value || 'income')))
const visibleHeads = computed(() => props.tab === 'all' ? props.heads : props.heads.filter((h) => h.kind === props.tab))
const open = (kind) => { form.clearErrors(); Object.assign(form, { kind, term_id: '', amount: '', paid_on: today, note: '' }); adding.value = kind }
const save = () => form.post(route('lib.money.store'), { preserveScroll: true, onSuccess: () => { adding.value = null } })
const remove = (p) => { if (confirm(`Delete ${p.no}?`)) act('delete', route('lib.money.destroy', p.id)) }
</script>

<template>
    <Frame scope="business" title="Income, Expenses & Cash" subtitle="Every taka that comes in or goes out of the bookshop." :tabs="tabs">
        <template #actions>
            <template v-if="can.manage"><button type="button" :class="plain" @click="open('income')">+ Income</button><button type="button" :class="primary" @click="open('expense')">+ Expense</button></template>
        </template>

        <div class="mb-3 grid grid-cols-2 gap-3 md:grid-cols-4">
            <div :class="[panel, 'p-4']"><p class="text-xs text-slate-500">Money in</p><p class="text-xl font-semibold tabular-nums text-emerald-600">{{ money(totals.in) }}</p></div>
            <div :class="[panel, 'p-4']"><p class="text-xs text-slate-500">Money out</p><p class="text-xl font-semibold tabular-nums text-red-600">{{ money(totals.out) }}</p></div>
            <div v-for="b in balances" :key="b.id" :class="[panel, 'p-4']"><p class="text-xs text-slate-500">{{ b.name }} balance (all time)</p><p class="text-xl font-semibold tabular-nums">{{ money(b.balance) }}</p></div>
        </div>

        <section :class="[panel, 'mb-3 grid grid-cols-2 gap-3 p-4 md:grid-cols-6']">
            <div class="col-span-2"><label :class="label" for="ms">Search no, note or name</label><input id="ms" v-model="f.search" type="search" :class="input" /></div>
            <div v-if="tab !== 'all'"><label :class="label" for="mh">Head</label><select id="mh" v-model="f.term_id" :class="select"><option value="">All</option><option v-for="h in visibleHeads" :key="h.id" :value="h.id">{{ h.name }}</option></select></div>
            <div><label :class="label" for="mm">Method</label><select id="mm" v-model="f.method_id" :class="select"><option value="">All</option><option v-for="m in methods" :key="m.id" :value="m.id">{{ m.name }}</option></select></div>
            <div><label :class="label" for="mf">From</label><input id="mf" v-model="f.from" type="date" :class="input" /></div><div><label :class="label" for="mt">To</label><input id="mt" v-model="f.to" type="date" :class="input" /></div>
        </section>

        <div :class="[panel, 'overflow-x-auto']">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800/50"><tr><th class="px-3 py-2">No</th><th class="px-3 py-2">Date</th><th class="px-3 py-2">What</th><th class="px-3 py-2">Party / note</th><th class="px-3 py-2">Method</th><th class="px-3 py-2 text-right">Amount</th><th class="px-3 py-2"></th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800"><tr v-for="p in rows.data" :key="p.id" class="whitespace-nowrap">
                    <td class="px-3 py-2 font-mono text-xs">{{ p.no }}</td><td class="px-3 py-2 text-slate-500">{{ p.date }}</td><td class="px-3 py-2">{{ kinds[p.kind] }}<span v-if="p.head" class="text-xs text-slate-500"> · {{ p.head }}</span></td>
                    <td class="px-3 py-2 text-xs text-slate-600 dark:text-slate-400">{{ p.party }} <Link v-if="p.invoice" :href="route('lib.trades.show', p.invoice_id)" class="font-mono text-brand-700 hover:underline">{{ p.invoice }}</Link> {{ p.kind === 'income' || p.kind === 'expense' ? p.note : '' }}</td><td class="px-3 py-2">{{ p.method }}</td>
                    <td :class="['px-3 py-2 text-right font-semibold tabular-nums', p.direction === 'in' ? 'text-emerald-600' : 'text-red-600']">{{ p.direction === 'in' ? '+' : '−' }}{{ money(p.amount) }}</td>
                    <td class="px-3 py-2 text-right"><button v-if="can.manage && (p.kind === 'income' || p.kind === 'expense')" type="button" :class="[small, 'text-red-700']" @click="remove(p)">Delete</button></td></tr></tbody>
            </table>
            <p v-if="!rows.data.length" class="px-4 py-10 text-center text-sm text-slate-500">No entry matches.</p>
        </div>
        <Pager :page="rows" />

        <Modal v-if="adding" :title="adding === 'income' ? 'Record income' : 'Record expense'" @close="adding = null">
            <form class="grid gap-3" @submit.prevent="save">
                <label><span :class="label">Head * <Link :href="route('lib.terms', { kind: adding })" class="text-brand-700 underline">(add more)</Link></span><select v-model="form.term_id" required :class="select"><option value="">Choose…</option><option v-for="h in myHeads" :key="h.id" :value="h.id">{{ h.name }}</option></select><span v-if="form.errors.term_id" class="text-xs text-red-600">{{ form.errors.term_id }}</span></label>
                <div class="grid grid-cols-2 gap-3">
                    <label><span :class="label">Amount *</span><input v-model="form.amount" type="number" min="0.01" step="0.01" required :class="input" /><span v-if="form.errors.amount" class="text-xs text-red-600">{{ form.errors.amount }}</span></label>
                    <label><span :class="label">Date *</span><input v-model="form.paid_on" type="date" :max="today" required :class="input" /></label>
                    <label><span :class="label">Method *</span><select v-model="form.method_id" required :class="select"><option v-for="m in methods" :key="m.id" :value="m.id">{{ m.name }}</option></select></label>
                </div>
                <label><span :class="label">Note</span><input v-model="form.note" maxlength="250" :class="input" /></label>
                <div class="flex justify-end gap-2"><button type="button" :class="plain" @click="adding = null">Cancel</button><button type="submit" :class="primary" :disabled="form.processing">Save</button></div>
            </form>
        </Modal>
    </Frame>
</template>
