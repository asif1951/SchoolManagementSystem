<script setup>
import Frame from '@/Components/Library/Frame.vue'
import Modal from '@/Components/Library/Modal.vue'
import Picker from '@/Components/Library/Picker.vue'
import Pager from '@/Components/Pager.vue'
import { router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { act, useLibFilters } from '@/library/filters'
import { STATUS_CLASS, input, label, panel, plain, primary, select, small } from '@/library/ui'

const props = defineProps({ rows: Object, filters: Object, statuses: Object, classes: Array, sessions: Array, can: Object })
const f = useLibFilters('lib.dist', {}, props.filters)
const today = new Date().toISOString().slice(0, 10)

// give books
const giving = ref(false)
const book = ref(null)
const students = ref([])
const picked = ref(new Set())
const give = useForm({ class_id: '', book_id: '', student_ids: [], qty: 1, given_on: today, note: '' })
const loadStudents = async () => {
    students.value = []; picked.value = new Set()
    if (!give.class_id || !book.value) return
    const qs = new URLSearchParams({ class_id: give.class_id, book_id: book.value.id }).toString()
    const res = await fetch(route('lib.dist.students') + '?' + qs, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
    if (res.ok) { students.value = await res.json(); picked.value = new Set(students.value.filter((s) => !s.held).map((s) => s.id)) }
}
const free = computed(() => students.value.filter((s) => !s.held))
const toggleAll = () => { picked.value = picked.value.size === free.value.length ? new Set() : new Set(free.value.map((s) => s.id)) }
const flip = (id) => { const s = new Set(picked.value); s.has(id) ? s.delete(id) : s.add(id); picked.value = s }
const openGive = () => { give.clearErrors(); give.reset(); book.value = null; students.value = []; picked.value = new Set(); giving.value = true }
const saveGive = () => {
    give.book_id = book.value?.id ?? ''
    give.student_ids = [...picked.value]
    give.post(route('lib.dist.store'), { preserveScroll: true, onSuccess: () => { giving.value = false } })
}

// take back / damaged / lost
const closing = ref(null)
const close = useForm({ action: 'returned', note: '', closed_on: today })
const openClose = (d) => { close.reset(); close.closed_on = today; closing.value = d }
const saveClose = () => close.post(route('lib.dist.close', closing.value.id), { preserveScroll: true, onSuccess: () => { closing.value = null } })
const cancel = (d) => { if (confirm(`Cancel ${d.no}? The book goes back to the stock.`)) act('delete', route('lib.dist.destroy', d.id)) }
</script>

<template>
    <Frame scope="school" title="Book Distribution" subtitle="Free books given to students, taken back, damaged or lost.">
        <template #actions><button v-if="can.manage" type="button" :class="primary" @click="openGive">+ Give books</button></template>

        <section :class="[panel, 'mb-3 grid grid-cols-2 gap-3 p-4 md:grid-cols-6']">
            <div class="col-span-2"><label :class="label" for="ds">Search student, ID, book, no</label><input id="ds" v-model="f.search" type="search" :class="input" /></div>
            <div><label :class="label" for="dst">Status</label><select id="dst" v-model="f.status" :class="select"><option value="">All</option><option v-for="(n, k) in statuses" :key="k" :value="k">{{ n }}</option></select></div>
            <div><label :class="label" for="dc">Class</label><select id="dc" v-model="f.class_id" :class="select"><option value="">All</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option></select></div>
            <div><label :class="label" for="dse">Session</label><select id="dse" v-model="f.session" :class="select"><option value="">All</option><option v-for="s in sessions" :key="s" :value="String(s)">{{ s }}</option></select></div>
            <div class="grid grid-cols-2 gap-2"><div><label :class="label" for="df">From</label><input id="df" v-model="f.from" type="date" :class="input" /></div><div><label :class="label" for="dt">To</label><input id="dt" v-model="f.to" type="date" :class="input" /></div></div>
        </section>

        <div :class="[panel, 'overflow-x-auto']">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800/50"><tr><th class="px-3 py-2">No</th><th class="px-3 py-2">Student</th><th class="px-3 py-2">Class</th><th class="px-3 py-2">Book</th><th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2">Given</th><th class="px-3 py-2">Status</th><th class="px-3 py-2"></th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <tr v-for="d in rows.data" :key="d.id" class="whitespace-nowrap">
                        <td class="px-3 py-2 font-mono text-xs">{{ d.no }}</td><td class="px-3 py-2"><p class="font-medium">{{ d.student }}</p><p class="text-xs text-slate-500">{{ d.sid }}</p></td><td class="px-3 py-2 text-xs">{{ d.class }}</td>
                        <td class="px-3 py-2">{{ d.book }}</td><td class="px-3 py-2 text-right tabular-nums">{{ d.qty }}</td><td class="px-3 py-2 text-slate-500">{{ d.given_on }}</td>
                        <td class="px-3 py-2"><span :class="['rounded-full px-2 py-0.5 text-xs font-semibold', STATUS_CLASS[d.status]]">{{ statuses[d.status] }}</span><span v-if="d.closed_on" class="ml-1 text-xs text-slate-500">{{ d.closed_on }}</span></td>
                        <td class="px-3 py-2 text-right"><template v-if="can.manage && d.status === 'issued'"><button type="button" :class="small" @click="openClose(d)">Return / damaged / lost</button> <button type="button" :class="[small, 'text-red-700']" @click="cancel(d)">Cancel</button></template></td>
                    </tr>
                </tbody>
            </table>
            <p v-if="!rows.data.length" class="px-4 py-10 text-center text-sm text-slate-500">No distribution matches.</p>
        </div>
        <Pager :page="rows" />

        <Modal v-if="giving" title="Give books to students" wide @close="giving = false">
            <form class="grid gap-3" @submit.prevent="saveGive">
                <div class="grid gap-3 sm:grid-cols-2">
                    <label><span :class="label">Class (and session) *</span><select v-model="give.class_id" :class="select" @change="loadStudents"><option value="">Choose…</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option></select></label>
                    <div><span :class="label">Book *</span><Picker v-model="book" :url="route('lib.search.books')" :params="{ scope: 'school' }" @update:model-value="loadStudents" /></div>
                    <label><span :class="label">Copies each</span><input v-model="give.qty" type="number" min="1" max="20" required :class="input" /></label>
                    <label><span :class="label">Date *</span><input v-model="give.given_on" type="date" :max="today" required :class="input" /></label>
                </div>
                <div v-if="students.length" class="rounded-md border border-slate-200 dark:border-slate-700">
                    <label class="flex items-center gap-2 border-b border-slate-200 px-3 py-2 text-sm font-medium dark:border-slate-700"><input type="checkbox" :checked="picked.size === free.length && free.length > 0" class="rounded border-slate-300" @change="toggleAll" /> All who do not have it yet ({{ picked.size }} chosen)</label>
                    <ul class="max-h-64 divide-y divide-slate-100 overflow-auto text-sm dark:divide-slate-800">
                        <li v-for="s in students" :key="s.id"><label :class="['flex items-center gap-2 px-3 py-1.5', s.held ? 'opacity-50' : '']"><input type="checkbox" :disabled="!!s.held" :checked="picked.has(s.id)" class="rounded border-slate-300" @change="flip(s.id)" /><span class="w-10 text-xs text-slate-500">{{ s.roll }}</span><span class="flex-1">{{ s.name }}</span><span class="text-xs text-slate-500">{{ s.held ? 'already has it' : s.sid }}</span></label></li>
                    </ul>
                </div>
                <p v-else-if="give.class_id && book" class="text-sm text-slate-500">No active student in this class.</p>
                <span v-if="give.errors.student_ids" class="text-xs text-red-600">{{ give.errors.student_ids }}</span>
                <div class="flex justify-end gap-2"><button type="button" :class="plain" @click="giving = false">Cancel</button><button type="submit" :class="primary" :disabled="give.processing || !picked.size">Give to {{ picked.size }} student(s)</button></div>
            </form>
        </Modal>

        <Modal v-if="closing" :title="closing.student + ' · ' + closing.book" @close="closing = null">
            <form class="grid gap-3" @submit.prevent="saveClose">
                <label><span :class="label">What happened *</span><select v-model="close.action" :class="select"><option value="returned">Book returned (back in stock)</option><option value="damaged">Damaged</option><option value="lost">Lost</option></select></label>
                <label><span :class="label">Date</span><input v-model="close.closed_on" type="date" :max="today" :class="input" /></label>
                <label><span :class="label">Note</span><input v-model="close.note" maxlength="200" :class="input" /></label>
                <div class="flex justify-end gap-2"><button type="button" :class="plain" @click="closing = null">Cancel</button><button type="submit" :class="primary" :disabled="close.processing">Save</button></div>
            </form>
        </Modal>
    </Frame>
</template>
