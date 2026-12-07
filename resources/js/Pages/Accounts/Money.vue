<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({ rows: Object, filters: Object, totals: Object, breakdown: Object, cash: Array, heads: Array, sources: Object, hasYear: Boolean, today: String, can: Object })

const taka = (v) => '৳' + Number(v).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

// the date boxes are empty when the server was asked for all dates
const shown = (v) => (v === 'all' ? '' : v)
const f = useFilters('acc.money', { ...props.filters, from: shown(props.filters.from), to: shown(props.filters.to) })
const query = (extra) => Object.fromEntries(Object.entries({ ...f, ...extra }).map(([k, v]) => [k, v === '' && (k === 'from' || k === 'to') ? 'all' : v]).filter(([, v]) => v !== ''))

// quick date choices
const back = (days) => new Date(Date.parse(props.today) - days * 864e5).toISOString().slice(0, 10)
const ranges = [
    { label: 'Today', from: props.today, to: props.today },
    { label: 'Last 7 days', from: back(6), to: props.today },
    { label: 'This month', from: props.today.slice(0, 8) + '01', to: props.today },
    { label: 'This year', from: props.today.slice(0, 4) + '-01-01', to: props.today },
    { label: 'All time', from: '', to: '' },
]
const pick = (r) => { f.from = r.from; f.to = r.to }

const open = ref(false)
const editing = ref(null)
const form = useForm({ type: 'expense', date: props.today, head_id: '', cash_id: '', amount: '', narration: '', token: '' })
const active = computed(() => props.cash.filter((c) => c.is_active))
const choices = computed(() => props.heads.filter((h) => h.type === form.type))

// one token per opened form, so a double click cannot record the money twice
const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) => (c ^ ((Math.random() * 16) >> (c / 4))).toString(16)))
const show = (values, row = null) => {
    editing.value = row
    Object.assign(form, { date: props.today, head_id: '', cash_id: active.value[0]?.id ?? '', amount: '', narration: '', token: uuid() }, values)
    form.clearErrors()
    open.value = true
    window.scrollTo({ top: 0, behavior: 'smooth' })
}
const add = (type) => show({ type })
const edit = (r) => show({ type: r.direction === 'in' ? 'income' : 'expense', date: r.date, head_id: r.head_id, cash_id: props.cash.find((c) => c.account_id === r.cash_account_id)?.id ?? '', amount: r.amount, narration: r.narration }, r)
const save = () => {
    const done = { preserveScroll: true, preserveState: true, onSuccess: () => { open.value = false } }
    editing.value ? form.put(route('acc.money.update', editing.value.entry_id), done) : form.post(route('acc.money.store'), done)
}
const cancel = (r) => {
    const reason = window.prompt(`Cancel voucher ${r.voucher_no} (${taka(r.amount)})?\nWrite the reason:`)
    if (reason?.trim()) router.delete(route('acc.money.destroy', r.entry_id), { data: { reason: reason.trim() }, preserveScroll: true, preserveState: true })
}
</script>

<template>
    <Shell title="Income & Expense" subtitle="Money received and paid through cash, bank and mobile banking, including student fees and salaries.">
        <template #actions>
            <template v-if="can.setup && hasYear">
                <button type="button" class="btn bg-green-700 font-semibold text-white hover:bg-green-800" @click="add('income')">+ Add income</button>
                <button type="button" class="btn bg-red-700 font-semibold text-white hover:bg-red-800" @click="add('expense')">+ Add expense</button>
            </template>
        </template>

        <p v-if="!hasYear" class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
            No fiscal year is open, so nothing can be recorded yet. <Link href="/accounts/years" class="font-semibold underline">Create a fiscal year</Link> first.
        </p>

        <form v-if="open" class="mb-4 grid gap-3 rounded-lg border-2 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3 dark:bg-slate-900" :class="form.type === 'income' ? 'border-green-600' : 'border-red-600'" @submit.prevent="save">
            <h2 class="font-semibold sm:col-span-2 lg:col-span-3">{{ editing ? `Correct voucher ${editing.voucher_no}` : form.type === 'income' ? 'New income' : 'New expense' }}</h2>
            <label><span class="field-label">Date *</span><input v-model="form.date" type="date" class="field" :max="today" required></label>
            <label><span class="field-label">{{ form.type === 'income' ? 'Income from *' : 'Spent on *' }}</span><select v-model="form.head_id" class="field" required><option value="">Choose a head</option><option v-for="h in choices" :key="h.id" :value="h.id">{{ h.name_en }}{{ h.name_bn ? ` (${h.name_bn})` : '' }}</option></select></label>
            <label><span class="field-label">Amount (৳) *</span><input v-model="form.amount" class="field" inputmode="decimal" pattern="\d+(\.\d{1,2})?" placeholder="0.00" required></label>
            <label><span class="field-label">{{ form.type === 'income' ? 'Received in *' : 'Paid from *' }}</span><select v-model="form.cash_id" class="field" required><option v-for="c in active" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
            <label class="sm:col-span-2"><span class="field-label">Details *</span><input v-model="form.narration" class="field" maxlength="500" placeholder="Electricity bill of November" required></label>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-700 sm:col-span-2 lg:col-span-3">{{ e }}</p>
            <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-3">
                <button type="submit" class="btn btn-primary" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Save' }}</button>
                <button type="button" class="btn" @click="open = false">Close</button>
                <Link href="/accounts/chart" class="ml-auto text-sm text-brand-700 hover:underline">Head not in the list? Add it in Chart of Accounts</Link>
            </div>
        </form>

        <div class="mb-3 grid gap-3 sm:grid-cols-3">
            <div class="rounded-lg border border-green-200 bg-green-50 p-3 dark:border-green-900 dark:bg-green-950"><p class="text-xs uppercase text-green-800 dark:text-green-300">Income (আয়)</p><p class="text-2xl font-bold tabular-nums text-green-800 dark:text-green-300">{{ taka(totals.in) }}</p></div>
            <div class="rounded-lg border border-red-200 bg-red-50 p-3 dark:border-red-900 dark:bg-red-950"><p class="text-xs uppercase text-red-800 dark:text-red-300">Expense (ব্যয়)</p><p class="text-2xl font-bold tabular-nums text-red-800 dark:text-red-300">{{ taka(totals.out) }}</p></div>
            <div class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900"><p class="text-xs uppercase text-slate-500">{{ Number(totals.net) < 0 ? 'Deficit (ঘাটতি)' : 'Surplus (উদ্বৃত্ত)' }}</p><p class="text-2xl font-bold tabular-nums" :class="Number(totals.net) < 0 ? 'text-red-700' : ''">{{ taka(totals.net) }}</p></div>
        </div>

        <p v-if="cash.some((c) => c.balance !== null)" class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-600 dark:text-slate-400">
            <span class="font-semibold">Balance now:</span><span v-for="c in cash" :key="c.id">{{ c.name }} <b class="tabular-nums">{{ taka(c.balance) }}</b></span>
        </p>

        <details v-if="breakdown.in.length || breakdown.out.length" class="mb-3 rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
            <summary class="cursor-pointer text-sm font-semibold">Head wise summary</summary>
            <div class="mt-2 grid gap-4 sm:grid-cols-2">
                <div v-for="side in [{ key: 'in', title: 'Income' }, { key: 'out', title: 'Expense' }]" :key="side.key">
                    <h3 class="mb-1 text-xs uppercase text-slate-500">{{ side.title }}</h3>
                    <p v-if="!breakdown[side.key].length" class="text-sm text-slate-400">Nothing.</p>
                    <p v-for="(b, i) in breakdown[side.key]" :key="i" class="flex justify-between gap-3 border-b border-slate-100 py-1 text-sm dark:border-slate-800"><span>{{ b.name }}</span><span class="tabular-nums">{{ taka(b.total) }}</span></p>
                </div>
            </div>
        </details>

        <div class="mb-2 flex flex-wrap gap-2"><button v-for="r in ranges" :key="r.label" type="button" class="btn text-xs" :class="{ 'btn-primary': f.from === r.from && f.to === r.to }" @click="pick(r)">{{ r.label }}</button></div>
        <div class="mb-3 grid gap-3 rounded-lg border border-slate-200 bg-white p-3 sm:grid-cols-2 lg:grid-cols-4 dark:border-slate-800 dark:bg-slate-900">
            <label><span class="field-label">From</span><input v-model="f.from" type="date" class="field"></label>
            <label><span class="field-label">To</span><input v-model="f.to" type="date" class="field"></label>
            <label><span class="field-label">Income / expense</span><select v-model="f.direction" class="field"><option value="">Both</option><option value="in">Income only</option><option value="out">Expense only</option></select></label>
            <label><span class="field-label">Source</span><select v-model="f.source" class="field"><option value="">All</option><option v-for="(label, k) in sources" :key="k" :value="k">{{ label }}</option></select></label>
            <label><span class="field-label">Head</span><select v-model="f.head" class="field"><option value="">All heads</option><option v-for="h in heads" :key="h.id" :value="String(h.id)">{{ h.name_en }}</option></select></label>
            <label><span class="field-label">Account</span><select v-model="f.cash" class="field"><option value="">All accounts</option><option v-for="c in cash" :key="c.id" :value="String(c.account_id)">{{ c.name }}</option></select></label>
            <label><span class="field-label">Status</span><select v-model="f.status" class="field"><option value="active">Valid entries</option><option value="cancelled">Cancelled</option><option value="all">All</option></select></label>
            <label><span class="field-label">Search</span><input v-model="f.search" class="field" maxlength="100" placeholder="Voucher no or details"></label>
        </div>

        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[820px]">
                <thead><tr><th>Date</th><th>Voucher</th><th>Head</th><th>Details</th><th>Account</th><th class="num">Income</th><th class="num">Expense</th><th v-if="can.setup">Actions</th></tr></thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.id" :class="{ 'opacity-50': r.cancelled }">
                        <td class="whitespace-nowrap">{{ r.date }}</td>
                        <td class="id">{{ r.voucher_no }}<span v-if="r.cancelled" class="badge ml-1 bg-slate-200 text-slate-700">Cancelled</span></td>
                        <td class="font-medium">{{ r.head }}</td><td>{{ r.narration }}</td><td>{{ r.cash }}</td>
                        <td class="num text-green-700" :class="{ 'line-through': r.cancelled }">{{ r.direction === 'in' ? taka(r.amount) : '' }}</td>
                        <td class="num text-red-700" :class="{ 'line-through': r.cancelled }">{{ r.direction === 'out' ? taka(r.amount) : '' }}</td>
                        <td v-if="can.setup" class="whitespace-nowrap"><template v-if="r.manual && !r.cancelled"><button type="button" class="mr-3 font-medium text-brand-700 hover:underline" @click="edit(r)">Edit</button><button type="button" class="text-red-700 hover:underline" @click="cancel(r)">Cancel</button></template></td>
                    </tr>
                    <tr v-if="!rows.data.length"><td :colspan="can.setup ? 8 : 7" class="py-8 text-center text-slate-500">No entry for this choice.</td></tr>
                </tbody>
            </table>
        </div>
        <Pager :page="rows" />
    </Shell>
</template>
