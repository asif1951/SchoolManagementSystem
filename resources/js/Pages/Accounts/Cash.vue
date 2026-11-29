<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'

const props = defineProps({ rows: Array, year: String, free: Array, types: Object, wallets: Array, can: Object })
const blank = () => ({ type: 'bank', name: '', account_id: '', bank_name: '', branch: '', account_name: '', account_number: '', routing_number: '', wallet_provider: 'bKash', is_active: true })
const form = useForm(blank())
const editing = ref(null)
const open = ref(false)
const add = () => { editing.value = null; Object.assign(form, blank()); form.clearErrors(); open.value = true }
const edit = (r) => { editing.value = r; Object.assign(form, { ...blank(), ...Object.fromEntries(Object.entries(r).filter(([k, v]) => k in blank() && v !== null)) }); form.clearErrors(); open.value = true; window.scrollTo({ top: 0, behavior: 'smooth' }) }
const save = () => {
    const done = { preserveScroll: true, preserveState: true, onSuccess: () => { open.value = false } }
    form.transform((d) => ({ ...d, account_id: d.account_id || null }))
    editing.value ? form.put(route('acc.cash.update', editing.value.id), done) : form.post(route('acc.cash.store'), done)
}
const remove = (r) => { if (window.confirm(`Remove ${r.name}?`)) router.delete(route('acc.cash.destroy', r.id), { preserveScroll: true, preserveState: true }) }
</script>

<template>
    <Shell title="Cash & Bank Accounts" subtitle="Where the money is kept. Each one is linked to its own ledger account.">
        <template #actions><button v-if="can.setup" type="button" class="btn btn-primary" @click="add">+ New account</button></template>
        <form v-if="open" class="mb-4 grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3 dark:bg-slate-900" @submit.prevent="save">
            <label><span class="field-label">Type *</span><select v-model="form.type" class="field" :disabled="!!editing"><option v-for="(label, k) in types" :key="k" :value="k">{{ label }}</option></select></label>
            <label><span class="field-label">Short name *</span><input v-model="form.name" class="field" maxlength="100" required placeholder="Sonali Bank current account"></label>
            <label><span class="field-label">Ledger account</span><select v-model="form.account_id" class="field" :disabled="editing?.used"><option value="">{{ editing ? 'Keep the present one' : 'Create one automatically' }}</option><option v-if="editing" :value="editing.account_id">{{ editing.ledger }}</option><option v-for="a in free" :key="a.id" :value="a.id">{{ a.code }} {{ a.name_en }}</option></select></label>
            <template v-if="form.type === 'bank'">
                <label><span class="field-label">Bank name *</span><input v-model="form.bank_name" class="field" maxlength="100" required></label>
                <label><span class="field-label">Branch *</span><input v-model="form.branch" class="field" maxlength="100" required></label>
                <label><span class="field-label">Account name *</span><input v-model="form.account_name" class="field" maxlength="150" required></label>
                <label><span class="field-label">Account number *</span><input v-model="form.account_number" class="field" maxlength="40" required></label>
                <label><span class="field-label">Routing number (9 digits)</span><input v-model="form.routing_number" class="field" maxlength="9" inputmode="numeric"></label>
            </template>
            <template v-else-if="form.type === 'wallet'">
                <label><span class="field-label">Wallet *</span><select v-model="form.wallet_provider" class="field"><option v-for="w in wallets" :key="w">{{ w }}</option></select></label>
                <label><span class="field-label">Wallet number *</span><input v-model="form.account_number" class="field" maxlength="40" inputmode="tel" required></label>
            </template>
            <label class="flex items-end gap-2 pb-2 text-sm"><input v-model="form.is_active" type="checkbox"> Active</label>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-700 sm:col-span-2 lg:col-span-3">{{ e }}</p>
            <div class="flex gap-2 sm:col-span-2 lg:col-span-3"><button type="submit" class="btn btn-primary" :disabled="form.processing">Save</button><button type="button" class="btn" @click="open = false">Cancel</button></div>
        </form>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[820px]"><thead><tr><th>Name</th><th>Type</th><th>Details</th><th>Ledger account</th><th class="text-right">Balance{{ year ? ` (${year})` : '' }}</th><th>Status</th><th v-if="can.setup">Actions</th></tr></thead>
                <tbody><tr v-for="r in rows" :key="r.id">
                    <td class="font-semibold">{{ r.name }}</td><td>{{ r.type === 'wallet' ? r.wallet_provider : types[r.type] }}</td>
                    <td><template v-if="r.type === 'bank'">{{ r.bank_name }}, {{ r.branch }}<span class="block text-xs text-slate-500">{{ r.account_name }} · {{ r.account_number }}<template v-if="r.routing_number"> · routing {{ r.routing_number }}</template></span></template><template v-else>{{ r.account_number }}</template></td>
                    <td>{{ r.ledger }}</td><td class="text-right tabular-nums">{{ r.balance ?? '—' }}</td><td><span class="badge" :class="r.is_active ? 'bg-green-100 text-green-900' : 'bg-slate-200 text-slate-700'">{{ r.is_active ? 'Active' : 'Off' }}</span></td>
                    <td v-if="can.setup" class="whitespace-nowrap"><button type="button" class="mr-3 font-medium text-brand-700 hover:underline" @click="edit(r)">Edit</button><button v-if="!r.used" type="button" class="text-red-700 hover:underline" @click="remove(r)">Remove</button></td>
                </tr></tbody></table>
        </div>
    </Shell>
</template>
