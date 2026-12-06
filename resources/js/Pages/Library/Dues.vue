<script setup>
import Frame from '@/Components/Library/Frame.vue'
import Modal from '@/Components/Library/Modal.vue'
import Pager from '@/Components/Pager.vue'
import { Link, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useLibFilters } from '@/library/filters'
import { input, label, money, panel, plain, primary, select, small } from '@/library/ui'

const props = defineProps({ side: String, filters: Object, totalDue: Number, rows: Object, methods: Array, can: Object })
const rec = computed(() => props.side === 'receivable')
const f = useLibFilters('lib.dues', {}, props.filters)
const tabs = computed(() => [{ label: 'Customers owe us', href: route('lib.dues'), active: rec.value }, { label: 'We owe suppliers', href: route('lib.dues', { side: 'payable' }), active: !rec.value }])
const today = new Date().toISOString().slice(0, 10)
const paying = ref(null)
const form = useForm({ amount: 0, method_id: props.methods[0]?.id ?? '', paid_on: today, note: '' })
const open = (t) => { form.clearErrors(); form.amount = t.due; paying.value = t }
const save = () => form.post(route('lib.trades.pay', paying.value.id), { preserveScroll: true, onSuccess: () => { paying.value = null } })
</script>

<template>
    <Frame scope="business" title="Due & Payment Collection" subtitle="Invoices with money still to be paid. Partial payments are fine." :tabs="tabs">
        <div :class="[panel, 'mb-3 p-4']"><p class="text-xs text-slate-500">{{ rec ? 'Total owed by customers' : 'Total owed to suppliers' }}</p><p class="text-2xl font-semibold tabular-nums text-amber-600">{{ money(totalDue) }}</p></div>
        <section :class="[panel, 'mb-3 grid grid-cols-2 gap-3 p-4 md:grid-cols-4']">
            <div class="col-span-2"><label :class="label" for="qs">Search invoice, name or phone</label><input id="qs" v-model="f.search" type="search" :class="input" /></div>
            <div><label :class="label" for="qf">From</label><input id="qf" v-model="f.from" type="date" :class="input" /></div><div><label :class="label" for="qt">To</label><input id="qt" v-model="f.to" type="date" :class="input" /></div>
        </section>
        <div :class="[panel, 'overflow-x-auto']">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800/50"><tr><th class="px-3 py-2">Invoice</th><th class="px-3 py-2">Date</th><th class="px-3 py-2">{{ rec ? 'Customer' : 'Supplier' }}</th><th class="px-3 py-2 text-right">Total</th><th class="px-3 py-2 text-right">Paid</th><th class="px-3 py-2 text-right">Due</th><th class="px-3 py-2"></th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800"><tr v-for="t in rows.data" :key="t.id" class="whitespace-nowrap">
                    <td class="px-3 py-2"><Link :href="route('lib.trades.show', t.id)" class="font-mono text-xs text-brand-700 hover:underline dark:text-brand-300">{{ t.no }}</Link></td><td class="px-3 py-2 text-slate-500">{{ t.date }}</td><td class="px-3 py-2">{{ t.party || '—' }} <span class="text-xs text-slate-500">{{ t.phone }}</span></td>
                    <td class="px-3 py-2 text-right tabular-nums">{{ money(t.total - t.returned) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ money(t.paid) }}</td><td class="px-3 py-2 text-right font-semibold tabular-nums text-amber-600">{{ money(t.due) }}</td>
                    <td class="px-3 py-2 text-right"><button v-if="can.manage" type="button" :class="small" @click="open(t)">{{ rec ? 'Collect' : 'Pay' }}</button></td></tr></tbody>
            </table>
            <p v-if="!rows.data.length" class="px-4 py-10 text-center text-sm text-slate-500">No dues. 🎉</p>
        </div>
        <Pager :page="rows" />
        <Modal v-if="paying" :title="(rec ? 'Collect for ' : 'Pay for ') + paying.no" @close="paying = null">
            <form class="grid gap-3" @submit.prevent="save">
                <label><span :class="label">Amount * (due {{ money(paying.due) }})</span><input v-model="form.amount" type="number" min="0.01" :max="paying.due" step="0.01" required :class="input" /><span v-if="form.errors.amount" class="text-xs text-red-600">{{ form.errors.amount }}</span></label>
                <div class="grid grid-cols-2 gap-3"><label><span :class="label">Method *</span><select v-model="form.method_id" :class="select"><option v-for="m in methods" :key="m.id" :value="m.id">{{ m.name }}</option></select></label><label><span :class="label">Date *</span><input v-model="form.paid_on" type="date" :max="today" required :class="input" /></label></div>
                <label><span :class="label">Note</span><input v-model="form.note" maxlength="250" :class="input" /></label>
                <div class="flex justify-end gap-2"><button type="button" :class="plain" @click="paying = null">Cancel</button><button type="submit" :class="primary" :disabled="form.processing">Save</button></div>
            </form>
        </Modal>
    </Frame>
</template>
