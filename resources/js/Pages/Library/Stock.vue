<script setup>
import Frame from '@/Components/Library/Frame.vue'
import Modal from '@/Components/Library/Modal.vue'
import Picker from '@/Components/Library/Picker.vue'
import Pager from '@/Components/Pager.vue'
import { useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useLibFilters } from '@/library/filters'
import { KIND, input, label, money, panel, plain, primary, select, small } from '@/library/ui'

const props = defineProps({ scope: String, tab: String, rows: Object, filters: Object, kinds: Object, sources: Object, can: Object })
const school = computed(() => props.scope === 'school')
const f = useLibFilters('lib.stock', { scope: props.scope }, props.filters)
const tabs = computed(() => [['stock', 'Stock'], ['ledger', 'Stock history'], ...(school.value ? [['receives', 'Books received']] : [])].map(([k, n]) => ({ label: n, href: route('lib.stock', { scope: props.scope, tab: k }), active: k === props.tab })))

const modal = ref(null)   // 'adjust' | 'receive'
const book = ref(null)
const adjust = useForm({ book_id: '', mode: 'damaged', qty: 1, note: '' })
const receive = useForm({ book_id: '', qty: 1, source: 'government', from_name: '', received_on: new Date().toISOString().slice(0, 10), note: '' })

const openAdjust = (b = null) => { adjust.clearErrors(); adjust.reset(); book.value = b ? { id: b.id, label: b.title } : null; modal.value = 'adjust' }
const openReceive = () => { receive.clearErrors(); book.value = null; modal.value = 'receive' }
const done = { preserveScroll: true, onSuccess: () => { modal.value = null; book.value = null } }
const saveAdjust = () => { adjust.book_id = book.value?.id ?? ''; adjust.post(route('lib.stock.adjust', props.scope), done) }
const saveReceive = () => { receive.book_id = book.value?.id ?? ''; receive.post(route('lib.stock.receive', props.scope), done) }
</script>

<template>
    <Frame :scope="scope" title="Stock Management" :subtitle="school ? 'Copies on the shelf, books received and every change.' : 'Copies in the shop. Purchases and sales change it by themselves.'" :tabs="tabs">
        <template #actions>
            <button v-if="can.manage && school" type="button" :class="primary" @click="openReceive()">+ Receive books</button>
            <button v-if="can.manage" type="button" :class="plain" @click="openAdjust()">Damaged / lost / correction</button>
        </template>

        <section :class="[panel, 'mb-3 grid grid-cols-2 gap-3 p-4 md:grid-cols-4']">
            <div class="col-span-2"><label :class="label" for="ss">Search</label><input id="ss" v-model="f.search" type="search" :class="input" /></div>
            <div v-if="tab === 'stock'"><label :class="label" for="sl">Level</label><select id="sl" v-model="f.level" :class="select"><option value="">All</option><option value="in">In stock</option><option value="low">Low</option><option value="out">Out</option></select></div>
            <div v-if="tab === 'ledger'"><label :class="label" for="sk">What</label><select id="sk" v-model="f.kind" :class="select"><option value="">All</option><option v-for="(n, k) in kinds" :key="k" :value="k">{{ n }}</option></select></div>
            <div v-if="tab === 'receives'"><label :class="label" for="so">Source</label><select id="so" v-model="f.source" :class="select"><option value="">All</option><option v-for="(n, k) in sources" :key="k" :value="k">{{ n }}</option></select></div>
            <template v-if="tab !== 'stock'"><div><label :class="label" for="sf">From</label><input id="sf" v-model="f.from" type="date" :class="input" /></div><div><label :class="label" for="st">To</label><input id="st" v-model="f.to" type="date" :class="input" /></div></template>
        </section>

        <div :class="[panel, 'overflow-x-auto']">
            <table v-if="tab === 'stock'" class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800/50"><tr><th class="px-3 py-2">Code</th><th class="px-3 py-2">Book</th><th class="px-3 py-2">Class</th><th v-if="!school" class="px-3 py-2 text-right">Value</th><th class="px-3 py-2 text-right">In stock</th><th class="px-3 py-2"></th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800"><tr v-for="b in rows.data" :key="b.id">
                    <td class="px-3 py-2 font-mono text-xs">{{ b.code }}</td><td class="px-3 py-2 font-medium">{{ b.title }}</td><td class="px-3 py-2 text-xs">{{ b.class_name || '—' }}</td><td v-if="!school" class="px-3 py-2 text-right tabular-nums">{{ money(b.stock * b.price) }}</td>
                    <td class="px-3 py-2 text-right"><span :class="['rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums', b.stock === 0 ? 'bg-red-100 text-red-700' : b.stock <= b.low_stock ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700']">{{ b.stock }}</span></td>
                    <td class="px-3 py-2 text-right"><button v-if="can.manage" type="button" :class="small" @click="openAdjust(b)">Adjust</button></td></tr></tbody>
            </table>
            <table v-else-if="tab === 'ledger'" class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800/50"><tr><th class="px-3 py-2">When</th><th class="px-3 py-2">Book</th><th class="px-3 py-2">What</th><th class="px-3 py-2 text-right">Change</th><th class="px-3 py-2 text-right">Balance</th><th class="px-3 py-2">Ref / note</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800"><tr v-for="m in rows.data" :key="m.id" class="whitespace-nowrap"><td class="px-3 py-2 text-slate-500">{{ m.at }}</td><td class="px-3 py-2">{{ m.book }}</td><td class="px-3 py-2">{{ KIND[m.kind] || m.kind }}</td>
                    <td :class="['px-3 py-2 text-right font-semibold tabular-nums', m.change > 0 ? 'text-emerald-600' : m.change < 0 ? 'text-red-600' : 'text-slate-400']">{{ m.change > 0 ? '+' : '' }}{{ m.change }}</td><td class="px-3 py-2 text-right tabular-nums">{{ m.balance }}</td><td class="px-3 py-2 text-xs text-slate-500">{{ [m.ref, m.note].filter(Boolean).join(' · ') }}</td></tr></tbody>
            </table>
            <table v-else class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800/50"><tr><th class="px-3 py-2">No</th><th class="px-3 py-2">Date</th><th class="px-3 py-2">Book</th><th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2">Source</th><th class="px-3 py-2">From</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800"><tr v-for="r in rows.data" :key="r.id" class="whitespace-nowrap"><td class="px-3 py-2 font-mono text-xs">{{ r.no }}</td><td class="px-3 py-2 text-slate-500">{{ r.date }}</td><td class="px-3 py-2">{{ r.book }}</td><td class="px-3 py-2 text-right tabular-nums">{{ r.qty }}</td><td class="px-3 py-2">{{ sources[r.source] }}</td><td class="px-3 py-2">{{ r.from_name }}</td></tr></tbody>
            </table>
            <p v-if="!rows.data.length" class="px-4 py-10 text-center text-sm text-slate-500">Nothing matches.</p>
        </div>
        <Pager :page="rows" />

        <Modal v-if="modal === 'adjust'" title="Damaged, lost or a wrong count" @close="modal = null">
            <form class="grid gap-3" @submit.prevent="saveAdjust">
                <div><span :class="label">Book *</span><Picker v-model="book" :url="route('lib.search.books')" :params="{ scope }" /><span v-if="adjust.errors.book_id" class="text-xs text-red-600">{{ adjust.errors.book_id }}</span></div>
                <div class="grid grid-cols-2 gap-3">
                    <label><span :class="label">What happened *</span><select v-model="adjust.mode" :class="select"><option value="damaged">Damaged (take out)</option><option value="lost">Lost (take out)</option><option value="remove">Count correction: less</option><option value="add">Count correction: more</option></select></label>
                    <label><span :class="label">Copies *</span><input v-model="adjust.qty" type="number" min="1" required :class="input" /></label>
                </div>
                <label><span :class="label">Note</span><input v-model="adjust.note" maxlength="200" :class="input" /></label>
                <div class="mt-2 flex justify-end gap-2"><button type="button" :class="plain" @click="modal = null">Cancel</button><button type="submit" :class="primary" :disabled="adjust.processing || !book">Save</button></div>
            </form>
        </Modal>
        <Modal v-if="modal === 'receive'" title="Receive books" @close="modal = null">
            <form class="grid gap-3" @submit.prevent="saveReceive">
                <div><span :class="label">Book *</span><Picker v-model="book" :url="route('lib.search.books')" :params="{ scope }" /></div>
                <div class="grid grid-cols-2 gap-3">
                    <label><span :class="label">Copies *</span><input v-model="receive.qty" type="number" min="1" required :class="input" /></label>
                    <label><span :class="label">Date *</span><input v-model="receive.received_on" type="date" required :class="input" /></label>
                    <label><span :class="label">Source *</span><select v-model="receive.source" :class="select"><option v-for="(n, k) in sources" :key="k" :value="k">{{ n }}</option></select></label>
                    <label><span :class="label">From (donor, board…)</span><input v-model="receive.from_name" maxlength="150" :class="input" /></label>
                </div>
                <label><span :class="label">Note</span><input v-model="receive.note" maxlength="200" :class="input" /></label>
                <div class="mt-2 flex justify-end gap-2"><button type="button" :class="plain" @click="modal = null">Cancel</button><button type="submit" :class="primary" :disabled="receive.processing || !book">Save</button></div>
            </form>
        </Modal>
    </Frame>
</template>
