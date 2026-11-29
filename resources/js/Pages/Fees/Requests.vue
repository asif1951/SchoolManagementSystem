<script setup>
import StudentSearch from '@/Components/Fees/StudentSearch.vue'
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'

const props = defineProps({ requests: Object, q: String, found: Array, methods: Array, me: Number, admin: Boolean, can: Object })
const form = useForm({ student_id: null, item_id: null, amount: '', method: props.methods[0]?.id ?? '', reference: '', reason: '' })
const open = ref(false)
const chosen = ref(null)
const pick = (s) => { chosen.value = s; form.student_id = s.id; form.amount = Number(s.advance) > 0 ? s.advance : '' }
const save = () => form.post(route('fee.refunds.store'), { preserveScroll: true, preserveState: true, onSuccess: () => { open.value = false; chosen.value = null; form.reset() } })
const decide = (r, approve) => {
    const remarks = approve ? null : window.prompt('Why is it rejected?')
    if (!approve && !remarks) return
    if (approve && !window.confirm(r.type === 'cancel' ? `Cancel receipt ${r.receipt_no}? Its ledger entry is reversed and the dues return.` : `Approve the refund of ৳ ${r.amount}? It is posted to the ledger.`)) return
    router.post(route('fee.requests.decide', r.id), { approve, remarks }, { preserveScroll: true, preserveState: true })
}
const colours = { pending: 'bg-yellow-100 text-yellow-900', approved: 'bg-green-100 text-green-900', rejected: 'bg-red-100 text-red-800' }
</script>

<template>
    <Shell title="Cancel / Refund" subtitle="Cancellations and refunds take effect only after approval. To cancel, open the receipt.">
        <template #actions><button v-if="can.reverse" type="button" class="btn btn-primary" @click="open = !open">Refund an advance</button></template>
        <div v-if="open" class="mb-4 rounded-lg border-2 border-brand-600 bg-white p-4 text-sm dark:bg-slate-900">
            <p class="mb-2 text-slate-500">A refundable fee is refunded from its receipt. Here, advance (excess) money is returned.</p>
            <template v-if="!chosen"><StudentSearch :q="q" :found="found" :only="['found', 'q']" @pick="pick" /></template>
            <form v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="save">
                <p class="sm:col-span-2 lg:col-span-4"><b>{{ chosen.name }}</b> · {{ chosen.code }} · advance held ৳ {{ chosen.advance }} <button type="button" class="ml-2 text-brand-700 hover:underline" @click="chosen = null">Change</button></p>
                <label><span class="field-label">Amount *</span><input v-model="form.amount" class="field" inputmode="decimal" required></label>
                <label><span class="field-label">Pay from *</span><select v-model="form.method" class="field"><option v-for="m in methods" :key="m.id" :value="m.id">{{ m.name }}</option></select></label>
                <label><span class="field-label">Reference</span><input v-model="form.reference" class="field" maxlength="80"></label>
                <label><span class="field-label">Reason *</span><input v-model="form.reason" class="field" maxlength="255" required></label>
                <p v-for="(e, k) in form.errors" :key="k" class="text-red-700 sm:col-span-2 lg:col-span-4">{{ e }}</p>
                <div class="sm:col-span-2 lg:col-span-4"><button type="submit" class="btn btn-primary" :disabled="form.processing">Send for approval</button></div>
            </form>
        </div>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[860px]"><thead><tr><th>Asked</th><th>Request</th><th>Student</th><th class="text-right">Amount</th><th>Reason</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody><tr v-for="r in requests.data" :key="r.id"><td>{{ r.asked_on }}<span class="block text-xs text-slate-500">{{ r.asked_by }}</span></td>
                    <td>{{ r.type === 'cancel' ? 'Cancel receipt' : r.fee_receipt_item_id ? 'Refund a fee' : 'Refund advance' }}<Link v-if="r.fee_receipt_id" :href="route('fee.receipt', r.fee_receipt_id)" class="block text-xs font-medium text-brand-700 hover:underline">{{ r.receipt_no }}</Link><span v-if="r.method" class="block text-xs text-slate-500">by {{ r.method }} {{ r.reference }}</span></td>
                    <td>{{ r.name }}<span class="block text-xs text-slate-500">{{ r.code }}</span></td><td class="text-right tabular-nums">{{ r.amount }}</td><td>{{ r.reason }}<span v-if="r.remarks" class="block text-xs text-slate-500">{{ r.remarks }}</span></td>
                    <td><span class="badge" :class="colours[r.status]">{{ r.status }}</span><span v-if="r.decided_by" class="block text-xs text-slate-500">{{ r.decided_by }}</span></td>
                    <td class="whitespace-nowrap"><template v-if="can.approve && r.status === 'pending' && (admin || r.requested_by !== me)"><button type="button" class="mr-3 font-medium text-green-800 hover:underline" @click="decide(r, true)">Approve</button><button type="button" class="text-red-700 hover:underline" @click="decide(r, false)">Reject</button></template></td></tr>
                    <tr v-if="!requests.data.length"><td colspan="7" class="py-6 text-center text-slate-500">No request yet.</td></tr></tbody></table>
        </div>
        <nav v-if="requests.last_page > 1" class="mt-3 flex flex-wrap gap-1" aria-label="Pages"><component :is="l.url ? Link : 'span'" v-for="(l, i) in requests.links" :key="i" :href="l.url" class="rounded border px-3 py-1 text-sm" :class="l.active ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-200'" v-html="l.label" /></nav>
    </Shell>
</template>
