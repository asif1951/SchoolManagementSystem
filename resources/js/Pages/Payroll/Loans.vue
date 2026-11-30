<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({ loans: Object, outstanding: [String, Number], show: String, people: Array, methods: Array, month: String, token: String, can: Object })
const blank = () => ({ employee_id: '', type: 'advance', amount: '', installment: '', starts_month: props.month, reason: '', method: props.methods[0]?.id ?? '', reference: '', token: props.token })
const form = useForm(blank())
const open = ref(false)
const method = computed(() => props.methods.find((m) => m.id === form.method))
const months = computed(() => (Number(form.amount) > 0 && Number(form.installment) > 0 ? Math.ceil(Number(form.amount) / Number(form.installment)) : 0))
const save = () => {
    if (!window.confirm(`Pay ৳ ${form.amount} now by ${method.value?.name}? It is posted to the ledger.`)) return
    form.transform((d) => ({ ...d, token: props.token })).post(route('pay.loans.store'), { preserveScroll: true, onSuccess: () => { open.value = false; form.reset() } })
}
const keep = { preserveScroll: true, preserveState: true }
const plan = useForm({ id: null, installment: '', starts_month: '' })
const savePlan = () => plan.put(route('pay.loans.update', plan.id), { ...keep, onSuccess: () => { plan.id = null } })
const cancel = (l) => { const reason = window.prompt(`Why is this ${l.type} of ৳ ${l.amount} cancelled? The payment is reversed in the ledger.`); if (reason) router.post(route('pay.loans.cancel', l.id), { reason }, keep) }
</script>

<template>
    <Shell title="Advance / Loan" :subtitle="`Still to be repaid: ৳ ${outstanding}`">
        <template #actions>
            <select class="field !w-44" :value="show" aria-label="Show" @change="router.get(route('pay.loans'), $event.target.value === 'all' ? { show: 'all' } : {})"><option value="open">Being repaid</option><option value="all">All</option></select>
            <button v-if="can.manage" type="button" class="btn btn-primary" @click="open = !open">+ New advance or loan</button>
        </template>
        <form v-if="open" class="mb-4 grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-4 text-sm sm:grid-cols-2 lg:grid-cols-4 dark:bg-slate-900" @submit.prevent="save">
            <label class="sm:col-span-2"><span class="field-label">Teacher or staff *</span><select v-model="form.employee_id" class="field" required><option value="">Choose</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }} ({{ p.uid }})</option></select></label>
            <label><span class="field-label">Kind</span><select v-model="form.type" class="field"><option value="advance">Salary advance</option><option value="loan">Loan</option></select></label>
            <label><span class="field-label">Amount *</span><input v-model="form.amount" class="field text-right" inputmode="decimal" required></label>
            <label><span class="field-label">Installment each month *</span><input v-model="form.installment" class="field text-right" inputmode="decimal" required><span v-if="months" class="text-xs text-slate-500">{{ months }} month(s)</span></label>
            <label><span class="field-label">First taken from salary of *</span><input v-model="form.starts_month" type="month" class="field" required></label>
            <label><span class="field-label">Paid by *</span><select v-model="form.method" class="field"><option v-for="m in methods" :key="m.id" :value="m.id">{{ m.name }}</option></select></label>
            <label><span class="field-label">Reference{{ method && method.reference !== 'none' ? ' *' : '' }}</span><input v-model="form.reference" class="field" maxlength="80" :required="method && method.reference !== 'none'"></label>
            <label class="sm:col-span-2 lg:col-span-4"><span class="field-label">Reason *</span><input v-model="form.reason" class="field" maxlength="255" required></label>
            <p v-for="(e, k) in form.errors" :key="k" class="text-red-700 sm:col-span-2 lg:col-span-4">{{ e }}</p>
            <div class="sm:col-span-2 lg:col-span-4"><button type="submit" class="btn btn-primary" :disabled="form.processing">Pay and save</button></div>
        </form>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[900px]"><thead><tr><th>Given</th><th>To</th><th>Kind</th><th class="text-right">Amount</th><th>Repayment</th><th class="text-right">Repaid</th><th class="text-right">Balance</th><th>Actions</th></tr></thead>
                <tbody><tr v-for="l in loans.data" :key="l.id" :class="l.status === 'cancelled' && 'text-slate-400'"><td>{{ l.date }}<span class="block text-xs text-slate-500">{{ l.method }}</span></td><td><b>{{ l.name }}</b><span class="block text-xs text-slate-500">{{ l.reason }}</span><span v-if="l.employee_status !== 'active'" class="badge bg-orange-100 text-orange-800">Has left</span></td>
                    <td class="capitalize">{{ l.type }}<span v-if="l.status === 'cancelled'" class="block text-xs">Cancelled: {{ l.cancel_reason }}</span></td><td class="text-right tabular-nums">{{ l.amount }}</td>
                    <td><form v-if="plan.id === l.id" class="flex flex-wrap items-center gap-1" @submit.prevent="savePlan"><input v-model="plan.installment" class="field !h-8 !w-24 text-right" inputmode="decimal" aria-label="Installment"><input v-model="plan.starts_month" type="month" class="field !h-8 !w-40" aria-label="From month"><button type="submit" class="btn btn-primary !h-8">Save</button><button type="button" class="btn !h-8" @click="plan.id = null">×</button><p v-for="(e, k) in plan.errors" :key="k" class="w-full text-red-700">{{ e }}</p></form>
                        <template v-else>{{ l.installment }} a month from {{ l.starts_month }}</template></td>
                    <td class="text-right tabular-nums">{{ l.repaid }}</td><td class="text-right font-semibold tabular-nums">{{ l.balance }}</td>
                    <td class="whitespace-nowrap"><template v-if="can.manage && l.status === 'active' && Number(l.balance) > 0"><button type="button" class="mr-3 font-medium text-brand-700 hover:underline" @click="Object.assign(plan, { id: l.id, installment: l.installment, starts_month: l.starts_month })">Change plan</button></template><button v-if="can.approve && l.status === 'active' && !Number(l.repaid)" type="button" class="text-red-700 hover:underline" @click="cancel(l)">Cancel</button></td></tr>
                    <tr v-if="!loans.data.length"><td colspan="8" class="py-6 text-center text-slate-500">Nothing here.</td></tr></tbody></table>
        </div>
        <nav v-if="loans.last_page > 1" class="mt-3 flex flex-wrap gap-1" aria-label="Pages"><component :is="l.url ? Link : 'span'" v-for="(l, i) in loans.links" :key="i" :href="l.url" class="rounded border px-3 py-1 text-sm" :class="l.active ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-200'" v-html="l.label" /></nav>
    </Shell>
</template>
