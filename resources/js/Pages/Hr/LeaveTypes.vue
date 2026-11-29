<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'

defineProps({ types: Array })
const blank = () => ({ name_en: '', name_bn: '', applies_to: 'both', days_per_year: '', gender: '', is_paid: true, needs_document: false, carry_forward: false, is_active: true, sort_order: '' })
const form = useForm(blank())
const editing = ref(null)
const open = ref(false)
const add = () => { editing.value = null; Object.assign(form, blank()); form.clearErrors(); open.value = true }
const edit = (t) => { editing.value = t.id; Object.assign(form, { ...blank(), ...t, name_bn: t.name_bn ?? '', gender: t.gender ?? '', days_per_year: t.days_per_year ?? '' }); form.clearErrors(); open.value = true; window.scrollTo({ top: 0, behavior: 'smooth' }) }
const save = () => {
    const done = { preserveScroll: true, preserveState: true, onSuccess: () => { open.value = false } }
    form.transform((d) => ({ ...d, days_per_year: d.days_per_year === '' ? null : d.days_per_year, gender: d.gender || null, sort_order: d.sort_order === '' ? null : d.sort_order }))
    editing.value ? form.put(route('hr.leave.types.update', editing.value), done) : form.post(route('hr.leave.types.store'), done)
}
const remove = (t) => { if (window.confirm(`Delete "${t.name_en}"?`)) router.delete(route('hr.leave.types.destroy', t.id), { preserveScroll: true }) }
const forWhom = { both: 'Teachers and staff', teacher: 'Teachers', staff: 'Staff' }
</script>

<template>
    <Shell title="Leave Types" subtitle="Kinds of leave and their rules. A change applies to this year's balances and later.">
        <template #actions><button type="button" class="btn btn-primary" @click="add">+ New leave type</button></template>
        <form v-if="open" class="mb-4 grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3 dark:bg-slate-900" @submit.prevent="save">
            <label><span class="field-label">Name (English) *</span><input v-model="form.name_en" class="field" maxlength="100" required></label>
            <label><span class="field-label">নাম (বাংলা)</span><input v-model="form.name_bn" class="field" maxlength="100" lang="bn"></label>
            <label><span class="field-label">Applicable to</span><select v-model="form.applies_to" class="field"><option v-for="(label, k) in forWhom" :key="k" :value="k">{{ label }}</option></select></label>
            <label><span class="field-label">Days per year (empty = no limit)</span><input v-model="form.days_per_year" type="number" min="0" max="730" step="0.5" class="field"></label>
            <label><span class="field-label">Gender restriction</span><select v-model="form.gender" class="field"><option value="">Everyone</option><option>Female</option><option>Male</option><option>Other</option></select></label>
            <label><span class="field-label">Order in lists</span><input v-model="form.sort_order" type="number" min="0" class="field" placeholder="Last"></label>
            <div class="flex flex-wrap gap-4 text-sm sm:col-span-2 lg:col-span-3">
                <label class="flex items-center gap-2"><input v-model="form.is_paid" type="checkbox"> Paid</label><label class="flex items-center gap-2"><input v-model="form.needs_document" type="checkbox"> Document required</label>
                <label class="flex items-center gap-2"><input v-model="form.carry_forward" type="checkbox"> Carry forward to next year</label><label class="flex items-center gap-2"><input v-model="form.is_active" type="checkbox"> Active</label>
            </div>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-700 sm:col-span-2 lg:col-span-3">{{ e }}</p>
            <div class="flex gap-2 sm:col-span-2 lg:col-span-3"><button type="submit" class="btn btn-primary" :disabled="form.processing">Save</button><button type="button" class="btn" @click="open = false">Cancel</button></div>
        </form>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[820px]"><thead><tr><th>Leave type</th><th>For</th><th>Gender</th><th class="text-right">Days / year</th><th>Paid</th><th>Document</th><th>Carry forward</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody><tr v-for="t in types" :key="t.id">
                    <td><b>{{ t.name_en }}</b><span class="block text-xs text-slate-500">{{ t.name_bn }}</span></td><td>{{ forWhom[t.applies_to] }}</td><td>{{ t.gender || 'Everyone' }}</td><td class="text-right">{{ t.days_per_year ?? 'No limit' }}</td>
                    <td>{{ t.is_paid ? 'Paid' : 'Unpaid' }}</td><td>{{ t.needs_document ? 'Required' : '—' }}</td><td>{{ t.carry_forward ? 'Yes' : 'No' }}</td>
                    <td><span class="badge" :class="t.is_active ? 'bg-green-100 text-green-900' : 'bg-slate-200 text-slate-700'">{{ t.is_active ? 'Active' : 'Off' }}</span></td>
                    <td class="whitespace-nowrap"><button type="button" class="mr-3 font-medium text-brand-700 hover:underline" @click="edit(t)">Edit</button><button type="button" class="text-red-700 hover:underline" @click="remove(t)">Delete</button></td>
                </tr></tbody></table>
        </div>
    </Shell>
</template>
