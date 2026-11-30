<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, useForm } from '@inertiajs/vue3'

defineProps({ sheets: Object, month: String, structures: Number, can: Object })
const form = useForm({ month: new Date().toISOString().slice(0, 7) })
const colours = { draft: 'bg-slate-200 text-slate-700', pending: 'bg-yellow-100 text-yellow-900', approved: 'bg-green-100 text-green-900', rejected: 'bg-red-100 text-red-800', cancelled: 'bg-slate-100 text-slate-500', reversed: 'bg-slate-100 text-slate-500' }
</script>

<template>
    <Shell title="Salary Sheets" :subtitle="`${structures} person(s) with a salary set`">
        <form v-if="can.manage" class="mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900" @submit.prevent="form.post(route('pay.sheets.store'))">
            <label><span class="field-label">Month</span><input v-model="form.month" type="month" class="field !w-48" :max="month" required></label>
            <button type="submit" class="btn btn-primary" :disabled="form.processing || !structures">Make salary sheet</button>
            <p v-if="!structures" class="pb-2 text-orange-700">Set salaries under <Link :href="route('pay.structures')" class="underline">Salary Structure</Link> first.</p>
            <p v-for="(e, k) in form.errors" :key="k" class="w-full text-red-700">{{ e }}</p>
        </form>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[720px]"><thead><tr><th>Sheet</th><th>Status</th><th class="text-right">People</th><th class="text-right">Net salary</th><th class="text-right">Paid</th><th>Made by</th></tr></thead>
                <tbody><tr v-for="s in sheets.data" :key="s.id"><td><Link :href="route('pay.sheet', s.id)" class="font-semibold text-brand-700 hover:underline">{{ s.title }}</Link><span v-if="s.remarks" class="block text-xs text-slate-500">{{ s.remarks }}</span></td>
                    <td><span class="badge" :class="colours[s.status]">{{ s.status }}</span></td><td class="text-right">{{ s.people ?? 0 }}</td><td class="text-right tabular-nums">{{ s.net ?? '0.00' }}</td><td class="text-right tabular-nums">{{ s.paid ?? '0.00' }}</td><td>{{ s.made_by }}</td></tr>
                    <tr v-if="!sheets.data.length"><td colspan="6" class="py-6 text-center text-slate-500">No salary sheet yet.</td></tr></tbody></table>
        </div>
        <nav v-if="sheets.last_page > 1" class="mt-3 flex flex-wrap gap-1" aria-label="Pages"><component :is="l.url ? Link : 'span'" v-for="(l, i) in sheets.links" :key="i" :href="l.url" class="rounded border px-3 py-1 text-sm" :class="l.active ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-200'" v-html="l.label" /></nav>
    </Shell>
</template>
