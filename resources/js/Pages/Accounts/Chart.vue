<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { router, useForm } from '@inertiajs/vue3'
import { computed, reactive, ref } from 'vue'

const props = defineProps({ accounts: Array, can: Object })
const types = { asset: 'Asset', liability: 'Liability', equity: 'Fund / Equity', income: 'Income', expense: 'Expense' }
const type = ref('')
const search = ref('')
const closed = reactive({})
const children = computed(() => props.accounts.reduce((m, a) => { (m[a.parent_id ?? 0] ??= []).push(a); return m }, {}))
const rows = computed(() => {
    const q = search.value.trim().toLowerCase()
    const out = []
    const walk = (parent, depth) => {
        for (const a of children.value[parent] ?? []) {
            if (type.value && a.type !== type.value) continue
            const mine = !q || `${a.code} ${a.name_en} ${a.name_bn ?? ''}`.toLowerCase().includes(q)
            const at = out.length
            out.push({ ...a, depth, kids: (children.value[a.id] ?? []).length })
            if (q || !closed[a.id]) walk(a.id, depth + 1)
            // while searching, keep a heading only when it or something under it matches
            if (q && !mine && out.length === at + 1) out.pop()
        }
    }
    walk(0, 0)
    return out
})

const form = useForm({ code: '', name_en: '', name_bn: '', type: 'asset', parent_id: '', is_group: false, is_active: true })
const editing = ref(null)
const open = ref(false)
const headings = computed(() => props.accounts.filter((a) => a.is_group && a.type === form.type && a.id !== editing.value?.id))
const add = (parent = null) => { editing.value = null; Object.assign(form, { code: '', name_en: '', name_bn: '', type: parent?.type ?? (type.value || 'asset'), parent_id: parent?.id ?? '', is_group: false, is_active: true }); form.clearErrors(); open.value = true; window.scrollTo({ top: 0, behavior: 'smooth' }) }
const edit = (a) => { editing.value = a; Object.assign(form, { code: a.code, name_en: a.name_en, name_bn: a.name_bn ?? '', type: a.type, parent_id: a.parent_id ?? '', is_group: a.is_group, is_active: a.is_active }); form.clearErrors(); open.value = true; window.scrollTo({ top: 0, behavior: 'smooth' }) }
const save = () => {
    const done = { preserveScroll: true, preserveState: true, onSuccess: () => { open.value = false } }
    form.transform((d) => ({ ...d, parent_id: d.parent_id || null }))
    editing.value ? form.put(route('acc.chart.update', editing.value.id), done) : form.post(route('acc.chart.store'), done)
}
const remove = (a) => { if (window.confirm(`Delete ${a.code} ${a.name_en}?`)) router.delete(route('acc.chart.destroy', a.id), { preserveScroll: true, preserveState: true }) }
</script>

<template>
    <Shell title="Chart of Accounts" subtitle="Headings hold accounts; entries are posted to the accounts under them.">
        <template #actions><button v-if="can.setup" type="button" class="btn btn-primary" @click="add()">+ New account</button></template>
        <form v-if="open" class="mb-4 grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3 dark:bg-slate-900" @submit.prevent="save">
            <h2 class="font-semibold sm:col-span-2 lg:col-span-3">{{ editing ? `Edit ${editing.code} ${editing.name_en}` : 'New account' }}<span v-if="editing?.system" class="badge ml-2 bg-brand-100 text-brand-900">System account</span></h2>
            <label><span class="field-label">Type *</span><select v-model="form.type" class="field" :disabled="editing?.system || editing?.used" @change="form.parent_id = ''"><option v-for="(label, k) in types" :key="k" :value="k">{{ label }}</option></select></label>
            <label><span class="field-label">Under heading</span><select v-model="form.parent_id" class="field"><option value="">(top level)</option><option v-for="h in headings" :key="h.id" :value="h.id">{{ h.code }} {{ h.name_en }}</option></select></label>
            <label><span class="field-label">Code *</span><input v-model="form.code" class="field" maxlength="20" required></label>
            <label><span class="field-label">Name (English) *</span><input v-model="form.name_en" class="field" maxlength="150" required></label>
            <label><span class="field-label">নাম (বাংলা)</span><input v-model="form.name_bn" class="field" maxlength="150" lang="bn"></label>
            <div class="flex items-end gap-4 pb-2 text-sm"><label class="flex items-center gap-2"><input v-model="form.is_group" type="checkbox" :disabled="editing?.system"> Heading</label><label class="flex items-center gap-2"><input v-model="form.is_active" type="checkbox" :disabled="editing?.system"> Active</label></div>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-700 sm:col-span-2 lg:col-span-3">{{ e }}</p>
            <div class="flex gap-2 sm:col-span-2 lg:col-span-3"><button type="submit" class="btn btn-primary" :disabled="form.processing">Save</button><button type="button" class="btn" @click="open = false">Cancel</button></div>
        </form>
        <div class="mb-3 flex flex-wrap gap-2">
            <input v-model="search" type="search" class="field !w-64" placeholder="Search code or name" aria-label="Search accounts">
            <select v-model="type" class="field !w-48" aria-label="Type"><option value="">All five types</option><option v-for="(label, k) in types" :key="k" :value="k">{{ label }}</option></select>
        </div>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[720px]"><thead><tr><th>Account</th><th>নাম</th><th>Type</th><th>Status</th><th v-if="can.setup">Actions</th></tr></thead>
                <tbody><tr v-for="a in rows" :key="a.id" :class="!a.is_active && 'opacity-60'">
                    <td><span class="flex items-center gap-2" :style="{ paddingLeft: `${a.depth * 1.5}rem` }">
                        <button v-if="a.is_group && a.kids" type="button" class="w-4 text-slate-500" :aria-expanded="!closed[a.id]" :aria-label="`Show accounts under ${a.name_en}`" @click="closed[a.id] = !closed[a.id]">{{ closed[a.id] ? '▸' : '▾' }}</button><span v-else class="w-4" />
                        <span class="font-mono text-xs text-slate-500">{{ a.code }}</span><span :class="a.is_group && 'font-semibold'">{{ a.name_en }}</span><span v-if="a.system" class="badge bg-brand-100 text-brand-900" title="Used by automatic posting; cannot be deleted">System</span></span></td>
                    <td>{{ a.name_bn }}</td><td>{{ types[a.type] }}</td><td><span class="badge" :class="a.is_active ? 'bg-green-100 text-green-900' : 'bg-slate-200 text-slate-700'">{{ a.is_active ? 'Active' : 'Off' }}</span></td>
                    <td v-if="can.setup" class="whitespace-nowrap"><button v-if="a.is_group" type="button" class="mr-3 font-medium text-brand-700 hover:underline" @click="add(a)">+ Under</button><button type="button" class="mr-3 font-medium text-brand-700 hover:underline" @click="edit(a)">Edit</button><button v-if="!a.system && !a.used && !a.kids" type="button" class="text-red-700 hover:underline" @click="remove(a)">Delete</button></td>
                </tr></tbody></table>
        </div>
    </Shell>
</template>
