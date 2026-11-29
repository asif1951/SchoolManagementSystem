<script setup>
import StudentSearch from '@/Components/Fees/StudentSearch.vue'
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'

const props = defineProps({ classes: Array, session: String, batch: Object, heads: Array, q: String, found: Array, student: Object, requests: Object, me: Number, admin: Boolean, can: Object })
const tab = ref(props.student || props.q ? 'student' : 'batch')
const keep = { preserveScroll: true, preserveState: true }
const sessions = computed(() => [...new Set(props.classes.map((c) => c.session))])
const mine = computed(() => props.classes.filter((c) => c.session === props.session))
const go = (change) => {
    const p = { session: props.session, class_id: props.batch.class_id, period: props.batch.period, head: props.batch.head, ...change }
    router.get(route('fee.cancellations'), Object.fromEntries(Object.entries(p).filter(([, v]) => v)), keep)
}
const form = useForm({ kind: 'batch', reason: '', dues: [], student_id: null, session: '', class_id: null, period: '', head: null })
watch(() => props.student?.id, () => { form.dues = [] })
const send = (kind) => {
    form.transform((d) => (kind === 'batch'
        ? { kind, reason: d.reason, session: props.session, class_id: props.batch.class_id, period: props.batch.period, head: props.batch.head || null }
        : { kind, reason: d.reason, student_id: props.student.id, dues: d.dues }))
        .post(route('fee.cancellations.store'), { preserveScroll: true, onSuccess: () => form.reset() })
}
const lists = reactive({})
const show = async (r) => {
    if (lists[r.id]) { delete lists[r.id]; return }
    lists[r.id] = (await window.axios.get(route('fee.cancellations.items', r.id))).data
}
const busy = ref(false)
const decide = (r, approve) => {
    const remarks = approve ? null : window.prompt('Why is it rejected?')
    if (!approve && !remarks) return
    if (approve && !window.confirm(`Cancel ${r.dues} due(s) of ৳ ${r.amount}? The fee is taken out of income and receivable in the ledger.`)) return
    router.post(route('fee.cancellations.decide', r.id), { approve, remarks }, { ...keep, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false; Object.keys(lists).forEach((k) => delete lists[k]) } })
}
const colours = { pending: 'bg-yellow-100 text-yellow-900', approved: 'bg-green-100 text-green-900', rejected: 'bg-red-100 text-red-800' }
</script>

<template>
    <Shell title="Due Cancellation" subtitle="For dues raised by mistake. To reduce a correct fee, use Waivers.">
        <section v-if="can.reverse" class="mb-5 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-3 flex gap-2" role="tablist"><button v-for="[k, l] in [['batch', 'A whole batch'], ['student', 'One student']]" :key="k" type="button" role="tab" :aria-selected="tab === k" class="btn" :class="tab === k && 'btn-primary'" @click="tab = k; form.clearErrors()">{{ l }}</button></div>
            <template v-if="tab === 'batch'">
                <div class="grid gap-3 sm:grid-cols-4">
                    <label><span class="field-label">Session</span><select class="field" :value="session" @change="go({ session: $event.target.value, class_id: '', period: '' })"><option v-for="s in sessions" :key="s">{{ s }}</option></select></label>
                    <label><span class="field-label">Class</span><select class="field" :value="batch.class_id" @change="go({ class_id: $event.target.value, period: '' })"><option value="">Choose</option><option v-for="c in mine" :key="c.id" :value="c.id">{{ c.label }}</option></select></label>
                    <label><span class="field-label">Period raised</span><select class="field" :value="batch.period" :disabled="!batch.class_id" @change="go({ period: $event.target.value })"><option value="">Choose</option><option v-for="p in batch.periods" :key="p.key" :value="p.key">{{ p.label }}</option></select></label>
                    <label><span class="field-label">Fee head</span><select class="field" :value="batch.head" @change="go({ head: $event.target.value })"><option value="">All fee heads</option><option v-for="h in heads" :key="h.id" :value="h.id">{{ h.name_en }}</option></select></label>
                </div>
                <form v-if="batch.check" class="mt-3" @submit.prevent="send('batch')">
                    <p><b>{{ batch.check.dues }} due(s), ৳ {{ batch.check.amount }}</b> can be cancelled.
                        <span v-if="batch.check.received" class="text-orange-700"> {{ batch.check.received }} left out: money has been received on them (cancel those receipts first).</span>
                        <span v-if="batch.check.waiting" class="text-orange-700"> {{ batch.check.waiting }} already waiting for approval.</span></p>
                    <div class="mt-2 flex flex-wrap items-end gap-2"><label class="min-w-0 flex-1"><span class="field-label">Reason *</span><input v-model="form.reason" class="field" maxlength="255" required></label><button type="submit" class="btn btn-primary" :disabled="form.processing || !batch.check.dues">Send for approval</button></div>
                </form>
            </template>
            <template v-else>
                <StudentSearch v-if="!student" :q="q" :found="found" :only="['found', 'q']" @pick="(s) => go({ student: s.id })" />
                <form v-else @submit.prevent="send('student')">
                    <p class="mb-2"><b>{{ student.name }}</b> · {{ student.code }} · {{ student.class }} <button type="button" class="ml-2 text-brand-700 hover:underline" @click="router.get(route('fee.cancellations'))">Change</button></p>
                    <p v-if="!student.dues.length" class="text-slate-500">No open due.</p>
                    <label v-for="d in student.dues" :key="d.id" class="flex flex-wrap items-center gap-2 py-1" :class="d.received && 'opacity-60'"><input v-model="form.dues" type="checkbox" :value="d.id" :disabled="d.received"><span>{{ d.head }} · {{ d.period }} · ৳ {{ d.amount }}</span><span v-if="d.received" class="text-xs text-orange-700">money received: cancel the receipt first</span></label>
                    <div class="mt-2 flex flex-wrap items-end gap-2"><label class="min-w-0 flex-1"><span class="field-label">Reason *</span><input v-model="form.reason" class="field" maxlength="255" required></label><button type="submit" class="btn btn-primary" :disabled="form.processing || !form.dues.length">Send for approval</button></div>
                </form>
            </template>
            <p v-for="(e, k) in form.errors" :key="k" class="mt-2 text-red-700">{{ e }}</p>
        </section>

        <p v-if="!requests.data.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No cancellation yet.</p>
        <article v-for="r in requests.data" :key="r.id" class="mb-3 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="badge" :class="colours[r.status]">{{ r.status }}</span><b>{{ r.title }}</b><span class="tabular-nums">{{ r.dues }} due(s) · ৳ {{ r.amount }}</span><span class="flex-1" />
                <button type="button" class="font-medium text-brand-700 hover:underline" @click="show(r)">{{ lists[r.id] ? 'Hide' : 'Show' }} dues</button>
                <template v-if="can.approve && r.status === 'pending' && (admin || r.requested_by !== me)"><button type="button" class="btn btn-primary !h-8" :disabled="busy" @click="decide(r, true)">Approve</button><button type="button" class="font-medium text-red-700 hover:underline" :disabled="busy" @click="decide(r, false)">Reject</button></template>
            </div>
            <p class="mt-1">{{ r.reason }}</p>
            <p class="text-xs text-slate-500">Asked by {{ r.asked_by }} on {{ r.asked_on }}<template v-if="r.decided_by"> · decided by {{ r.decided_by }}</template><template v-if="r.remarks"> · {{ r.remarks }}</template></p>
            <div v-if="lists[r.id]" class="mt-2 max-h-72 overflow-auto rounded-md border border-slate-200 dark:border-slate-700">
                <table class="data-table min-w-[560px]"><thead><tr><th>Student</th><th>Fee</th><th class="text-right">Amount</th><th class="text-right">Waiver</th><th>State</th></tr></thead>
                    <tbody><tr v-for="i in lists[r.id]" :key="i.id"><td>{{ i.name }}<span class="ml-2 text-xs text-slate-500">{{ i.code }}</span></td><td>{{ i.head }} · {{ i.period }}</td><td class="text-right">{{ i.amount }}</td><td class="text-right">{{ Number(i.waiver) ? i.waiver : '' }}</td>
                        <td>{{ i.cancelled ? `Cancelled (${i.voucher_no})` : r.status === 'pending' ? 'Waiting' : 'Kept' }}</td></tr></tbody></table>
            </div>
        </article>
        <nav v-if="requests.last_page > 1" class="mt-3 flex flex-wrap gap-1" aria-label="Pages"><component :is="l.url ? Link : 'span'" v-for="(l, i) in requests.links" :key="i" :href="l.url" class="rounded border px-3 py-1 text-sm" :class="l.active ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-200'" v-html="l.label" /></nav>
    </Shell>
</template>
