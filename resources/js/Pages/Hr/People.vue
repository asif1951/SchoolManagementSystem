<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, reactive } from 'vue'

const props = defineProps({ kind: String, old: Boolean, filters: Object, people: Object, leftStatuses: Object, designations: Array, subjects: Array, canManage: Boolean })
const teachers = computed(() => props.kind === 'teachers')
const title = computed(() => `${props.old ? 'Old' : 'Current'} ${teachers.value ? 'Teachers' : 'Staff'}`)
const f = reactive({ ...props.filters })
const remove = (p) => window.confirm(`Delete ${p.name}? This cannot be undone.`) && router.delete(route('hr.people.destroy', [props.kind, p.id]), { preserveScroll: true })
const load = () => router.get(route(props.old ? 'hr.people.old' : 'hr.people.current', props.kind), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true })
</script>

<template>
    <Shell :title="title" :subtitle="`${people.total} ${old ? 'who have left' : 'working now'}.`">
        <template #actions><Link v-if="canManage && !old" :href="route('hr.people.create', kind)" class="btn btn-primary">+ {{ teachers ? 'Teacher' : 'Staff' }} Entry</Link></template>
        <form class="mb-4 grid gap-3 rounded-lg border border-slate-200 bg-white p-3 sm:grid-cols-2 lg:grid-cols-5 dark:border-slate-800 dark:bg-slate-900" @submit.prevent="load">
            <label class="lg:col-span-2"><span class="field-label">Search</span><span class="flex gap-2"><input v-model="f.search" type="search" class="field" maxlength="80" placeholder="Name, ID, mobile or index no"><button type="submit" class="btn">Search</button></span></label>
            <label><span class="field-label">Designation</span><select v-model="f.designation" class="field" @change="load"><option value="">All</option><option v-for="d in designations" :key="d.id" :value="d.id">{{ d.name }}</option></select></label>
            <label v-if="teachers"><span class="field-label">Subject</span><select v-model="f.subject" class="field" @change="load"><option value="">All</option><option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
            <label><span class="field-label">Gender</span><select v-model="f.gender" class="field" @change="load"><option value="">All</option><option>Male</option><option>Female</option><option>Other</option></select></label>
            <label class="flex items-end gap-2 pb-2 text-sm"><input type="checkbox" :checked="!!f.incomplete" @change="f.incomplete = $event.target.checked ? 1 : ''; load()"> Incomplete only</label>
            <label v-if="old"><span class="field-label">Left as</span><select v-model="f.status" class="field" @change="load"><option value="">All</option><option v-for="(label, k) in leftStatuses" :key="k" :value="k">{{ label }}</option></select></label>
        </form>
        <p v-if="!people.data.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">Nobody to show.</p>
        <div v-else class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[760px]">
                <thead><tr><th>Name</th><th>ID</th><th>Designation</th><th v-if="teachers">Subject</th><th>Mobile</th><th v-if="!old">Joined</th><template v-else><th>Left</th><th>Reason</th></template><th>Actions</th></tr></thead>
                <tbody><tr v-for="p in people.data" :key="p.id">
                    <td><span class="flex items-center gap-2"><img v-if="p.photo" :src="`/storage/${p.photo}`" alt="" class="h-9 w-9 rounded-full object-cover"><span v-else class="flex h-9 w-9 items-center justify-center rounded-full bg-brand-100 text-sm font-semibold text-brand-800">{{ p.name.charAt(0) }}</span>
                        <span><Link :href="route('hr.people.show', [kind, p.id])" class="font-semibold hover:underline">{{ p.name }}</Link><span v-if="p.incomplete" class="badge ml-1 bg-yellow-100 text-yellow-900">Incomplete</span><span class="block text-xs text-slate-500">{{ p.name_bn }}</span></span></span></td>
                    <td class="id">{{ p.uid }}</td><td>{{ p.designation }}</td><td v-if="teachers">{{ p.subject || '—' }}</td><td>{{ p.phone }}</td><td v-if="!old">{{ p.joining_date }}</td>
                    <template v-else><td class="whitespace-nowrap">{{ leftStatuses[p.status] }}<span class="block text-xs text-slate-500">{{ p.left_on }}</span></td><td class="max-w-[16rem]">{{ p.leaving_reason }}</td></template>
                    <td class="whitespace-nowrap"><Link :href="route('hr.people.show', [kind, p.id])" class="mr-3 font-medium text-brand-700 hover:underline">View</Link><Link v-if="canManage" :href="route('hr.people.edit', [kind, p.id])" class="font-medium text-brand-700 hover:underline">Edit</Link><button v-if="canManage" type="button" class="ml-3 font-medium text-red-600 hover:underline dark:text-red-400" @click="remove(p)">Delete</button></td>
                </tr></tbody>
            </table>
        </div>
        <nav v-if="people.last_page > 1" class="mt-3 flex items-center gap-3 text-sm" aria-label="Pages">
            <Link v-if="people.prev_page_url" :href="people.prev_page_url" class="btn" preserve-state>‹ Previous</Link>
            <span>Page {{ people.current_page }} of {{ people.last_page }}</span>
            <Link v-if="people.next_page_url" :href="people.next_page_url" class="btn" preserve-state>Next ›</Link>
        </nav>
    </Shell>
</template>
