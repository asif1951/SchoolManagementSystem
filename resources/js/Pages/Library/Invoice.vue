<script setup>
import Frame from '@/Components/Library/Frame.vue'
import Modal from '@/Components/Library/Modal.vue'
import { Link, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { KIND, input, label, money, panel, plain, primary, select } from '@/library/ui'

const props = defineProps({ trade: Object, items: Array, payments: Array, returns: Array, methods: Array, can: Object, school: String })
const sale = computed(() => props.trade.kind === 'sale')
const today = new Date().toISOString().slice(0, 10)
const modal = ref(null)
const pay = useForm({ amount: props.trade.due, method_id: props.methods[0]?.id ?? '', paid_on: today, note: '' })
const back = useForm({ items: {}, return_date: today, refund: 0, method_id: props.methods[0]?.id ?? '', note: '' })

const openPay = () => { pay.amount = props.trade.due; modal.value = 'pay' }
const openBack = () => { back.items = Object.fromEntries(props.items.map((i) => [i.id, 0])); back.refund = 0; modal.value = 'back' }
const savePay = () => pay.post(route('lib.trades.pay', props.trade.id), { preserveScroll: true, onSuccess: () => { modal.value = null } })
const saveBack = () => back.post(route('lib.trades.return', props.trade.id), { preserveScroll: true, onSuccess: () => { modal.value = null } })
const left = (i) => i.qty - i.returned_qty
const print = () => window.print()
const hasLeft = computed(() => props.items.some((i) => left(i) > 0))
</script>

<template>
    <Frame scope="business" :title="(sale ? 'Sale ' : 'Purchase ') + trade.no" :subtitle="trade.trade_date">
        <template #actions>
            <Link :href="route('lib.trades', trade.kind)" :class="plain">Back to list</Link>
            <button type="button" :class="plain" @click="print">Print</button>
            <button v-if="can.manage && hasLeft" type="button" :class="plain" @click="openBack">Return books</button>
            <button v-if="can.manage && trade.due > 0" type="button" :class="primary" @click="openPay">{{ sale ? 'Collect payment' : 'Pay supplier' }}</button>
        </template>

        <section :class="[panel, 'p-5']">
            <div class="mb-4 flex flex-wrap justify-between gap-3 text-sm">
                <div><p class="font-semibold">{{ school }}</p><p class="text-slate-500">{{ sale ? 'Sales invoice' : 'Purchase invoice' }} · {{ trade.no }}</p></div>
                <div class="sm:text-right"><p class="font-medium">{{ trade.party?.name || (sale ? 'Walk-in customer' : '—') }}</p><p class="text-slate-500">{{ trade.party?.phone }}</p><p class="text-slate-500">{{ trade.party?.address }}</p></div>
            </div>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead class="border-b border-slate-200 text-left text-xs text-slate-500 dark:border-slate-700"><tr><th class="py-2">Book</th><th class="py-2 text-right">Qty</th><th class="py-2 text-right">Returned</th><th class="py-2 text-right">Price</th><th class="py-2 text-right">Amount</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800"><tr v-for="i in items" :key="i.id"><td class="py-2">{{ i.book }} <span class="text-xs text-slate-500">{{ i.code }}</span></td><td class="text-right tabular-nums">{{ i.qty }}</td><td class="text-right tabular-nums">{{ i.returned_qty || '' }}</td><td class="text-right tabular-nums">{{ money(i.price) }}</td><td class="text-right tabular-nums">{{ money(i.amount) }}</td></tr></tbody>
            </table></div>
            <dl class="ml-auto mt-4 w-full max-w-xs space-y-1 text-sm">
                <div class="flex justify-between"><dt>Subtotal</dt><dd class="tabular-nums">{{ money(trade.subtotal) }}</dd></div>
                <div v-if="trade.discount > 0" class="flex justify-between"><dt>Discount</dt><dd class="tabular-nums">−{{ money(trade.discount) }}</dd></div>
                <div class="flex justify-between font-semibold"><dt>Total</dt><dd class="tabular-nums">{{ money(trade.total) }}</dd></div>
                <div v-if="trade.returned > 0" class="flex justify-between"><dt>Returned</dt><dd class="tabular-nums">−{{ money(trade.returned) }}</dd></div>
                <div class="flex justify-between"><dt>Paid</dt><dd class="tabular-nums">{{ money(trade.paid) }}</dd></div>
                <div :class="['flex justify-between border-t border-slate-200 pt-1 font-semibold dark:border-slate-700', trade.due > 0 ? 'text-amber-600' : 'text-emerald-600']"><dt>Due</dt><dd class="tabular-nums">{{ money(trade.due) }}</dd></div>
            </dl>
            <p v-if="trade.note" class="mt-3 text-sm text-slate-500">{{ trade.note }}</p>
        </section>

        <section v-if="payments.length || returns.length" :class="[panel, 'mt-4 p-4 print:hidden']">
            <h2 class="mb-2 text-sm font-semibold">Payments and returns</h2>
            <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                <li v-for="p in payments" :key="'p' + p.id" class="flex justify-between gap-2 py-1.5"><span>{{ p.date }} · {{ KIND[p.kind] }} <span class="text-xs text-slate-500">{{ p.no }} · {{ p.method }}</span></span><span class="tabular-nums">{{ money(p.amount) }}</span></li>
                <li v-for="r in returns" :key="'r' + r.id" class="flex justify-between gap-2 py-1.5"><span>{{ r.return_date }} · Return <span class="text-xs text-slate-500">{{ r.no }}</span></span><span class="tabular-nums">{{ money(r.total) }}</span></li>
            </ul>
        </section>

        <Modal v-if="modal === 'pay'" :title="sale ? 'Collect payment' : 'Pay supplier'" @close="modal = null">
            <form class="grid gap-3" @submit.prevent="savePay">
                <p class="text-sm text-slate-500">Due now: <b>{{ money(trade.due) }}</b></p>
                <label><span :class="label">Amount *</span><input v-model="pay.amount" type="number" min="0.01" :max="trade.due" step="0.01" required :class="input" /><span v-if="pay.errors.amount" class="text-xs text-red-600">{{ pay.errors.amount }}</span></label>
                <div class="grid grid-cols-2 gap-3"><label><span :class="label">Method *</span><select v-model="pay.method_id" :class="select"><option v-for="m in methods" :key="m.id" :value="m.id">{{ m.name }}</option></select></label><label><span :class="label">Date *</span><input v-model="pay.paid_on" type="date" :max="today" required :class="input" /></label></div>
                <label><span :class="label">Note</span><input v-model="pay.note" maxlength="250" :class="input" /></label>
                <div class="flex justify-end gap-2"><button type="button" :class="plain" @click="modal = null">Cancel</button><button type="submit" :class="primary" :disabled="pay.processing">Save</button></div>
            </form>
        </Modal>
        <Modal v-if="modal === 'back'" :title="sale ? 'Sales return' : 'Purchase return'" @close="modal = null">
            <form class="grid gap-3" @submit.prevent="saveBack">
                <table class="block w-full overflow-x-auto text-sm sm:table"><tbody><tr v-for="i in items.filter((x) => left(x) > 0)" :key="i.id"><td class="py-1">{{ i.book }}<span class="block text-xs text-slate-500">{{ left(i) }} can be returned</span></td><td class="w-24"><input v-model.number="back.items[i.id]" type="number" min="0" :max="left(i)" :class="input" /></td></tr></tbody></table>
                <div class="grid grid-cols-2 gap-3">
                    <label><span :class="label">Date *</span><input v-model="back.return_date" type="date" :max="today" required :class="input" /></label>
                    <label><span :class="label">Money given back now</span><input v-model="back.refund" type="number" min="0" step="0.01" :class="input" /></label>
                    <label v-if="Number(back.refund) > 0"><span :class="label">Method</span><select v-model="back.method_id" :class="select"><option v-for="m in methods" :key="m.id" :value="m.id">{{ m.name }}</option></select></label>
                </div>
                <p class="text-xs text-slate-500">The value of the returned books comes off the due first; only what was already paid beyond that can be given back.</p>
                <label><span :class="label">Note</span><input v-model="back.note" maxlength="250" :class="input" /></label>
                <div class="flex justify-end gap-2"><button type="button" :class="plain" @click="modal = null">Cancel</button><button type="submit" :class="primary" :disabled="back.processing">Save return</button></div>
            </form>
        </Modal>
    </Frame>
</template>
