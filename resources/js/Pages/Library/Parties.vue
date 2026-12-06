<script setup>
import Frame from '@/Components/Library/Frame.vue'
import Modal from '@/Components/Library/Modal.vue'
import Pager from '@/Components/Pager.vue'
import { useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { act, useLibFilters } from '@/library/filters'
import { input, label, money, panel, plain, primary, select, small } from '@/library/ui'

const props = defineProps({ kind: String, types: Object, parties: Object, filters: Object, can: Object })
const supplier = computed(() => props.kind === 'supplier')
const f = useLibFilters('lib.parties', { kind: props.kind }, props.filters)
const editing = ref(null)
const form = useForm({ kind: props.kind, name: '', party_type: '', phone: '', email: '', address: '', is_active: true })
const tabs = computed(() => [{ label: 'Customers', href: route('lib.parties', 'customer'), active: !supplier.value }, { label: 'Suppliers', href: route('lib.parties', 'supplier'), active: supplier.value }])

const open = (p = null) => {
    form.clearErrors()
    Object.assign(form, { kind: props.kind, name: p?.name ?? '', party_type: p?.party_type ?? '', phone: p?.phone ?? '', email: p?.email ?? '', address: p?.address ?? '', is_active: p?.is_active ?? true })
    editing.value = p || {}
}
const save = () => {
    const done = { preserveScroll: true, onSuccess: () => { editing.value = null } }
    editing.value.id ? form.put(route('lib.parties.update', editing.value.id), done) : form.post(route('lib.parties.store'), done)
}
const remove = (p) => { if (confirm(`Delete "${p.name}"?`)) act('delete', route('lib.parties.destroy', p.id)) }
</script>

<template>
    <Frame scope="business" :title="supplier ? 'Suppliers' : 'Customers'" :subtitle="supplier ? 'Who the shop buys books from.' : 'Students, teachers, guardians and others who buy books.'" :tabs="tabs">
        <template #actions><button v-if="can.manage" type="button" :class="primary" @click="open()">+ New {{ supplier ? 'supplier' : 'customer' }}</button></template>
        <section :class="[panel, 'mb-3 grid grid-cols-2 gap-3 p-4 md:grid-cols-4']">
            <div class="col-span-2"><label :class="label" for="ps">Search name or phone</label><input id="ps" v-model="f.search" type="search" :class="input" /></div>
            <div v-if="!supplier"><label :class="label" for="pt">Type</label><select id="pt" v-model="f.party_type" :class="select"><option value="">All</option><option v-for="(n, k) in types" :key="k" :value="k">{{ n }}</option></select></div>
            <div><label :class="label" for="pst">Status</label><select id="pst" v-model="f.status" :class="select"><option value="">All</option><option value="active">Active</option><option value="inactive">Switched off</option></select></div>
        </section>
        <div :class="[panel, 'overflow-x-auto']">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800/50"><tr><th class="px-3 py-2">Name</th><th class="px-3 py-2">Phone</th><th v-if="!supplier" class="px-3 py-2">Type</th><th class="px-3 py-2 text-right">Business</th><th class="px-3 py-2 text-right">{{ supplier ? 'We owe' : 'Owes us' }}</th><th class="px-3 py-2"></th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800"><tr v-for="p in parties.data" :key="p.id" :class="p.is_active ? '' : 'opacity-50'">
                    <td class="px-3 py-2"><p class="font-medium">{{ p.name }}</p><p class="text-xs text-slate-500">{{ p.address }}</p></td><td class="px-3 py-2">{{ p.phone }}</td><td v-if="!supplier" class="px-3 py-2">{{ types[p.party_type] || '—' }}</td>
                    <td class="px-3 py-2 text-right tabular-nums">{{ money(p.business) }}</td><td :class="['px-3 py-2 text-right font-semibold tabular-nums', p.due > 0 ? 'text-amber-600' : '']">{{ money(p.due) }}</td>
                    <td class="whitespace-nowrap px-3 py-2 text-right"><template v-if="can.manage"><button type="button" :class="small" @click="open(p)">Edit</button> <button type="button" :class="[small, 'text-red-700']" @click="remove(p)">Delete</button></template></td></tr></tbody>
            </table>
            <p v-if="!parties.data.length" class="px-4 py-10 text-center text-sm text-slate-500">Nobody matches.</p>
        </div>
        <Pager :page="parties" />
        <Modal v-if="editing" :title="editing.id ? 'Edit' : 'New ' + (supplier ? 'supplier' : 'customer')" @close="editing = null">
            <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="save">
                <label class="sm:col-span-2"><span :class="label">Name *</span><input v-model="form.name" required maxlength="150" :class="input" /><span v-if="form.errors.name" class="text-xs text-red-600">{{ form.errors.name }}</span></label>
                <label v-if="!supplier"><span :class="label">Type</span><select v-model="form.party_type" :class="select"><option value="">—</option><option v-for="(n, k) in types" :key="k" :value="k">{{ n }}</option></select></label>
                <label><span :class="label">Phone</span><input v-model="form.phone" maxlength="30" :class="input" /></label>
                <label><span :class="label">Email</span><input v-model="form.email" type="email" maxlength="120" :class="input" /><span v-if="form.errors.email" class="text-xs text-red-600">{{ form.errors.email }}</span></label>
                <label class="sm:col-span-2"><span :class="label">Address</span><input v-model="form.address" maxlength="250" :class="input" /></label>
                <label class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" /> Active</label>
                <div class="flex justify-end gap-2 sm:col-span-2"><button type="button" :class="plain" @click="editing = null">Cancel</button><button type="submit" :class="primary" :disabled="form.processing">Save</button></div>
            </form>
        </Modal>
    </Frame>
</template>
