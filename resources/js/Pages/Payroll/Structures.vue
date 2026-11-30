<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({ people: Array, heads: Array, can: Object })
const search = ref('')
const only = ref('')
const rows = computed(() => {
    const q = search.value.trim().toLowerCase()
    return props.people.filter((p) => (!q || `${p.name} ${p.uid} ${p.designation ?? ''}`.toLowerCase().includes(q)) && (!only.value || (only.value === 'none' ? !p.structure_id : p.kind === only.value)))
})
const editing = ref(null)
const form = useForm({ basic: '', mpo_amount: '', is_active: true, lines: {} })
const edit = (p) => {
    editing.value = p
    // a first structure starts from what HR holds
    Object.assign(form, { basic: p.basic ?? p.basic_salary ?? '', mpo_amount: p.structure_id ? p.mpo_amount : p.hr_mpo ?? '', is_active: p.structure_id ? !!p.is_active : true,
        lines: Object.fromEntries(props.heads.map((h) => [h.id, p.lines[h.id] ?? ''])) })
    form.clearErrors()
    window.scrollTo({ top: 0, behavior: 'smooth' })
}
const paisa = (v) => Math.round((Number(v) || 0) * 100)
const sum = (type) => props.heads.filter((h) => h.type === type).reduce((s, h) => s + paisa(form.lines[h.id]), 0)
const net = computed(() => ((paisa(form.basic) + sum('allowance') - sum('deduction')) / 100).toFixed(2))
const save = () => form.put(route('pay.structures.save', editing.value.id), { preserveScroll: true, preserveState: true, onSuccess: () => { editing.value = null } })
const missing = computed(() => props.people.filter((p) => !p.structure_id && p.status === 'active').length)
</script>

<template>
    <Shell title="Salary Structure" :subtitle="missing ? `${missing} current teacher(s) and staff have no salary set` : 'Every current teacher and staff member has a salary set'">
        <form v-if="editing" class="mb-4 rounded-lg border-2 border-brand-600 bg-white p-4 text-sm dark:bg-slate-900" @submit.prevent="save">
            <h2 class="mb-1 text-base font-semibold">{{ editing.name }} <span class="font-normal text-slate-500">{{ editing.designation }}<template v-if="editing.mpo_index"> · MPO {{ editing.mpo_index }}</template></span></h2>
            <p v-if="editing.basic_salary || editing.hr_mpo || editing.school_allowance" class="mb-3 text-xs text-slate-500">HR record: basic {{ editing.basic_salary ?? '—' }}, MPO {{ editing.hr_mpo ?? '—' }}, school allowance {{ editing.school_allowance ?? '—' }}</p>
            <div class="grid gap-3 sm:grid-cols-3">
                <label><span class="field-label">Basic paid by the school *</span><input v-model="form.basic" class="field text-right" inputmode="decimal" required></label>
                <label><span class="field-label">Government (MPO) portion, for information</span><input v-model="form.mpo_amount" class="field text-right" inputmode="decimal"></label>
                <label class="flex items-end gap-2 pb-2"><input v-model="form.is_active" type="checkbox"> Include in salary sheets</label>
            </div>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <fieldset v-for="[type, title] in [['allowance', 'Allowances'], ['deduction', 'Deductions']]" :key="type"><legend class="field-label">{{ title }}</legend>
                    <label v-for="h in heads.filter((x) => x.type === type)" :key="h.id" class="mb-2 flex items-center justify-between gap-3"><span>{{ h.name_en }}</span><input v-model="form.lines[h.id]" class="field !h-9 !w-36 text-right" inputmode="decimal"></label></fieldset>
            </div>
            <p class="mt-2 border-t border-slate-200 pt-2 dark:border-slate-700">Monthly, paid by the school: <b class="tabular-nums">৳ {{ net }}</b></p>
            <p v-for="(e, k) in form.errors" :key="k" class="text-red-700">{{ e }}</p>
            <div class="mt-3 flex gap-2"><button type="submit" class="btn btn-primary" :disabled="form.processing">Save</button><button type="button" class="btn" @click="editing = null">Cancel</button></div>
        </form>
        <div class="mb-3 flex flex-wrap gap-2">
            <input v-model="search" type="search" class="field !w-64" placeholder="Name, ID or designation" aria-label="Search">
            <select v-model="only" class="field !w-48" aria-label="Show"><option value="">Everyone</option><option value="teacher">Teachers</option><option value="staff">Staff</option><option value="none">No salary set</option></select>
        </div>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[820px]"><thead><tr><th>Name</th><th>Designation</th><th class="text-right">Basic</th><th class="text-right">Allowances</th><th class="text-right">Deductions</th><th class="text-right">Net</th><th class="text-right">MPO (info)</th><th v-if="can.manage" /></tr></thead>
                <tbody><tr v-for="p in rows" :key="p.id" :class="(p.structure_id && !p.is_active) && 'opacity-60'"><td><b>{{ p.name }}</b><span class="block text-xs text-slate-500">{{ p.uid }} · {{ p.kind }}<template v-if="p.status !== 'active'"> · {{ p.status }}</template></span></td><td>{{ p.designation }}</td>
                    <template v-if="p.structure_id"><td class="text-right tabular-nums">{{ p.basic }}</td><td class="text-right tabular-nums">{{ p.allowances }}</td><td class="text-right tabular-nums">{{ p.deductions }}</td><td class="text-right font-semibold tabular-nums">{{ p.net }}</td><td class="text-right tabular-nums text-slate-500">{{ Number(p.mpo_amount) ? p.mpo_amount : '' }}</td></template>
                    <td v-else colspan="5" class="text-center text-orange-700">No salary set</td>
                    <td v-if="can.manage"><button type="button" class="font-medium text-brand-700 hover:underline" @click="edit(p)">{{ p.structure_id ? 'Edit' : 'Set salary' }}</button></td></tr>
                    <tr v-if="!rows.length"><td colspan="8" class="py-6 text-center text-slate-500">Nobody here.</td></tr></tbody></table>
        </div>
    </Shell>
</template>
