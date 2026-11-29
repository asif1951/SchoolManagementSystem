<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'

const props = defineProps({ heads: Array, accounts: Array, frequencies: Object })
const blank = () => ({ name_en: '', name_bn: '', account_id: '', frequency: 'monthly', refundable: false, is_active: true, sort_order: '' })
const form = useForm(blank())
const editing = ref(null)
const open = ref(false)
const add = () => { editing.value = null; Object.assign(form, blank()); form.clearErrors(); open.value = true }
const edit = (h) => { editing.value = h; Object.assign(form, Object.fromEntries(Object.keys(blank()).map((k) => [k, h[k] ?? '']))); form.clearErrors(); open.value = true; window.scrollTo({ top: 0, behavior: 'smooth' }) }
const save = () => {
    const done = { preserveScroll: true, preserveState: true, onSuccess: () => { open.value = false } }
    form.transform((d) => ({ ...d, sort_order: d.sort_order === '' ? null : d.sort_order }))
    editing.value ? form.put(route('fee.heads.update', editing.value.id), done) : form.post(route('fee.heads.store'), done)
}
const remove = (h) => { if (window.confirm(`Delete ${h.name_en}?`)) router.delete(route('fee.heads.destroy', h.id), { preserveScroll: true, preserveState: true }) }
</script>

<template>
    <Shell title="Fee Heads" subtitle="What the school charges for, and the ledger account each one goes to.">
        <template #actions><button type="button" class="btn btn-primary" @click="add">+ New fee head</button></template>
        <form v-if="open" class="mb-4 grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3 dark:bg-slate-900" @submit.prevent="save">
            <label><span class="field-label">Name (English) *</span><input v-model="form.name_en" class="field" maxlength="100" required></label>
            <label><span class="field-label">নাম (বাংলা)</span><input v-model="form.name_bn" class="field" maxlength="100" lang="bn"></label>
            <label><span class="field-label">Ledger account *</span><select v-model="form.account_id" class="field" :disabled="editing?.used" required><option value="">Choose</option><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.code }} {{ a.name_en }}{{ a.type === 'liability' ? ' (deposit)' : '' }}</option></select></label>
            <label><span class="field-label">Charged *</span><select v-model="form.frequency" class="field" :disabled="editing?.used"><option v-for="(l, k) in frequencies" :key="k" :value="k">{{ l }}</option></select></label>
            <label><span class="field-label">Order (also payment priority)</span><input v-model="form.sort_order" type="number" min="0" class="field" placeholder="Last"></label>
            <div class="flex items-end gap-4 pb-2 text-sm"><label class="flex items-center gap-2"><input v-model="form.refundable" type="checkbox"> Refundable</label><label class="flex items-center gap-2"><input v-model="form.is_active" type="checkbox"> Active</label></div>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-700 sm:col-span-2 lg:col-span-3">{{ e }}</p>
            <div class="flex gap-2 sm:col-span-2 lg:col-span-3"><button type="submit" class="btn btn-primary" :disabled="form.processing">Save</button><button type="button" class="btn" @click="open = false">Cancel</button></div>
        </form>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[720px]"><thead><tr><th>Order</th><th>Fee head</th><th>Charged</th><th>Ledger account</th><th>Refundable</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody><tr v-for="h in heads" :key="h.id" :class="!h.is_active && 'opacity-60'"><td>{{ h.sort_order }}</td><td><b>{{ h.name_en }}</b><span v-if="h.system_key" class="badge ml-2 bg-brand-100 text-brand-900" title="Used by admission collection">System</span><span class="block text-xs text-slate-500">{{ h.name_bn }}</span></td><td>{{ frequencies[h.frequency] }}</td><td>{{ h.account }}</td><td>{{ h.refundable ? 'Yes' : 'No' }}</td>
                    <td><span class="badge" :class="h.is_active ? 'bg-green-100 text-green-900' : 'bg-slate-200 text-slate-700'">{{ h.is_active ? 'Active' : 'Off' }}</span></td>
                    <td class="whitespace-nowrap"><button type="button" class="mr-3 font-medium text-brand-700 hover:underline" @click="edit(h)">Edit</button><button v-if="!h.used && !h.system_key" type="button" class="text-red-700 hover:underline" @click="remove(h)">Delete</button></td></tr></tbody></table>
        </div>
    </Shell>
</template>
