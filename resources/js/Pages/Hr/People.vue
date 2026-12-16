<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, reactive, ref } from 'vue'

const props = defineProps({ kind: String, old: Boolean, filters: Object, people: Object, leftStatuses: Object, designations: Array, subjects: Array, canManage: Boolean, websiteFields: Array })
const choices = { phone: 'Mobile & WhatsApp', email: 'Email', date_of_birth: 'Date of birth', father_name: "Father's name", mother_name: "Mother's name", present_address: 'Present address', permanent_address: 'Permanent address', nid: 'National ID' }
const settings = ref(false)
const chosen = ref([...(props.websiteFields ?? [])])
const savingFields = ref(false)
const saveFields = () => {
    if (chosen.value.includes('nid') && !props.websiteFields?.includes('nid') && !window.confirm(`The National ID of all ${teachers.value ? 'teachers' : 'staff'} shown on the website will be visible to everyone on the internet. Continue?`)) return
    router.put(route('hr.people.website-fields', props.kind), { fields: chosen.value }, {
        preserveScroll: true, preserveState: true,
        onStart: () => { savingFields.value = true }, onFinish: () => { savingFields.value = false }, onSuccess: () => { settings.value = false },
    })
}
const teachers = computed(() => props.kind === 'teachers')
const title = computed(() => `${props.old ? 'Old' : 'Current'} ${teachers.value ? 'Teachers' : 'Staff'}`)
const f = reactive({ ...props.filters })
const remove = (p) => window.confirm(`Delete ${p.name}? This cannot be undone.`) && router.delete(route('hr.people.destroy', [props.kind, p.id]), { preserveScroll: true })
const load = () => router.get(route(props.old ? 'hr.people.old' : 'hr.people.current', props.kind), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true })
</script>

<template>
    <Shell :title="title" :subtitle="`${people.total} ${old ? 'who have left' : 'working now'}.`">
        <template #actions><template v-if="canManage && !old"><button type="button" class="btn" :aria-expanded="settings" @click="settings = !settings">⚙ Website settings</button><Link :href="route('hr.people.create', kind)" class="btn btn-primary">+ {{ teachers ? 'Teacher' : 'Staff' }} Entry</Link></template></template>
        <form v-if="settings" class="mb-4 rounded-xl border border-brand-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900" @submit.prevent="saveFields">
            <h2 class="text-sm font-semibold">What visitors see on the website, for all {{ teachers ? 'teachers' : 'staff' }}</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Name, photo, designation, joining date, qualification and experience are always shown. Tick what else to show; it applies to everyone at once.<span v-if="websiteFields === null"> Nothing has been chosen here yet.</span></p>
            <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <label v-for="(text, key) in choices" :key="key" class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2.5 text-sm transition" :class="chosen.includes(key) ? 'border-brand-600 bg-brand-50 dark:bg-slate-800' : 'border-slate-200 dark:border-slate-700'"><input v-model="chosen" type="checkbox" class="rounded" :value="key"> {{ text }}</label>
            </div>
            <p v-if="chosen.includes('nid')" class="mt-2 text-xs text-amber-700 dark:text-amber-300">The National ID will be visible to everyone on the internet.</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary" :disabled="savingFields">{{ savingFields ? 'Saving…' : 'Save for all' }}</button>
                <button type="button" class="btn" @click="chosen = Object.keys(choices).filter((k) => k !== 'nid')">Select all (except NID)</button>
                <button type="button" class="btn" @click="chosen = []">Clear</button>
            </div>
        </form>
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
                    <td><span class="flex items-center gap-2"><img v-if="p.photo" :src="`/storage/${p.photo}`" alt="" loading="lazy" decoding="async" class="h-12 w-12 max-w-none shrink-0 rounded-full object-cover ring-2 ring-brand-100 dark:ring-slate-700"><span v-else class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-brand-100 text-sm font-semibold text-brand-800">{{ p.name.charAt(0) }}</span>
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
