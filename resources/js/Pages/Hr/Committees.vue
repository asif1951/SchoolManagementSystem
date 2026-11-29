<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import CommitteeForm from '@/Components/Hr/CommitteeForm.vue'
import CommitteeReminder from '@/Components/Hr/CommitteeReminder.vue'
import { Link, router } from '@inertiajs/vue3'
import { ref } from 'vue'

const props = defineProps({ view: String, type: [Number, String], committees: Array, types: Array, reminders: Array, canManage: Boolean })
const creating = ref(false)
const go = (view, type) => router.get(route('hr.committees'), Object.fromEntries(Object.entries({ view: view === 'archive' ? 'archive' : '', type }).filter(([, v]) => v)), { preserveState: true, replace: true })
const look = { active: 'bg-green-100 text-green-900', expired: 'bg-orange-100 text-orange-900', dissolved: 'bg-slate-200 text-slate-700' }
</script>

<template>
    <Shell title="Committees" subtitle="Managing Committee, Governing Body and Ad-hoc Committee, with their history.">
        <template #actions><button v-if="canManage" type="button" class="btn btn-primary" @click="creating = !creating">+ New committee</button></template>
        <CommitteeReminder :items="reminders" class="mb-4" />
        <CommitteeForm v-if="creating" :types="types" class="mb-4" @close="creating = false" />
        <div class="mb-3 flex flex-wrap items-end gap-3">
            <nav class="flex gap-1 rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900" role="tablist">
                <button v-for="[k, label] in [['current', 'Current'], ['archive', 'History']]" :key="k" type="button" role="tab" :aria-selected="view === k" class="rounded-md px-3 py-2 text-sm font-semibold" :class="view === k ? 'bg-brand-700 text-white' : 'hover:bg-slate-100 dark:hover:bg-slate-800'" @click="go(k, type)">{{ label }}</button>
            </nav>
            <label><span class="field-label">Type</span><select class="field !w-60" :value="type" @change="go(view, $event.target.value)"><option value="">All types</option><option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
        </div>
        <p v-if="!committees.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">{{ view === 'archive' ? 'No past committee.' : 'No current committee.' }}</p>
        <div v-else class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[820px]"><thead><tr><th>Committee</th><th>Formed</th><th>Term</th><th>Approval memo</th><th>Status</th><th class="text-right">Members</th><th class="text-right">Meetings</th><th></th></tr></thead>
                <tbody><tr v-for="c in committees" :key="c.id">
                    <td class="font-semibold">{{ c.type }}</td><td>{{ c.formed_on }}</td><td class="whitespace-nowrap">{{ c.term_starts_on }} – {{ c.term_ends_on }}<span v-if="c.state === 'active'" class="block text-xs text-slate-500">{{ c.days_left }} day(s) left</span></td><td>{{ c.memo_no || '—' }}</td>
                    <td><span class="badge capitalize" :class="look[c.state]">{{ c.state }}</span></td><td class="text-right">{{ c.members }}</td><td class="text-right">{{ c.meetings }}</td>
                    <td><Link :href="route('hr.committees.show', c.id)" class="font-medium text-brand-700 hover:underline">Open</Link></td>
                </tr></tbody></table>
        </div>
    </Shell>
</template>
