<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'
import { reactive } from 'vue'

const props = defineProps({ years: Array, filters: Object, exams: Array, canManage: Boolean })
const f = reactive({ ...props.filters })
const load = () => router.get(route('exam.list'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true })
const setStatus = (e, status) => router.post(route('exam.status', e.id), { status }, { preserveScroll: true, preserveState: true })
const remove = (e) => { if (window.confirm(`Delete "${e.name}"? This cannot be undone.`)) router.delete(route('exam.destroy', e.id)) }
const look = { draft: 'bg-slate-100 text-slate-700', open: 'bg-green-100 text-green-900', closed: 'bg-yellow-100 text-yellow-900' }
</script>

<template>
    <Shell title="Exam List" subtitle="Every exam of a year, with its progress.">
        <template #actions><Link v-if="canManage" :href="route('exam.create', { year: filters.year })" class="btn btn-primary">+ Create exam</Link></template>
        <form class="mb-4 grid gap-3 rounded-lg border border-slate-200 bg-white p-3 sm:grid-cols-4 dark:border-slate-800 dark:bg-slate-900" @submit.prevent="load">
            <label><span class="field-label">Academic year</span><select v-model="f.year" class="field" @change="load"><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select></label>
            <label><span class="field-label">Status</span><select v-model="f.status" class="field" @change="load"><option value="">All</option><option value="draft">Draft</option><option value="open">Open for marks</option><option value="closed">Closed</option></select></label>
            <label class="sm:col-span-2"><span class="field-label">Search by name</span><span class="flex gap-2"><input v-model="f.search" type="search" class="field" maxlength="100"><button type="submit" class="btn">Search</button></span></label>
        </form>
        <p v-if="!exams.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No exam matches.</p>
        <div v-else class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[820px]">
                <thead><tr><th>Exam</th><th>Dates</th><th>Status</th><th class="text-right">Classes</th><th class="text-right">Marks</th><th class="text-right">Processed</th><th class="text-right">Published</th><th>Actions</th></tr></thead>
                <tbody>
                    <tr v-for="e in exams" :key="e.id">
                        <td><span class="font-semibold">{{ e.name }}</span><span v-if="e.is_final" class="badge ml-1 bg-brand-100 text-brand-900">Final</span><span v-if="e.is_class_test" class="badge ml-1 bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">Class test</span><span v-if="e.adds" class="block text-xs text-slate-500">Adds {{ e.adds }}</span></td>
                        <td class="whitespace-nowrap text-sm">{{ e.starts_on ? `${e.starts_on} – ${e.ends_on}` : '—' }}</td>
                        <td><select v-if="canManage" class="field !h-8 !w-auto text-xs" :value="e.status" :aria-label="`Status of ${e.name}`" @change="setStatus(e, $event.target.value)"><option value="draft">Draft</option><option value="open">Open for marks</option><option value="closed">Closed</option></select><span v-else class="badge" :class="look[e.status]">{{ e.status }}</span></td>
                        <td class="text-right tabular-nums">{{ e.classes }}</td><td class="text-right tabular-nums">{{ e.marks }}</td><td class="text-right tabular-nums">{{ e.processed }}/{{ e.classes }}</td><td class="text-right tabular-nums">{{ e.published }}/{{ e.classes }}</td>
                        <td><span class="flex flex-wrap gap-2 text-sm font-medium">
                            <Link v-if="canManage" :href="route('exam.create', { exam: e.id })" class="text-brand-700 hover:underline">Configure</Link>
                            <Link :href="route('exam.results.exam', { exam: e.id })" class="text-brand-700 hover:underline">Result</Link>
                            <Link :href="route('exam.summary', { exam: e.id })" class="text-brand-700 hover:underline">Summary</Link>
                            <button v-if="canManage && !e.marks && !e.published" type="button" class="text-red-700 hover:underline" @click="remove(e)">Delete</button>
                        </span></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Shell>
</template>
