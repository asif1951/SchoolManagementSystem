<script setup>
import Frame from '@/Components/Library/Frame.vue'
import Modal from '@/Components/Library/Modal.vue'
import Picker from '@/Components/Library/Picker.vue'
import Pager from '@/Components/Pager.vue'
import { useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import { act, useLibFilters } from '@/library/filters'
import { STATUS_CLASS, input, label, panel, plain, primary, select, small } from '@/library/ui'

const props = defineProps({ rows: Object, filters: Object, names: Object, can: Object })
const f = useLibFilters('lib.transfers', {}, props.filters)
const adding = ref(false)
const book = ref(null)
const form = useForm({ book_id: '', from_scope: 'school', qty: 1, note: '' })
const open = () => { form.clearErrors(); form.reset(); book.value = null; adding.value = true }
const save = () => { form.book_id = book.value?.id ?? ''; form.post(route('lib.transfers.store'), { preserveScroll: true, onSuccess: () => { adding.value = false } }) }
const decide = (t, d) => { if (confirm(d === 'approve' ? `Move ${t.qty} × ${t.book}?` : 'Reject this transfer?')) act('post', route('lib.transfers.decide', { transfer: t.id, decision: d })) }
</script>

<template>
    <Frame scope="school" title="Book Transfers" subtitle="Moving books between the two libraries needs a request and an approval.">
        <template #actions><button v-if="can.request" type="button" :class="primary" @click="open">+ Ask for a transfer</button></template>
        <section :class="[panel, 'mb-3 grid grid-cols-2 gap-3 p-4 md:grid-cols-4']">
            <div class="col-span-2"><label :class="label" for="ts">Search number, title or code</label><input id="ts" v-model="f.search" type="search" :class="input" /></div>
            <div><label :class="label" for="tst">Status</label><select id="tst" v-model="f.status" :class="select"><option value="">All</option><option value="pending">Waiting</option><option value="approved">Approved</option><option value="rejected">Rejected</option></select></div>
        </section>
        <div :class="[panel, 'overflow-x-auto']">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800/50"><tr><th class="px-3 py-2">No</th><th class="px-3 py-2">Book</th><th class="px-3 py-2">Move</th><th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2">Asked by</th><th class="px-3 py-2">Status</th><th class="px-3 py-2"></th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800"><tr v-for="t in rows.data" :key="t.id" class="whitespace-nowrap">
                    <td class="px-3 py-2 font-mono text-xs">{{ t.no }}</td><td class="px-3 py-2">{{ t.book }}</td><td class="px-3 py-2 text-xs">{{ names[t.from] }} → {{ names[t.to] }}</td><td class="px-3 py-2 text-right tabular-nums">{{ t.qty }}</td>
                    <td class="px-3 py-2 text-xs">{{ t.by }}<span class="block text-slate-500">{{ t.at }}</span></td>
                    <td class="px-3 py-2"><span :class="['rounded-full px-2 py-0.5 text-xs font-semibold', STATUS_CLASS[t.status]]">{{ t.status }}</span><span v-if="t.decided_by" class="block text-xs text-slate-500">{{ t.decided_by }} · {{ t.decided_at }}</span></td>
                    <td class="px-3 py-2 text-right"><template v-if="can.approve && t.status === 'pending'"><button type="button" :class="small" @click="decide(t, 'approve')">Approve</button> <button type="button" :class="[small, 'text-red-700']" @click="decide(t, 'reject')">Reject</button></template></td></tr></tbody>
            </table>
            <p v-if="!rows.data.length" class="px-4 py-10 text-center text-sm text-slate-500">No transfer yet.</p>
        </div>
        <Pager :page="rows" />
        <Modal v-if="adding" title="Ask for a transfer" @close="adding = false">
            <form class="grid gap-3" @submit.prevent="save">
                <label><span :class="label">Take books from *</span><select v-model="form.from_scope" :class="select" @change="book = null"><option value="school">School Book Library → Business Library</option><option value="business">Business Library → School Book Library</option></select></label>
                <div><span :class="label">Book *</span><Picker :key="form.from_scope" v-model="book" :url="route('lib.search.books')" :params="{ scope: form.from_scope }" /></div>
                <label><span :class="label">Copies *</span><input v-model="form.qty" type="number" min="1" required :class="input" /></label>
                <label><span :class="label">Reason</span><input v-model="form.note" maxlength="200" :class="input" /></label>
                <div class="flex justify-end gap-2"><button type="button" :class="plain" @click="adding = false">Cancel</button><button type="submit" :class="primary" :disabled="form.processing || !book">Send for approval</button></div>
            </form>
        </Modal>
    </Frame>
</template>
