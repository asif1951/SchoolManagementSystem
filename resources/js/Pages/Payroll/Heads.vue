<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({ heads: Array, accounts: Array, settings: Object, can: Object })
const blank = () => ({ name_en: '', name_bn: '', type: 'allowance', account_id: '', is_active: true, sort_order: '' })
const form = useForm(blank())
const editing = ref(null)
const open = ref(false)
const choices = computed(() => props.accounts.filter((a) => (form.type === 'allowance' ? a.type === 'expense' : a.type !== 'expense')))
const add = () => { editing.value = null; Object.assign(form, blank()); form.clearErrors(); open.value = true }
const edit = (h) => { editing.value = h; Object.assign(form, Object.fromEntries(Object.keys(blank()).map((k) => [k, h[k] ?? '']))); form.clearErrors(); open.value = true }
const save = () => {
    const done = { preserveScroll: true, preserveState: true, onSuccess: () => { open.value = false } }
    form.transform((d) => ({ ...d, sort_order: d.sort_order === '' ? null : d.sort_order }))
    editing.value ? form.put(route('pay.heads.update', editing.value.id), done) : form.post(route('pay.heads.store'), done)
}
const remove = (h) => { if (window.confirm(`Delete ${h.name_en}?`)) router.delete(route('pay.heads.destroy', h.id), { preserveScroll: true, preserveState: true }) }
const rule = useForm({ ...props.settings })
</script>

<template>
    <Shell title="Salary Heads" subtitle="The allowances and deductions a salary can have. Basic salary is always there.">
        <template #actions><button v-if="can.manage" type="button" class="btn btn-primary" @click="add">+ New head</button></template>
        <form v-if="open" class="mb-4 grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3 dark:bg-slate-900" @submit.prevent="save">
            <label><span class="field-label">Name (English) *</span><input v-model="form.name_en" class="field" maxlength="100" required></label>
            <label><span class="field-label">নাম (বাংলা)</span><input v-model="form.name_bn" class="field" maxlength="100" lang="bn"></label>
            <label><span class="field-label">Kind *</span><select v-model="form.type" class="field" :disabled="editing?.used" @change="form.account_id = ''"><option value="allowance">Allowance (added)</option><option value="deduction">Deduction (held back)</option></select></label>
            <label><span class="field-label">Ledger account *</span><select v-model="form.account_id" class="field" required><option value="">Choose</option><option v-for="a in choices" :key="a.id" :value="a.id">{{ a.code }} {{ a.name_en }}</option></select></label>
            <label><span class="field-label">Order in lists</span><input v-model="form.sort_order" type="number" min="0" class="field" placeholder="Last"></label>
            <label class="flex items-end gap-2 pb-2 text-sm"><input v-model="form.is_active" type="checkbox"> Active</label>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-700 sm:col-span-2 lg:col-span-3">{{ e }}</p>
            <div class="flex gap-2 sm:col-span-2 lg:col-span-3"><button type="submit" class="btn btn-primary" :disabled="form.processing">Save</button><button type="button" class="btn" @click="open = false">Cancel</button></div>
        </form>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[640px]"><thead><tr><th>Head</th><th>Kind</th><th>Ledger account</th><th>Status</th><th v-if="can.manage">Actions</th></tr></thead>
                <tbody><tr v-for="h in heads" :key="h.id" :class="!h.is_active && 'opacity-60'"><td><b>{{ h.name_en }}</b><span class="block text-xs text-slate-500">{{ h.name_bn }}</span></td><td>{{ h.type === 'allowance' ? 'Allowance' : 'Deduction' }}</td><td>{{ h.account }}</td>
                    <td><span class="badge" :class="h.is_active ? 'bg-green-100 text-green-900' : 'bg-slate-200 text-slate-700'">{{ h.is_active ? 'Active' : 'Off' }}</span></td>
                    <td v-if="can.manage" class="whitespace-nowrap"><button type="button" class="mr-3 font-medium text-brand-700 hover:underline" @click="edit(h)">Edit</button><button v-if="!h.used" type="button" class="text-red-700 hover:underline" @click="remove(h)">Delete</button></td></tr></tbody></table>
        </div>
        <form class="mt-6 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900" @submit.prevent="rule.put(route('pay.settings'), { preserveScroll: true })">
            <h2 class="mb-1 font-semibold">Unpaid leave deduction</h2>
            <p class="mb-3 text-slate-500">Approved leave of an unpaid type is taken off the salary of its month: one day's pay for each day.</p>
            <div class="flex flex-wrap items-end gap-3">
                <label><span class="field-label">A day's pay is worked from</span><select v-model="rule.leave_base" class="field !w-56" :disabled="!can.manage"><option value="basic">Basic salary</option><option value="gross">Basic and allowances</option></select></label>
                <label><span class="field-label">divided by</span><select v-model="rule.leave_divisor" class="field !w-56" :disabled="!can.manage"><option value="30">30 days</option><option value="month">The days of that month</option></select></label>
                <button v-if="can.manage" type="submit" class="btn btn-primary" :disabled="rule.processing">Save</button>
            </div>
        </form>
    </Shell>
</template>
