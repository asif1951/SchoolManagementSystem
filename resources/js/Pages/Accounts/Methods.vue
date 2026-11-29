<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({ methods: Array, accounts: Array, kinds: Object, references: Object, can: Object })
const blank = () => ({ name: '', name_bn: '', kind: 'cash', cash_account_id: '', reference: 'none', is_active: true, sort_order: '' })
const form = useForm(blank())
const editing = ref(null)
const open = ref(false)
const choices = computed(() => props.accounts.filter((a) => a.type === props.kinds[form.kind].type))
const nameOf = (id) => props.accounts.find((a) => a.id === id)?.name
const add = () => { editing.value = null; Object.assign(form, blank()); form.clearErrors(); open.value = true }
const edit = (m) => { editing.value = m.id; Object.assign(form, { ...blank(), ...m, name_bn: m.name_bn ?? '', cash_account_id: m.cash_account_id ?? '' }); form.clearErrors(); open.value = true; window.scrollTo({ top: 0, behavior: 'smooth' }) }
const save = () => {
    const done = { preserveScroll: true, preserveState: true, onSuccess: () => { open.value = false } }
    form.transform((d) => ({ ...d, cash_account_id: d.cash_account_id || null, sort_order: d.sort_order === '' ? null : d.sort_order }))
    editing.value ? form.put(route('acc.methods.update', editing.value), done) : form.post(route('acc.methods.store'), done)
}
const remove = (m) => { if (window.confirm(`Delete ${m.name}?`)) router.delete(route('acc.methods.destroy', m.id), { preserveScroll: true, preserveState: true }) }
</script>

<template>
    <Shell title="Payment Methods" subtitle="How money is received and paid, and which account it goes to.">
        <template #actions><button v-if="can.setup" type="button" class="btn btn-primary" @click="add">+ New method</button></template>
        <form v-if="open" class="mb-4 grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3 dark:bg-slate-900" @submit.prevent="save">
            <label><span class="field-label">Name *</span><input v-model="form.name" class="field" maxlength="60" required></label>
            <label><span class="field-label">নাম (বাংলা)</span><input v-model="form.name_bn" class="field" maxlength="60" lang="bn"></label>
            <label><span class="field-label">Kind *</span><select v-model="form.kind" class="field" @change="form.cash_account_id = ''; form.reference = form.kind === 'cash' ? 'none' : form.kind === 'cheque' ? 'cheque_number' : 'transaction_id'"><option v-for="(k, key) in kinds" :key="key" :value="key">{{ k.label }}</option></select></label>
            <label><span class="field-label">Goes to account{{ form.is_active ? ' *' : '' }}</span><select v-model="form.cash_account_id" class="field"><option value="">Not linked</option><option v-for="a in choices" :key="a.id" :value="a.id">{{ a.name }}{{ a.is_active ? '' : ' (off)' }}</option></select>
                <span v-if="!choices.length" class="mt-1 block text-xs text-orange-700">No suitable account yet. <Link :href="route('acc.cash')" class="underline">Add one</Link>.</span></label>
            <label><span class="field-label">Must be given</span><select v-model="form.reference" class="field"><option v-for="(label, k) in references" :key="k" :value="k">{{ label }}</option></select></label>
            <label><span class="field-label">Order in lists</span><input v-model="form.sort_order" type="number" min="0" class="field" placeholder="Last"></label>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox"> Active</label>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-700 sm:col-span-2 lg:col-span-3">{{ e }}</p>
            <div class="flex gap-2 sm:col-span-2 lg:col-span-3"><button type="submit" class="btn btn-primary" :disabled="form.processing">Save</button><button type="button" class="btn" @click="open = false">Cancel</button></div>
        </form>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[720px]"><thead><tr><th>Method</th><th>Kind</th><th>Goes to</th><th>Must be given</th><th>Status</th><th v-if="can.setup">Actions</th></tr></thead>
                <tbody><tr v-for="m in methods" :key="m.id">
                    <td><b>{{ m.name }}</b><span class="block text-xs text-slate-500">{{ m.name_bn }}</span></td><td>{{ kinds[m.kind].label }}</td><td>{{ nameOf(m.cash_account_id) || '—' }}</td><td>{{ references[m.reference] }}</td>
                    <td><span class="badge" :class="m.is_active ? 'bg-green-100 text-green-900' : 'bg-slate-200 text-slate-700'">{{ m.is_active ? 'Active' : 'Off' }}</span></td>
                    <td v-if="can.setup" class="whitespace-nowrap"><button type="button" class="mr-3 font-medium text-brand-700 hover:underline" @click="edit(m)">Edit</button><button type="button" class="text-red-700 hover:underline" @click="remove(m)">Delete</button></td>
                </tr></tbody></table>
        </div>
    </Shell>
</template>
