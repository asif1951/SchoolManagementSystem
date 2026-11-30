<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'

const props = defineProps({ loans: Object, outstanding: [String, Number], show: String, people: Array, methods: Array, month: String, token: String, rule: Object, can: Object })
const page = usePage()
const blank = () => ({ employee_id: '', type: 'advance', amount: '', installment: '', starts_month: props.month, reason: '', method: props.methods[0]?.id ?? '', reference: '', token: props.token })
const form = useForm(blank())
const open = ref(false)
const methodOf = (id) => props.methods.find((m) => m.id === id)
const months = computed(() => (Number(form.amount) > 0 && Number(form.installment) > 0 ? Math.ceil(Number(form.amount) / Number(form.installment)) : 0))
const forPresident = computed(() => props.rule.threshold !== null && Number(form.amount) > Number(props.rule.threshold))
const save = () => form.transform((d) => ({ ...d, token: props.token })).post(route('pay.loans.store'), { preserveScroll: true, onSuccess: () => { open.value = false; form.reset() } })
const keep = { preserveScroll: true, preserveState: true }
const busy = ref(false)
const lists = reactive({})
const load = async (id) => { lists[id] = (await window.axios.get(route('pay.loans.show', id))).data }
const toggle = (l) => (lists[l.id] ? delete lists[l.id] : load(l.id))
const refresh = () => Object.keys(lists).forEach((id) => load(id))
watch(() => props.loans, refresh)

const post = (url, data) => router.post(url, data, { ...keep, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false } })
const approve = (l) => { if (window.confirm(l.next === 'head' && l.needs_president ? `Approve ৳ ${l.amount} for ${l.name}? It then goes to the President.` : `Approve ৳ ${l.amount} for ${l.name}? It is posted to the ledger and the money can be paid.`)) post(route('pay.loans.decide', l.id), { approve: true }) }
const reject = (l) => { const remarks = window.prompt('Why is it rejected?'); if (remarks) post(route('pay.loans.decide', l.id), { approve: false, remarks }) }
const cancel = (l) => { const reason = window.prompt(l.status === 'pending' ? 'Why is this request withdrawn?' : `Why is this ${l.type} of ৳ ${l.amount} cancelled? The payment is reversed in the ledger.`); if (reason) post(route('pay.loans.cancel', l.id), { reason }) }
const undo = (r) => { const reason = window.prompt(`Why is receipt ${r.receipt_no} reversed?`); if (reason) post(route('pay.loans.receipt.reverse', r.id), { reason }) }

const plan = useForm({ id: null, installment: '', starts_month: '' })
const savePlan = () => plan.put(route('pay.loans.update', plan.id), { ...keep, onSuccess: () => { plan.id = null } })
const back = useForm({ id: null, amount: '', method: props.methods[0]?.id ?? '', reference: '', token: props.token })
const repay = (l) => { plan.id = null; back.clearErrors(); Object.assign(back, { id: l.id, amount: l.balance, reference: '' }) }
const saveRepayment = () => back.transform((d) => ({ ...d, token: props.token })).post(route('pay.loans.repay', back.id), { ...keep, onSuccess: () => { back.id = null } })
const rule = useForm({ threshold: props.rule.threshold ?? '' })
const colours = { pending: 'bg-yellow-100 text-yellow-900', approved: 'bg-green-100 text-green-900', rejected: 'bg-red-100 text-red-800', cancelled: 'bg-slate-200 text-slate-600' }
</script>

<template>
    <Shell title="Advance / Loan" :subtitle="`Still to be repaid: ৳ ${outstanding}`">
        <template #actions>
            <select class="field !w-44" :value="show" aria-label="Show" @change="router.get(route('pay.loans'), $event.target.value === 'all' ? { show: 'all' } : {})"><option value="open">Open</option><option value="all">All</option></select>
            <button v-if="can.manage" type="button" class="btn btn-primary" @click="open = !open">+ New advance or loan</button>
        </template>
        <p v-if="page.props.flash?.receipt" class="mb-3 text-sm"><a :href="route('pay.loans.receipt', page.props.flash.receipt)" target="_blank" class="btn">🖨 Print the receipt</a></p>
        <form v-if="open" class="mb-4 grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-4 text-sm sm:grid-cols-2 lg:grid-cols-4 dark:bg-slate-900" @submit.prevent="save">
            <label class="sm:col-span-2"><span class="field-label">Teacher or staff *</span><select v-model="form.employee_id" class="field" required><option value="">Choose</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }} ({{ p.uid }})</option></select></label>
            <label><span class="field-label">Kind</span><select v-model="form.type" class="field"><option value="advance">Salary advance</option><option value="loan">Loan</option></select></label>
            <label><span class="field-label">Amount *</span><input v-model="form.amount" class="field text-right" inputmode="decimal" required></label>
            <label><span class="field-label">Installment each month *</span><input v-model="form.installment" class="field text-right" inputmode="decimal" required><span v-if="months" class="text-xs text-slate-500">{{ months }} month(s)</span></label>
            <label><span class="field-label">First taken from salary of *</span><input v-model="form.starts_month" type="month" class="field" required></label>
            <label><span class="field-label">To be paid by *</span><select v-model="form.method" class="field"><option v-for="m in methods" :key="m.id" :value="m.id">{{ m.name }}</option></select></label>
            <label><span class="field-label">Reference{{ methodOf(form.method)?.reference !== 'none' ? ' *' : '' }}</span><input v-model="form.reference" class="field" maxlength="80" :required="!!methodOf(form.method) && methodOf(form.method).reference !== 'none'"></label>
            <label class="sm:col-span-2 lg:col-span-4"><span class="field-label">Reason *</span><input v-model="form.reason" class="field" maxlength="255" required></label>
            <p v-for="(e, k) in form.errors" :key="k" class="text-red-700 sm:col-span-2 lg:col-span-4">{{ e }}</p>
            <p class="sm:col-span-2 lg:col-span-4">Approval: Head Teacher<template v-if="forPresident">, then the Committee President<span v-if="!rule.president" class="text-orange-700"> (no President in an active committee yet)</span></template>.</p>
            <div class="sm:col-span-2 lg:col-span-4"><button type="submit" class="btn btn-primary" :disabled="form.processing">Send for approval</button></div>
        </form>

        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[920px]"><thead><tr><th>Asked</th><th>For</th><th>Kind</th><th class="text-right">Amount</th><th>Repayment</th><th class="text-right">Repaid</th><th class="text-right">Balance</th><th>Actions</th></tr></thead>
                <tbody v-for="l in loans.data" :key="l.id">
                    <tr :class="(l.status === 'cancelled' || l.status === 'rejected') && 'text-slate-400'"><td>{{ l.date }}<span class="block text-xs text-slate-500">{{ l.method }}</span></td>
                        <td><b>{{ l.name }}</b><span class="block text-xs text-slate-500">{{ l.reason }}</span><Link v-if="l.employee_status !== 'active' && Number(l.balance) > 0" :href="route('pay.settlement', { employee: l.employee_id })" class="badge bg-orange-100 text-orange-800">Has left: settlement</Link></td>
                        <td class="capitalize">{{ l.type }}<span class="badge ml-1" :class="colours[l.status]">{{ l.status }}</span>
                            <span v-if="l.status === 'pending'" class="block text-xs normal-case text-slate-500">Waiting for the {{ l.next === 'head' ? 'Head Teacher' : 'President' }}<template v-if="l.next === 'head' && l.needs_president">, then the President</template><template v-if="l.approved_by"> · approved by {{ l.approved_by }}</template></span>
                            <span v-else-if="l.cancel_reason" class="block text-xs normal-case">{{ l.cancel_reason }}</span></td>
                        <td class="text-right tabular-nums">{{ l.amount }}</td>
                        <td><form v-if="plan.id === l.id" class="flex flex-wrap items-center gap-1" @submit.prevent="savePlan"><input v-model="plan.installment" class="field !h-8 !w-24 text-right" inputmode="decimal" aria-label="Installment"><input v-model="plan.starts_month" type="month" class="field !h-8 !w-40" aria-label="From month"><button type="submit" class="btn btn-primary !h-8">Save</button><button type="button" class="btn !h-8" @click="plan.id = null">×</button><p v-for="(e, k) in plan.errors" :key="k" class="w-full text-red-700">{{ e }}</p></form>
                            <template v-else>{{ l.installment }} a month from {{ l.starts_month }}</template></td>
                        <td class="text-right tabular-nums">{{ Number(l.repaid) ? l.repaid : '' }}</td><td class="text-right font-semibold tabular-nums">{{ l.status === 'approved' ? l.balance : '' }}</td>
                        <td class="whitespace-nowrap">
                            <template v-if="l.status === 'pending'"><template v-if="l.mine_to_decide"><button type="button" class="mr-3 font-medium text-green-800 hover:underline" :disabled="busy" @click="approve(l)">Approve</button><button type="button" class="mr-3 text-red-700 hover:underline" :disabled="busy" @click="reject(l)">Reject</button></template><button v-if="can.manage || can.approve" type="button" class="mr-3 text-slate-500 hover:underline" @click="cancel(l)">Withdraw</button></template>
                            <template v-else-if="l.status === 'approved'"><template v-if="can.manage && Number(l.balance) > 0"><button type="button" class="mr-3 font-medium text-brand-700 hover:underline" @click="repay(l)">Repayment</button><button type="button" class="mr-3 font-medium text-brand-700 hover:underline" @click="back.id = null; Object.assign(plan, { id: l.id, installment: l.installment, starts_month: l.starts_month })">Change plan</button></template><button v-if="can.approve && !Number(l.repaid)" type="button" class="mr-3 text-red-700 hover:underline" @click="cancel(l)">Cancel</button></template>
                            <button type="button" class="font-medium text-brand-700 hover:underline" @click="toggle(l)">{{ lists[l.id] ? 'Hide' : 'Details' }}</button></td></tr>
                    <tr v-if="back.id === l.id"><td colspan="8" class="bg-brand-50 dark:bg-slate-800">
                        <form class="flex flex-wrap items-end gap-2" @submit.prevent="saveRepayment">
                            <label><span class="field-label">Amount received (balance {{ l.balance }})</span><input v-model="back.amount" class="field !w-36 text-right" inputmode="decimal" required></label>
                            <label><span class="field-label">By</span><select v-model="back.method" class="field !w-44"><option v-for="m in methods" :key="m.id" :value="m.id">{{ m.name }}</option></select></label>
                            <label v-if="methodOf(back.method)?.reference !== 'none'"><span class="field-label">Reference *</span><input v-model="back.reference" class="field !w-44" maxlength="80" required></label>
                            <button type="submit" class="btn btn-primary" :disabled="back.processing">Save repayment</button><button type="button" class="btn" @click="back.id = null">Cancel</button>
                            <p v-for="(e, k) in back.errors" :key="k" class="w-full text-red-700">{{ e }}</p>
                        </form></td></tr>
                    <tr v-if="lists[l.id]"><td colspan="8" class="bg-slate-50 text-sm dark:bg-slate-800/60">
                        <p v-for="(s, i) in lists[l.id].steps" :key="`s${i}`">{{ s.decision === 'approved' ? '✓ Approved' : '✕ Rejected' }} by {{ s.approver }} on {{ s.at }}<template v-if="s.remarks"> · {{ s.remarks }}</template></p>
                        <p v-for="(s, i) in lists[l.id].salary" :key="`d${i}`">{{ s.date }} · from salary ({{ s.title }}): <b>{{ s.amount }}</b></p>
                        <p v-for="r in lists[l.id].receipts" :key="r.id" :class="r.reversed_at && 'text-slate-400'">{{ r.date }} · {{ r.method }}: <b :class="r.reversed_at && 'line-through'">{{ r.amount }}</b> · <a :href="route('pay.loans.receipt', r.id)" target="_blank" class="font-medium text-brand-700 hover:underline">{{ r.receipt_no }}</a><template v-if="r.reversed_at"> reversed: {{ r.reverse_reason }}</template><button v-else-if="can.approve" type="button" class="ml-3 text-red-700 hover:underline" @click="undo(r)">Reverse</button></p>
                        <p v-if="lists[l.id].schedule.length" class="mt-1 text-slate-600 dark:text-slate-400">Still to come from salary: <span v-for="m in lists[l.id].schedule" :key="m.month" class="mr-3 whitespace-nowrap">{{ m.month }}: {{ m.amount }}</span></p></td></tr>
                </tbody>
                <tbody v-if="!loans.data.length"><tr><td colspan="8" class="py-6 text-center text-slate-500">Nothing here.</td></tr></tbody></table>
        </div>
        <nav v-if="loans.last_page > 1" class="mt-3 flex flex-wrap gap-1" aria-label="Pages"><component :is="l.url ? Link : 'span'" v-for="(l, i) in loans.links" :key="i" :href="l.url" class="rounded border px-3 py-1 text-sm" :class="l.active ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-200'" v-html="l.label" /></nav>

        <section class="mt-6 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-1 font-semibold">Approval rule</h2>
            <p class="text-slate-500">The Head Teacher approves every advance and loan. Above the amount below, the active committee's President<template v-if="rule.president"> ({{ rule.president }})</template> must approve too.</p>
            <form v-if="can.rules" class="mt-2 flex flex-wrap items-end gap-2" @submit.prevent="rule.put(route('pay.loans.rule'), { preserveScroll: true })"><label><span class="field-label">President above (৳, empty = never)</span><input v-model="rule.threshold" class="field !w-52 text-right" inputmode="decimal"></label><button type="submit" class="btn btn-primary" :disabled="rule.processing">Save</button><p v-for="(e, k) in rule.errors" :key="k" class="w-full text-red-700">{{ e }}</p></form>
            <p v-else class="mt-1">President above: <b>{{ props.rule.threshold ?? 'never' }}</b></p>
        </section>
    </Shell>
</template>
