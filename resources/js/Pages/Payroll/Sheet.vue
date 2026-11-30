<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'

const props = defineProps({ sheet: Object, items: Array, totals: Object, payments: Array, methods: Array, token: String, admin: Boolean, can: Object })
const colours = { draft: 'bg-slate-200 text-slate-700', pending: 'bg-yellow-100 text-yellow-900', approved: 'bg-green-100 text-green-900', rejected: 'bg-red-100 text-red-800', cancelled: 'bg-slate-100 text-slate-500', reversed: 'bg-slate-100 text-slate-500' }
const busy = ref(false)
const opts = { preserveScroll: true, preserveState: true, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false } }
const post = (name, data = {}, question) => { if (!question || window.confirm(question)) router.post(route(name, props.sheet.id), data, opts) }
const approve = () => post('pay.sheet.decide', { approve: true }, `Approve ${props.sheet.title}: ৳ ${props.totals.net} net for ${props.items.length} person(s)? Salary expense is posted to the ledger.`)
const reject = () => { const remarks = window.prompt('Why is it rejected?'); if (remarks) post('pay.sheet.decide', { approve: false, remarks }) }
const reverse = () => { const reason = window.prompt('Why is this approved sheet reversed?'); if (reason) post('pay.sheet.reverse', { reason }) }
const remove = (i) => { if (window.confirm(`Leave ${i.name} off this sheet?`)) router.delete(route('pay.sheet.remove', [props.sheet.id, i.id]), opts) }
const undo = (p) => { const reason = window.prompt(`Why is the payment of ৳ ${p.total} reversed?`); if (reason) router.post(route('pay.payment.reverse', p.id), { reason }, opts) }
const names = (i) => [
    ...i.detail.allowances.map((a) => `+ ${a.name} ${a.amount}`), Number(i.leave_deduction) ? `− Unpaid leave ${Number(i.unpaid_days)} day(s) ${i.leave_deduction}` : null,
    ...i.detail.deductions.map((d) => `− ${d.name} ${d.amount}`), ...i.detail.loans.map((l) => `− ${l.type} ${l.amount}`),
].filter(Boolean).join(' · ')

// ---- paying
const owed = computed(() => props.items.filter((i) => Number(i.due) > 0))
const form = useForm({ method: props.methods[0]?.id ?? '', reference: '', token: props.token, amounts: {} })
const chosen = reactive({})
watch(() => props.items, () => { Object.keys(chosen).forEach((k) => delete chosen[k]); form.amounts = {} })
const toggle = (i, on) => { if (on) { chosen[i.id] = true; form.amounts[i.id] = i.due } else { delete chosen[i.id]; delete form.amounts[i.id] } }
const all = computed({ get: () => owed.value.length > 0 && owed.value.every((i) => chosen[i.id]), set: (v) => owed.value.forEach((i) => toggle(i, v)) })
const method = computed(() => props.methods.find((m) => m.id === form.method))
const total = computed(() => (Object.values(form.amounts).reduce((s, v) => s + Math.round((Number(v) || 0) * 100), 0) / 100).toFixed(2))
const pay = () => {
    if (!window.confirm(`Pay ৳ ${total.value} to ${Object.keys(form.amounts).length} person(s) by ${method.value.name}?`)) return
    form.transform((d) => ({ ...d, token: props.token })).post(route('pay.sheet.pay', props.sheet.id), { preserveScroll: true, onSuccess: () => form.reset('reference') })
}
</script>

<template>
    <Shell :title="sheet.title" :subtitle="`${items.length} person(s) · net ৳ ${totals.net} · paid ৳ ${totals.paid}`">
        <template #actions>
            <Link :href="route('pay.sheets')" class="btn">← All sheets</Link>
            <a :href="route('pay.sheet.payslips', sheet.id)" target="_blank" class="btn">🖨 Payslips</a>
            <a v-if="sheet.status === 'approved' && (can.manage || can.approve)" :href="route('pay.sheet.advice', sheet.id)" target="_blank" class="btn">🖨 Bank advice</a>
        </template>
        <div class="mb-3 flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900">
            <span class="badge" :class="colours[sheet.status]">{{ sheet.status }}</span>
            <span v-if="sheet.voucher">Voucher <b>{{ sheet.voucher }}</b></span><span v-if="sheet.decided_by" class="text-slate-500">by {{ sheet.decided_by }}</span><span v-if="sheet.remarks" class="text-slate-500">· {{ sheet.remarks }}</span>
            <span class="flex-1" />
            <template v-if="can.manage && (sheet.status === 'draft' || sheet.status === 'rejected')">
                <button type="button" class="btn" :disabled="busy" @click="post('pay.sheet.recalculate')">Recalculate</button>
                <button type="button" class="btn" :disabled="busy" @click="post('pay.sheet.cancel', {}, 'Cancel this sheet?')">Cancel sheet</button>
                <button v-if="sheet.status === 'draft'" type="button" class="btn btn-primary" :disabled="busy || !items.length" @click="post('pay.sheet.submit', {}, 'Send this sheet for approval?')">Send for approval</button>
            </template>
            <template v-if="can.approve && sheet.status === 'pending'">
                <template v-if="admin || !sheet.mine"><button type="button" class="btn btn-primary" :disabled="busy" @click="approve">Approve</button><button type="button" class="btn btn-danger" :disabled="busy" @click="reject">Reject</button></template>
                <span v-else class="text-slate-500">Someone else must approve a sheet you sent.</span>
            </template>
            <button v-if="can.approve && sheet.status === 'approved' && !Number(totals.paid)" type="button" class="font-medium text-red-700 hover:underline" :disabled="busy" @click="reverse">Reverse</button>
        </div>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[900px]"><thead><tr><th v-if="can.manage && sheet.status === 'approved'" class="!w-8"><input v-model="all" type="checkbox" aria-label="Choose all"></th><th>Name</th><th class="text-right">Basic</th><th class="text-right">Allowances</th><th class="text-right">Leave</th><th class="text-right">Deductions</th><th class="text-right">Advance</th><th class="text-right">Net</th><th class="text-right">Paid</th><th v-if="can.manage && sheet.status === 'approved'" class="text-right">Pay now</th><th /></tr></thead>
                <tbody><tr v-for="i in items" :key="i.id">
                    <td v-if="can.manage && sheet.status === 'approved'"><input v-if="Number(i.due) > 0" type="checkbox" :checked="!!chosen[i.id]" :aria-label="`Pay ${i.name}`" @change="toggle(i, $event.target.checked)"></td>
                    <td class="min-w-[13rem]"><b>{{ i.name }}</b><span class="block text-xs text-slate-500">{{ i.designation }}<template v-if="Number(i.mpo_amount)"> · MPO {{ i.mpo_amount }} (info)</template></span><details v-if="names(i)" class="text-xs text-slate-500"><summary class="cursor-pointer text-brand-700">Breakdown</summary><span class="block max-w-xs">{{ names(i) }}</span></details></td>
                    <td class="text-right tabular-nums">{{ i.basic }}</td><td class="text-right tabular-nums">{{ i.allowances }}</td><td class="text-right tabular-nums">{{ Number(i.leave_deduction) ? i.leave_deduction : '' }}</td><td class="text-right tabular-nums">{{ Number(i.deductions) ? i.deductions : '' }}</td><td class="text-right tabular-nums">{{ Number(i.advance_deduction) ? i.advance_deduction : '' }}</td>
                    <td class="text-right font-semibold tabular-nums">{{ i.net }}</td><td class="text-right tabular-nums">{{ Number(i.paid) ? i.paid : '' }}</td>
                    <td v-if="can.manage && sheet.status === 'approved'" class="text-right"><input v-if="chosen[i.id]" v-model="form.amounts[i.id]" class="field ml-auto !h-8 !w-28 text-right" inputmode="decimal" :aria-label="`Amount for ${i.name}`"></td>
                    <td class="whitespace-nowrap"><a :href="route('pay.sheet.payslips', { sheet: sheet.id, item: i.id })" target="_blank" class="font-medium text-brand-700 hover:underline">Payslip</a><button v-if="can.manage && sheet.status === 'draft'" type="button" class="ml-3 text-red-700 hover:underline" @click="remove(i)">Remove</button></td></tr>
                    <tr class="font-semibold"><td v-if="can.manage && sheet.status === 'approved'" /><td>Total</td><td class="text-right">{{ totals.basic }}</td><td class="text-right">{{ totals.allowances }}</td><td class="text-right">{{ totals.leave_deduction }}</td><td class="text-right">{{ totals.deductions }}</td><td class="text-right">{{ totals.advance_deduction }}</td><td class="text-right">{{ totals.net }}</td><td class="text-right">{{ totals.paid }}</td><td v-if="can.manage && sheet.status === 'approved'" /><td /></tr></tbody></table>
        </div>

        <form v-if="can.manage && sheet.status === 'approved' && owed.length" class="sticky bottom-0 mt-3 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-3 text-sm shadow-lg dark:border-slate-700 dark:bg-slate-900" @submit.prevent="pay">
            <label><span class="field-label">Pay by</span><select v-model="form.method" class="field !w-48"><option v-for="m in methods" :key="m.id" :value="m.id">{{ m.name }}</option></select></label>
            <label v-if="method && method.reference !== 'none'"><span class="field-label">{{ method.reference === 'cheque_number' ? 'Cheque number *' : 'Transaction ID *' }}</span><input v-model="form.reference" class="field !w-52" maxlength="80" required></label>
            <p class="pb-2">Chosen: <b class="tabular-nums">৳ {{ total }}</b></p><span class="flex-1" />
            <button type="submit" class="btn btn-primary" :disabled="form.processing || !Number(total)">Pay salary</button>
            <p v-for="(e, k) in form.errors" :key="k" class="w-full text-red-700">{{ e }}</p>
        </form>

        <section v-if="payments.length" class="mt-6 overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <h2 class="px-4 pt-3 font-semibold">Payments</h2>
            <table class="data-table min-w-[640px]"><thead><tr><th>Date</th><th>Voucher</th><th>Method</th><th class="text-right">Amount</th><th>By</th><th /></tr></thead>
                <tbody><tr v-for="p in payments" :key="p.id" :class="p.reversed_at && 'text-slate-400'"><td>{{ p.date }}</td><td>{{ p.voucher_no }}</td><td>{{ p.method }} {{ p.reference }}</td><td class="text-right tabular-nums" :class="p.reversed_at && 'line-through'">{{ p.total }}</td><td>{{ p.by }}</td>
                    <td class="whitespace-nowrap"><span v-if="p.reversed_at">Reversed: {{ p.reverse_reason }}</span><template v-else><a :href="route('pay.sheet.advice', { sheet: sheet.id, payment: p.id })" target="_blank" class="font-medium text-brand-700 hover:underline">Bank advice</a><button v-if="can.approve" type="button" class="ml-3 text-red-700 hover:underline" @click="undo(p)">Reverse</button></template></td></tr></tbody></table>
        </section>
    </Shell>
</template>
