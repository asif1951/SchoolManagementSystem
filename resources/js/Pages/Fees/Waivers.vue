<script setup>
import StudentSearch from '@/Components/Fees/StudentSearch.vue'
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'

const props = defineProps({ waivers: Object, status: String, q: String, found: Array, heads: Array, types: Array, me: Number, admin: Boolean, can: Object })
const year = new Date().getFullYear()
const form = useForm({ student_id: null, fee_head_id: '', waiver_type_id: '', mode: 'percent', value: '', starts_on: `${year}-01-01`, ends_on: `${year}-12-31`, reason: '' })
const open = ref(false)
const chosen = ref(null)
const save = () => form.post(route('fee.waivers.store'), { preserveScroll: true, preserveState: true, onSuccess: () => { open.value = false; chosen.value = null; form.reset() } })
const keep = { preserveScroll: true, preserveState: true }
const decide = (w, approve) => {
    const remarks = approve ? null : window.prompt('Why is it rejected?')
    if (!approve && !remarks) return
    router.post(route('fee.waivers.decide', w.id), { approve, remarks }, keep)
}
const end = (w) => { if (window.confirm(`End this waiver of ${w.name} from today?`)) router.post(route('fee.waivers.end', w.id), {}, keep) }
const type = useForm({ id: null, name: '', is_active: true })
const saveType = () => type.post(route('fee.waiver-types'), { ...keep, onSuccess: () => type.reset() })
const colours = { pending: 'bg-yellow-100 text-yellow-900', approved: 'bg-green-100 text-green-900', rejected: 'bg-red-100 text-red-800', ended: 'bg-slate-200 text-slate-700' }
</script>

<template>
    <Shell title="Waivers / Scholarship" subtitle="Approved waivers are taken off automatically when dues are raised.">
        <template #actions>
            <label><span class="field-label">Status</span><select class="field !w-40" :value="status" @change="router.get(route('fee.waivers'), $event.target.value ? { status: $event.target.value } : {})"><option value="">All</option><option v-for="(c, k) in colours" :key="k" :value="k">{{ k }}</option></select></label>
            <button v-if="can.discount" type="button" class="btn btn-primary" @click="open = !open">+ New waiver</button>
        </template>
        <div v-if="open" class="mb-4 rounded-lg border-2 border-brand-600 bg-white p-4 text-sm dark:bg-slate-900">
            <StudentSearch v-if="!chosen" :q="q" :found="found" :only="['found', 'q']" @pick="(s) => { chosen = s; form.student_id = s.id }" />
            <form v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="save">
                <p class="sm:col-span-2 lg:col-span-4"><b>{{ chosen.name }}</b> · {{ chosen.code }} · {{ chosen.class }} <button type="button" class="ml-2 text-brand-700 hover:underline" @click="chosen = null">Change</button></p>
                <label><span class="field-label">Type *</span><select v-model="form.waiver_type_id" class="field" required><option value="">Choose</option><option v-for="t in types.filter((x) => x.is_active)" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
                <label><span class="field-label">Fee head *</span><select v-model="form.fee_head_id" class="field" required><option value="">Choose</option><option v-for="h in heads" :key="h.id" :value="h.id">{{ h.name_en }}</option></select></label>
                <label><span class="field-label">As</span><select v-model="form.mode" class="field"><option value="percent">Percentage</option><option value="fixed">Fixed amount</option></select></label>
                <label><span class="field-label">{{ form.mode === 'percent' ? 'Percentage' : 'Amount (৳)' }} *</span><input v-model="form.value" class="field" inputmode="decimal" required></label>
                <label><span class="field-label">From *</span><input v-model="form.starts_on" type="date" class="field" required></label>
                <label><span class="field-label">To *</span><input v-model="form.ends_on" type="date" class="field" :min="form.starts_on" required></label>
                <label class="sm:col-span-2"><span class="field-label">Reason *</span><input v-model="form.reason" class="field" maxlength="255" required></label>
                <p v-for="(e, k) in form.errors" :key="k" class="text-red-700 sm:col-span-2 lg:col-span-4">{{ e }}</p>
                <div class="sm:col-span-2 lg:col-span-4"><button type="submit" class="btn btn-primary" :disabled="form.processing">Send for approval</button></div>
            </form>
        </div>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[860px]"><thead><tr><th>Student</th><th>Waiver</th><th>Dates</th><th>Reason</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody><tr v-for="w in waivers.data" :key="w.id"><td><b>{{ w.name }}</b><span class="block text-xs text-slate-500">{{ w.code }}</span></td><td>{{ w.type }}<span class="block text-xs text-slate-500">{{ w.head }}: {{ w.mode === 'percent' ? `${Number(w.value)}%` : `৳ ${w.value}` }}</span></td>
                    <td class="whitespace-nowrap">{{ w.starts_on }}<br>{{ w.ends_on }}</td><td>{{ w.reason }}<span class="block text-xs text-slate-500">Asked by {{ w.asked_by }}<template v-if="w.decided_by"> · decided by {{ w.decided_by }}</template><template v-if="w.remarks"> · {{ w.remarks }}</template></span></td>
                    <td><span class="badge" :class="colours[w.status]">{{ w.status }}</span></td>
                    <td class="whitespace-nowrap"><template v-if="can.approve && w.status === 'pending' && (admin || w.requested_by !== me)"><button type="button" class="mr-3 font-medium text-green-800 hover:underline" @click="decide(w, true)">Approve</button><button type="button" class="text-red-700 hover:underline" @click="decide(w, false)">Reject</button></template><button v-else-if="can.approve && w.status === 'approved'" type="button" class="text-red-700 hover:underline" @click="end(w)">End</button></td></tr>
                    <tr v-if="!waivers.data.length"><td colspan="6" class="py-6 text-center text-slate-500">No waiver here.</td></tr></tbody></table>
        </div>
        <nav v-if="waivers.last_page > 1" class="mt-3 flex flex-wrap gap-1" aria-label="Pages"><component :is="l.url ? Link : 'span'" v-for="(l, i) in waivers.links" :key="i" :href="l.url" class="rounded border px-3 py-1 text-sm" :class="l.active ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-200'" v-html="l.label" /></nav>
        <details v-if="can.setup" class="mt-6 rounded-lg border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900"><summary class="cursor-pointer font-semibold">Waiver types</summary>
            <ul class="my-2 flex flex-wrap gap-2"><li v-for="t in types" :key="t.id"><button type="button" class="badge" :class="t.is_active ? 'bg-brand-100 text-brand-900' : 'bg-slate-200 text-slate-600'" @click="Object.assign(type, { id: t.id, name: t.name, is_active: !!t.is_active })">{{ t.name }}</button></li></ul>
            <form class="flex flex-wrap items-end gap-2" @submit.prevent="saveType"><label><span class="field-label">{{ type.id ? 'Edit type' : 'New type' }}</span><input v-model="type.name" class="field !w-64" maxlength="80" required></label><label class="flex items-center gap-1.5 pb-2"><input v-model="type.is_active" type="checkbox"> Active</label><button type="submit" class="btn btn-primary" :disabled="type.processing">Save</button><button v-if="type.id" type="button" class="btn" @click="type.reset()">New</button><p v-for="(e, k) in type.errors" :key="k" class="w-full text-red-700">{{ e }}</p></form>
        </details>
    </Shell>
</template>
