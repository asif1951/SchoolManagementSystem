<script setup>
import CopyPicker from '@/Components/Fees/CopyPicker.vue'
import StudentSearch from '@/Components/Fees/StudentSearch.vue'
import { useCopies } from '@/composables/useCopies'
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'

const props = defineProps({ filters: Object, found: Array, classes: Array, student: Object, methods: Array, token: String, can: Object, today: Object, copies: Object })
const pick = (s) => router.get(route('fee.collect'), { student: s.id }, { preserveScroll: true, preserveState: true, only: ['student', 'found', 'filters', 'token'] })
const printing = useCopies(props.copies.usual)
// the slip shows the ticked dues, or everything that is open when none is ticked
// every student of one class, from the search view
const memoClass = ref('')
const classMemoUrl = computed(() => route('fee.slips', { class_id: memoClass.value, copies: printing.value }))
const slipUrl = computed(() => route('fee.slips', { student: props.student.id, copies: printing.value, ...(choice.dues.length ? { dues: choice.dues } : {}) }))

const blank = () => ({ dues: [], amount: '', amounts: {}, discount: '', discount_reason: '', waive: [], waive_reason: '', advance: '' })
const choice = reactive(blank())
const payments = ref([])
const note = ref('')
const confirmed = ref(false)
const quote = ref(null)
const busy = ref(false)
const problem = ref('')
// by default everything overdue is chosen
watch(() => props.student?.id, () => {
    Object.assign(choice, blank(), { dues: (props.student?.dues ?? []).filter((d) => d.overdue).map((d) => d.id) })
    payments.value = props.methods.length ? [{ method: props.methods[0].id, amount: '', reference: '' }] : []
    note.value = ''; confirmed.value = false; quote.value = null; problem.value = ''
}, { immediate: true })

let timer = null
let asked = 0
const refresh = () => {
    clearTimeout(timer)
    if (!props.student || !props.can.collect) return
    timer = setTimeout(async () => {
        const mine = ++asked
        try {
            const { data } = await window.axios.post(route('fee.quote', props.student.id), choice)
            if (mine !== asked) return
            quote.value = data; problem.value = ''
        } catch (e) { if (mine === asked) problem.value = Object.values(e.response?.data?.errors ?? {})[0]?.[0] ?? 'The amounts could not be worked out.' }
    }, 250)
}
watch(choice, refresh, { deep: true, immediate: true })
onBeforeUnmount(() => clearTimeout(timer))

const paisa = (v) => Math.round((Number(v) || 0) * 100)
const money = (p) => (p / 100).toFixed(2)
const need = computed(() => paisa(quote.value?.totals.to_collect))
const offered = computed(() => payments.value.reduce((s, p) => s + paisa(p.amount), 0))
const change = computed(() => offered.value - need.value)
// with one method the amount follows what is to be collected until the cashier types another
const typed = ref(false)
watch(need, (n) => { if (!typed.value && payments.value.length === 1) payments.value[0].amount = n ? money(n) : '' })
watch(() => props.student?.id, () => { typed.value = false })
const methodOf = (id) => props.methods.find((m) => m.id === id)
const addPayment = () => { typed.value = true; payments.value.push({ method: props.methods.find((m) => !payments.value.some((p) => p.method === m.id))?.id ?? props.methods[0].id, amount: change.value < 0 ? money(-change.value) : '', reference: '' }) }
const allChosen = computed({ get: () => props.student?.dues.length > 0 && choice.dues.length === props.student.dues.length, set: (v) => { choice.dues = v ? props.student.dues.map((d) => d.id) : [] } })
const missingReference = computed(() => payments.value.some((p) => paisa(p.amount) && methodOf(p.method)?.reference !== 'none' && !p.reference.trim()))
const ready = computed(() => quote.value && !quote.value.errors.length && (!quote.value.warnings.length || confirmed.value) && (need.value > 0 || paisa(quote.value.totals.discount) > 0) && change.value >= 0 && !missingReference.value)
const save = () => {
    if (!window.confirm(`Take ৳ ${money(need.value)} from ${props.student.name}${change.value > 0 ? ` and return ৳ ${money(change.value)}` : ''}?`)) return
    router.post(route('fee.collect.store', props.student.id), { ...choice, payments: payments.value, token: props.token, confirmed: confirmed.value, note: note.value || null },
        { preserveScroll: true, preserveState: true, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false }, onError: () => refresh() })
}
</script>

<template>
    <Shell title="Fee Collection" :subtitle="`Today: ${today.receipts} receipt(s), ৳ ${today.total} collected by you`">
        <template #actions>
            <Link v-if="student" :href="route('fee.collect')" class="btn">← Another student</Link>
        </template>
        <template v-if="!student">
            <StudentSearch :q="filters.q" :found="found" :classes="classes" :class-id="filters.class_id" @pick="pick" />
            <div class="mt-4 flex flex-wrap items-end gap-3 rounded-lg border-2 border-brand-600 bg-white p-3 text-sm dark:bg-slate-900">
                <span><b>Student Fees Memo, whole class</b><span class="block text-xs text-slate-500 dark:text-slate-400">Choose a class to print or save as PDF the memo of every student who owes fees.</span></span>
                <label><span class="field-label">Class</span><select v-model="memoClass" class="field !w-64"><option value="">Choose a class</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option></select></label>
                <CopyPicker v-model="printing" :all="copies.all" />
                <a v-if="memoClass" :href="classMemoUrl" target="_blank" rel="noopener" class="btn btn-primary sm:ml-auto">🖨 Print / PDF memos</a>
                <button v-else type="button" class="btn sm:ml-auto" disabled>🖨 Print / PDF memos</button>
            </div>
        </template>
        <template v-else>
            <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900">
                <b class="text-base">{{ student.name }}</b><span>{{ student.code }}</span><span>{{ student.class }}, roll {{ student.roll }}</span><span class="text-slate-500">{{ student.session }}</span>
                <span v-if="student.guardian" class="text-slate-500">{{ student.guardian }} {{ student.phone }}</span>
                <span class="flex-1" /><span v-if="Number(student.advance) > 0" class="badge bg-green-100 text-green-900">Advance held ৳ {{ student.advance }}</span>
                <Link :href="route('fee.ledger', { student: student.id })" class="font-medium text-brand-700 hover:underline">Ledger</Link>
            </div>
            <dl class="mb-3 grid grid-cols-2 gap-2 lg:grid-cols-5">
                <div v-for="c in [
                    { label: 'Total due now', value: student.month.total, note: Number(student.month.late) ? `with late fee ${student.month.late}` : '', strong: true },
                    { label: 'Earlier due', value: student.month.previous, note: `before ${student.month.label}` },
                    { label: `Fee of ${student.month.label}`, value: student.month.charged, note: Number(student.month.charged) ? '' : 'not raised yet' },
                    { label: 'Still due this month', value: student.month.due, note: '' },
                    { label: 'Paid this month', value: student.month.paid, note: '' },
                ]" :key="c.label" class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                    <dt class="text-xs text-slate-500 dark:text-slate-400">{{ c.label }}</dt>
                    <dd class="text-lg font-semibold tabular-nums" :class="c.strong && Number(c.value) && 'text-red-700 dark:text-red-400'">৳ {{ c.value }}</dd>
                    <dd v-if="c.note" class="text-xs text-slate-500 dark:text-slate-400">{{ c.note }}</dd>
                </div>
            </dl>
            <div v-if="student.dues.length" class="mb-3 flex flex-wrap items-center gap-3 rounded-lg border-2 border-brand-600 bg-white p-3 text-sm dark:bg-slate-900">
                <span><b>Due slip (বকেয়া রশিদ)</b><span class="block text-xs text-slate-500">{{ choice.dues.length ? `${choice.dues.length} ticked due(s)` : 'every open due' }}</span></span>
                <CopyPicker v-model="printing" :all="copies.all" />
                <a :href="slipUrl" target="_blank" rel="noopener" class="btn btn-primary sm:ml-auto">🖨 Print slip / PDF</a>
            </div>
            <p v-if="student.waivers.length" class="mb-3 text-sm text-slate-600 dark:text-slate-400">Waivers: <span v-for="(w, i) in student.waivers" :key="i" class="mr-3">{{ w.type }} on {{ w.head }} {{ w.mode === 'percent' ? `${Number(w.value)}%` : `৳ ${w.value}` }} (to {{ w.ends_on }})</span></p>
            <div class="grid gap-4 lg:grid-cols-3">
                <div class="min-w-0 lg:col-span-2">
                    <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                        <table class="data-table sm:min-w-[640px]"><thead><tr><th class="!w-8"><input v-model="allChosen" type="checkbox" aria-label="Choose all"></th><th>Fee and period</th><th class="hidden text-right sm:table-cell">Fee</th><th class="hidden text-right sm:table-cell">Waiver</th><th class="text-right">Due</th><th class="text-right">Late fee</th><th v-if="quote?.order === 'manual'" class="text-right">Pay now</th><th class="hidden text-right sm:table-cell">Will stay</th></tr></thead>
                            <tbody><tr v-for="d in student.dues" :key="d.id" :class="choice.dues.includes(d.id) && 'bg-brand-50/60 dark:bg-slate-800'">
                                <td><input v-model="choice.dues" type="checkbox" :value="d.id" :aria-label="`${d.head} ${d.period}`"></td>
                                <td><b>{{ d.head }}</b> · {{ d.period }}<span class="block text-xs" :class="d.overdue ? 'font-medium text-red-700' : 'text-slate-500'">{{ d.overdue ? 'Overdue since' : 'Due' }} {{ d.due_date }}<template v-if="Number(d.settled)"> · {{ d.settled }} already settled</template></span></td>
                                <td class="hidden text-right tabular-nums sm:table-cell">{{ d.amount }}</td><td class="hidden text-right tabular-nums sm:table-cell">{{ Number(d.waiver) ? d.waiver : '' }}</td><td class="text-right font-semibold tabular-nums">{{ d.open }}</td>
                                <td class="text-right tabular-nums"><template v-if="Number(d.late)">{{ d.late }}<label v-if="quote?.limits.may_waive && choice.dues.includes(d.id)" class="block whitespace-nowrap text-xs text-slate-500"><input v-model="choice.waive" type="checkbox" :value="d.id"> waive</label></template></td>
                                <td v-if="quote?.order === 'manual'" class="text-right"><input v-if="choice.dues.includes(d.id)" v-model="choice.amounts[d.id]" class="field ml-auto !h-8 !w-28 text-right" inputmode="decimal" placeholder="All" :aria-label="`Amount for ${d.head} ${d.period}`"></td>
                                <td class="hidden text-right tabular-nums text-slate-500 sm:table-cell">{{ quote?.rows[d.id]?.after ?? '' }}</td></tr>
                                <tr v-if="!student.dues.length"><td :colspan="8" class="py-6 text-center text-slate-500">Nothing is due.</td></tr></tbody></table>
                    </div>
                    <details v-if="student.cancelled.length" class="mt-3 text-sm text-slate-500"><summary class="cursor-pointer">Cancelled dues ({{ student.cancelled.length }})</summary>
                        <ul class="mt-1"><li v-for="c in student.cancelled" :key="c.id"><span class="line-through">{{ c.head }} · {{ c.period }} · {{ c.amount }}</span> <span class="badge bg-red-100 text-red-800">Cancelled</span> {{ c.reason }}</li></ul></details>
                    <p v-if="student.receipts.length" class="mt-3 text-sm text-slate-500">Recent receipts: <Link v-for="r in student.receipts" :key="r.id" :href="route('fee.receipt', r.id)" class="mr-3 font-medium text-brand-700 hover:underline" :class="r.status === 'cancelled' && 'line-through'">{{ r.receipt_no }} (৳ {{ r.total }})</Link></p>
                </div>
                <aside v-if="can.collect" class="space-y-3 self-start rounded-lg border border-slate-200 bg-white p-3 text-sm lg:sticky lg:top-4 dark:border-slate-800 dark:bg-slate-900">
                    <dl v-if="quote" class="grid grid-cols-2 gap-y-1 tabular-nums">
                        <dt>Chosen dues</dt><dd class="text-right">{{ quote.totals.open }}</dd><dt>Late fee</dt><dd class="text-right">{{ quote.totals.late }}</dd>
                        <template v-if="Number(quote.totals.discount)"><dt>Discount</dt><dd class="text-right">− {{ quote.totals.discount }}</dd></template>
                        <template v-if="Number(quote.totals.waived)"><dt>Late fee waived</dt><dd class="text-right">{{ quote.totals.waived }}</dd></template>
                    </dl>
                    <label v-if="quote?.order !== 'manual' && quote?.limits.partial" class="block"><span class="field-label">Pay part of the chosen dues (leave empty for all)</span><input v-model="choice.amount" class="field text-right" inputmode="decimal" :placeholder="quote?.totals.need"><span v-if="Number(quote.limits.minimum)" class="text-xs text-slate-500">At least {{ quote.limits.minimum }}</span></label>
                    <div v-if="quote?.limits.may_discount" class="grid grid-cols-2 gap-2"><label><span class="field-label">Discount (max {{ quote.limits.discount }})</span><input v-model="choice.discount" class="field text-right" inputmode="decimal"></label><label><span class="field-label">Reason</span><input v-model="choice.discount_reason" class="field" maxlength="255"></label></div>
                    <label v-if="choice.waive.length" class="block"><span class="field-label">Reason for waiving the late fee *</span><input v-model="choice.waive_reason" class="field" maxlength="255"></label>
                    <label v-if="quote?.limits.may_advance" class="block"><span class="field-label">Advance (max {{ quote.limits.advance }})</span><input v-model="choice.advance" class="field text-right" inputmode="decimal"></label>
                    <div class="flex items-baseline justify-between border-y border-slate-200 py-2 dark:border-slate-700"><b>To collect</b><b class="text-xl tabular-nums" aria-live="polite">৳ {{ money(need) }}</b></div>
                    <div v-for="(p, i) in payments" :key="i" class="grid grid-cols-[1fr_6.5rem_auto] gap-2">
                        <select v-model="p.method" class="field" :aria-label="`Payment method ${i + 1}`"><option v-for="m in methods" :key="m.id" :value="m.id">{{ m.name }}</option></select>
                        <input v-model="p.amount" class="field text-right" inputmode="decimal" placeholder="Amount" :aria-label="`Amount ${i + 1}`" @input="typed = true">
                        <button type="button" class="text-slate-400 hover:text-red-700" :class="payments.length < 2 && 'invisible'" aria-label="Remove" @click="payments.splice(i, 1)">×</button>
                        <input v-if="methodOf(p.method)?.reference !== 'none'" v-model="p.reference" class="field col-span-3" maxlength="80" :placeholder="methodOf(p.method)?.reference === 'cheque_number' ? 'Cheque number *' : 'Transaction ID *'">
                    </div>
                    <button v-if="methods.length > 1" type="button" class="font-medium text-brand-700 hover:underline" @click="addPayment">+ Split with another method</button>
                    <p v-if="!methods.length" class="text-orange-700">No payment method is active. Set one up under Setup → Payment Methods.</p>
                    <dl v-if="quote" class="grid grid-cols-2 gap-y-1 tabular-nums">
                        <dt>Paid</dt><dd class="text-right">{{ money(offered) }}</dd>
                        <dt :class="change < 0 && 'text-red-700'">{{ change < 0 ? 'Short' : 'Change' }}</dt><dd class="text-right font-semibold" :class="change < 0 && 'text-red-700'">{{ money(Math.abs(change)) }}</dd>
                        <dt>Due remaining</dt><dd class="text-right">{{ quote.totals.remaining }}</dd>
                    </dl>
                    <input v-model="note" class="field" maxlength="255" placeholder="Note (optional)">
                    <p v-for="e in quote?.errors" :key="e" class="text-red-700" role="alert">{{ e }}</p>
                    <p v-if="problem" class="text-red-700" role="alert">{{ problem }}</p>
                    <label v-for="w in quote?.warnings" :key="w" class="flex gap-2 rounded-md bg-yellow-50 p-2 text-yellow-900"><input v-model="confirmed" type="checkbox" class="mt-0.5"><span>{{ w }} Collect anyway.</span></label>
                    <button type="button" class="btn btn-primary w-full !h-11" :disabled="!ready || busy" @click="save">{{ busy ? 'Saving…' : 'Save and open receipt' }}</button>
                </aside>
            </div>
        </template>
    </Shell>
</template>
