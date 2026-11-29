<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({ years: Array, suggest: Object, numbering: Object, can: Object })
const form = useForm({ ...props.suggest })
const editing = ref(null)
const open = ref(false)
const add = () => { editing.value = null; Object.assign(form, props.suggest); form.clearErrors(); open.value = true }
const edit = (y) => { editing.value = y.id; Object.assign(form, { name: y.name, starts_on: y.starts_on, ends_on: y.ends_on }); form.clearErrors(); open.value = true }
const keep = { preserveScroll: true, preserveState: true }
const save = () => { const done = { ...keep, onSuccess: () => { open.value = false } }; editing.value ? form.put(route('acc.years.update', editing.value), done) : form.post(route('acc.years.store'), done) }
const busy = ref(false)
const run = (name, y, question) => { if (window.confirm(question)) router.post(route(name, y.id), {}, { ...keep, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false } }) }
const remove = (y) => { if (window.confirm(`Delete the fiscal year ${y.name}?`)) router.delete(route('acc.years.destroy', y.id), keep) }

const numbers = useForm({ format: props.numbering.format, prefixes: { ...props.numbering.prefixes } })
watch(() => props.numbering, (n) => Object.assign(numbers, { format: n.format, prefixes: { ...n.prefixes } }))
const labels = { fee: 'Fee', income: 'Income', expense: 'Expense', contra: 'Contra', journal: 'Journal', salary: 'Salary', asset: 'Asset', reversal: 'Reversal', opening: 'Opening' }
const example = computed(() => numbers.format.replace('{PREFIX}', numbers.prefixes.expense).replace('{YEAR}', (props.years[0]?.starts_on ?? props.suggest.starts_on).slice(0, 4)).replace(/\{SEQ(?::(\d))?\}/, (m, n) => '1'.padStart(Number(n || 1), '0')))
</script>

<template>
    <Shell title="Fiscal Years" subtitle="Entries can be written only inside an open fiscal year.">
        <template #actions><button v-if="can.setup" type="button" class="btn btn-primary" @click="add">+ New fiscal year</button></template>
        <form v-if="open" class="mb-4 grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-4 sm:grid-cols-3 dark:bg-slate-900" @submit.prevent="save">
            <label><span class="field-label">Name *</span><input v-model="form.name" class="field" maxlength="40" required></label>
            <label><span class="field-label">Starts *</span><input v-model="form.starts_on" type="date" class="field" required></label>
            <label><span class="field-label">Ends *</span><input v-model="form.ends_on" type="date" class="field" :min="form.starts_on" required></label>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-700 sm:col-span-3">{{ e }}</p>
            <div class="flex gap-2 sm:col-span-3"><button type="submit" class="btn btn-primary" :disabled="form.processing">Save</button><button type="button" class="btn" @click="open = false">Cancel</button></div>
        </form>
        <p v-if="!years.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No fiscal year yet. Add the first one to begin.</p>
        <article v-for="y in years" :key="y.id" class="mb-3 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-center gap-3">
                <b class="text-base">{{ y.name }}</b><span class="text-slate-500">{{ y.starts_on }} – {{ y.ends_on }}</span>
                <span v-if="y.closed_at" class="badge bg-slate-200 text-slate-700">🔒 Closed {{ y.closed_at }}</span><span v-else-if="y.active" class="badge bg-green-100 text-green-900">Active</span><span v-else class="badge bg-yellow-100 text-yellow-900">Open</span>
                <span class="text-slate-500">{{ y.entries }} entr{{ y.entries === 1 ? 'y' : 'ies' }}</span><span class="flex-1" />
                <Link :href="route('acc.opening', { year: y.id })" class="font-medium text-brand-700 hover:underline">Opening balances</Link>
                <template v-if="!y.closed_at && can.setup"><button type="button" class="font-medium text-brand-700 hover:underline" @click="edit(y)">Edit</button><button v-if="!y.active" type="button" class="font-medium text-brand-700 hover:underline" @click="run('acc.years.activate', y, `Make ${y.name} the active year?`)">Make active</button><button v-if="!y.entries" type="button" class="text-red-700 hover:underline" @click="remove(y)">Delete</button></template>
                <button v-if="!y.closed_at && can.close" type="button" class="btn btn-danger !h-8" :disabled="busy || y.blockers.length > 0" @click="run('acc.years.close', y, `Close ${y.name}?\n\nBalances are carried into the next year and ${y.name} is locked for good. This cannot be undone.`)">Close year</button>
            </div>
            <ul v-if="!y.closed_at && can.close && y.blockers.length" class="mt-2 list-disc pl-5 text-xs text-slate-500"><li v-for="b in y.blockers" :key="b">{{ b }}</li></ul>
        </article>

        <form v-if="can.setup" class="mt-6 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900" @submit.prevent="numbers.put(route('acc.numbering'), { preserveScroll: true, preserveState: true })">
            <h2 class="mb-1 font-semibold">Voucher numbers</h2>
            <p class="mb-3 text-slate-500">Each voucher type has its own series in each fiscal year. Use {PREFIX}, {YEAR} and {SEQ:4} (4 = digits).</p>
            <div class="flex flex-wrap items-end gap-3"><label><span class="field-label">Format</span><input v-model="numbers.format" class="field !w-72 font-mono" maxlength="30" required></label><p class="pb-2">Example: <b class="font-mono">{{ example }}</b></p></div>
            <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5"><label v-for="(label, k) in labels" :key="k"><span class="field-label">{{ label }} prefix</span><input v-model="numbers.prefixes[k]" class="field font-mono" maxlength="8" required></label></div>
            <p v-for="(e, k) in numbers.errors" :key="k" class="mt-1 text-red-700">{{ e }}</p>
            <button type="submit" class="btn btn-primary mt-3" :disabled="numbers.processing">Save numbering</button>
        </form>
    </Shell>
</template>
