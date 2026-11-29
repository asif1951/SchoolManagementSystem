<script setup>
/** The leave reports; the Leave Balance page is the balance report on its own. */
import Shell from '@/Components/Exams/Shell.vue'
import { router } from '@inertiajs/vue3'
import { computed, reactive, watch } from 'vue'

const props = defineProps({ type: String, types: Object, filters: Object, table: Object, people: Array, balancePage: Boolean })
const f = reactive({})
watch(() => props.filters, (v) => Object.assign(f, { year: v.year, month: v.month ?? '', kind: v.kind ?? '', employee: v.employee ?? '' }), { immediate: true })
const query = (type = props.type) => Object.fromEntries(Object.entries({ ...(props.balancePage ? {} : { type }), ...(type === 'today' ? {} : f) }).filter(([, v]) => v))
const go = (type = props.type) => router.get(route(props.balancePage ? 'hr.leave.balance' : 'hr.leave.reports'), query(type), { preserveState: true, preserveScroll: true, replace: true })
const now = new Date().getFullYear()
const years = Array.from({ length: 7 }, (_, i) => now + 1 - i)
const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']
const people = computed(() => props.people.filter((p) => !f.kind || p.kind === f.kind))
const printUrl = computed(() => route('hr.leave.reports.print', { ...query(), type: props.type }))
</script>

<template>
    <Shell :title="balancePage ? 'Leave Balance' : 'Leave Reports'" :subtitle="balancePage ? 'Entitled, used and remaining, person by person.' : 'Print or save as PDF from the print window.'">
        <template #actions><a v-if="table" class="btn" target="_blank" rel="noopener" :href="printUrl">⎙ Print</a></template>
        <nav v-if="!balancePage" class="mb-3 flex gap-1 overflow-x-auto rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900" role="tablist">
            <button v-for="(label, k) in types" :key="k" type="button" role="tab" :aria-selected="type === k" class="shrink-0 rounded-md px-3 py-2 text-sm font-semibold" :class="type === k ? 'bg-brand-700 text-white' : 'hover:bg-slate-100 dark:hover:bg-slate-800'" @click="go(k)">{{ label }}</button>
        </nav>
        <div v-if="type !== 'today'" class="mb-3 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
            <label><span class="field-label">Year</span><select v-model="f.year" class="field !w-28" @change="go()"><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select></label>
            <label v-if="type === 'period'"><span class="field-label">Month</span><select v-model="f.month" class="field !w-40" @change="go()"><option value="">Whole year</option><option v-for="(m, i) in months" :key="m" :value="i + 1">{{ m }}</option></select></label>
            <label v-if="type !== 'history'"><span class="field-label">Section</span><select v-model="f.kind" class="field !w-44" @change="f.employee = ''; go()"><option value="">Teachers and staff</option><option value="teacher">Teachers</option><option value="staff">Staff</option></select></label>
            <label v-if="type !== 'period'"><span class="field-label">Person{{ type === 'balance' ? ' (optional)' : '' }}</span><select v-model="f.employee" class="field !w-72" @change="go()"><option value="">{{ type === 'history' ? 'Choose a person' : 'Everyone' }}</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name_en }} · {{ p.uid }}{{ p.status !== 'active' ? ' (left)' : '' }}</option></select></label>
        </div>
        <p v-if="!table" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">Choose a person to see their leave history.</p>
        <template v-else>
            <p class="mb-2 text-sm text-slate-600 dark:text-slate-400">{{ table.note }}</p>
            <p v-if="!table.rows.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">Nothing to show.</p>
            <div v-else class="max-h-[70vh] overflow-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <table class="data-table min-w-[720px]"><thead class="sticky top-0"><tr><th v-for="(c, i) in table.columns" :key="c" :class="!table.left.includes(i) && 'text-center'">{{ c }}</th></tr></thead>
                    <tbody><tr v-for="(row, r) in table.rows" :key="r"><td v-for="(v, i) in row" :key="i" :class="!table.left.includes(i) && 'text-center'">{{ v }}</td></tr></tbody></table>
            </div>
        </template>
    </Shell>
</template>
