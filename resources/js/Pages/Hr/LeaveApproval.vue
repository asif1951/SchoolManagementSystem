<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'
import { reactive, ref } from 'vue'

const props = defineProps({ status: String, president: String, leaves: Object })
const remarks = reactive({})
const busy = ref(false)
const send = (url, data) => router.post(url, data, { preserveScroll: true, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false } })
const decide = (l, status) => {
    const by = l.head ? `\n\nThis records the decision of the committee President, ${props.president ?? '(none)'}.` : ''
    if (window.confirm(`${status === 'approved' ? 'Approve' : 'Reject'} the leave of ${l.name}?${by}`)) send(route('hr.leave.decide', l.id), { status, remarks: remarks[l.id] || null })
}
const cancel = (l) => { if (window.confirm(`Cancel the application of ${l.name}?`)) send(route('hr.leave.cancel', l.id), {}) }
const look = { pending: 'bg-yellow-100 text-yellow-900', approved: 'bg-green-100 text-green-900', rejected: 'bg-red-100 text-red-900', cancelled: 'bg-slate-200 text-slate-700' }
</script>

<template>
    <Shell title="Leave Approval" subtitle="The head teacher decides; the head teacher's own leave is decided by the committee President.">
        <nav class="mb-3 flex gap-1 overflow-x-auto rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900" role="tablist">
            <button v-for="s in ['pending', 'approved', 'rejected', 'cancelled', 'all']" :key="s" type="button" role="tab" :aria-selected="status === s" class="rounded-md px-3 py-2 text-sm font-semibold capitalize" :class="status === s ? 'bg-brand-700 text-white' : 'hover:bg-slate-100 dark:hover:bg-slate-800'" @click="router.get(route('hr.leave.approval', { status: s }))">{{ s }}</button>
        </nav>
        <p v-if="!leaves.data.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">{{ status === 'pending' ? 'Nothing is waiting for approval.' : 'No application.' }}</p>
        <article v-for="l in leaves.data" :key="l.id" class="mb-3 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-center gap-2"><b class="text-base">{{ l.name }}</b><span class="text-slate-500">{{ l.uid }} · {{ l.kind === 'teacher' ? 'Teacher' : 'Staff' }}</span><span v-if="l.head" class="badge bg-brand-100 text-brand-900">Head teacher · President decides</span><span class="flex-1" /><span class="badge capitalize" :class="look[l.status]">{{ l.status }}</span></div>
            <p class="mt-1 flex flex-wrap gap-x-5 gap-y-1"><span><b>{{ l.type }}</b>{{ l.half_day ? ' (half day)' : '' }}</span><span>{{ l.starts_on }}<template v-if="l.ends_on !== l.starts_on"> – {{ l.ends_on }}</template></span><span>{{ l.days }} day(s)</span>
                <span v-if="l.substitute">Substitute: {{ l.substitute }}</span><a v-if="l.document" class="font-medium text-brand-700 hover:underline" :href="route('hr.leave.document', l.id)">⇩ {{ l.document }}</a></p>
            <p class="mt-1 whitespace-pre-wrap">{{ l.reason }}</p>
            <p class="mt-1 text-xs text-slate-500">Entered by {{ l.applied_by || '—' }} on {{ l.applied_on }} ({{ l.source }})<template v-if="l.balance"> · balance {{ l.balance.remaining ?? 'no limit' }} (used {{ l.balance.used }}, waiting {{ l.balance.pending }})</template></p>
            <p v-if="l.status !== 'pending' && (l.approver || l.remarks)" class="mt-1 text-xs">{{ l.approver ? `Decided by ${l.approver}. ` : '' }}{{ l.remarks }}</p>
            <div v-if="l.status === 'pending'" class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                <template v-if="l.can_decide">
                    <p v-if="l.head && !president" class="w-full text-red-700">No President in an active committee. Add one under Committees first.</p>
                    <input v-model="remarks[l.id]" class="field !w-72" maxlength="500" placeholder="Remarks (required to reject)" :aria-label="`Remarks for ${l.name}`">
                    <button type="button" class="btn btn-primary" :disabled="busy || (l.head && !president)" @click="decide(l, 'approved')">Approve</button>
                    <button type="button" class="btn btn-danger" :disabled="busy || (l.head && !president)" @click="decide(l, 'rejected')">Reject</button>
                </template>
                <span v-else class="text-slate-500">{{ l.head ? 'The committee President decides; someone who manages committees records it.' : 'The head teacher decides this one.' }}</span>
                <span class="flex-1" /><button type="button" class="text-red-700 hover:underline" @click="cancel(l)">Cancel application</button>
            </div>
        </article>
        <nav v-if="leaves.last_page > 1" class="mt-3 flex items-center gap-3 text-sm" aria-label="Pages"><Link v-if="leaves.prev_page_url" :href="leaves.prev_page_url" class="btn">‹ Previous</Link><span>Page {{ leaves.current_page }} of {{ leaves.last_page }}</span><Link v-if="leaves.next_page_url" :href="leaves.next_page_url" class="btn">Next ›</Link></nav>
    </Shell>
</template>
