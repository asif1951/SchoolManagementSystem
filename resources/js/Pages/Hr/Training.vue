<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, reactive, ref } from 'vue'

const props = defineProps({ kind: String, view: String, filters: Object, names: Array, records: Object, report: Object, organizers: Array, people: Array, person: Number, canManage: Boolean })
const teachers = computed(() => props.kind === 'teachers')
const who = computed(() => (teachers.value ? 'Teacher' : 'Staff member'))
const f = reactive({ ...props.filters })
const go = (view = props.view) => router.get(route('hr.training', props.kind), Object.fromEntries(Object.entries({ view: view === 'report' ? 'report' : '', ...f }).filter(([, v]) => v)), { preserveState: true, replace: true })

const blank = () => ({ employee_id: props.person ?? '', name: '', organizer: '', starts_on: '', ends_on: '', duration: '', venue: '', is_master_trainer: false, certificate: null })
const form = useForm(blank())
const editing = ref(null)
const open = ref(!!props.person)
const picker = ref(null)
const add = () => { editing.value = null; Object.assign(form, blank()); form.clearErrors(); open.value = true }
const edit = (r) => { editing.value = r.id; Object.assign(form, { employee_id: r.employee_id, name: r.name, organizer: r.organizer, starts_on: r.starts_on, ends_on: r.ends_on, duration: r.duration, venue: r.venue ?? '', is_master_trainer: r.is_master_trainer, certificate: null }); form.clearErrors(); open.value = true; window.scrollTo({ top: 0, behavior: 'smooth' }) }
const save = () => {
    form.transform((d) => ({ ...d, is_master_trainer: d.is_master_trainer ? 1 : 0, ...(editing.value ? { _method: 'put' } : {}) }))
        .post(editing.value ? route('hr.training.update', [props.kind, editing.value]) : route('hr.training.store', props.kind), {
            preserveScroll: true, preserveState: true, forceFormData: true,
            onSuccess: (page) => { if (page.props.flash?.success) { if (editing.value) open.value = false; else { form.employee_id = ''; form.certificate = null; if (picker.value) picker.value.value = '' } } },
        })
}
const remove = (r) => { if (window.confirm(`Remove "${r.name}" of ${r.person}?`)) router.delete(route('hr.training.destroy', [props.kind, r.id]), { preserveScroll: true }) }
</script>

<template>
    <Shell :title="teachers ? 'Teacher ToT' : 'Staff ToT'" subtitle="Training records, and who has or has not received a training.">
        <template #actions><button v-if="canManage" type="button" class="btn btn-primary" @click="add">+ Add training</button></template>

        <form v-if="open && canManage" class="mb-4 grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3 dark:bg-slate-900" @submit.prevent="save">
            <h2 class="font-semibold sm:col-span-2 lg:col-span-3">{{ editing ? 'Edit training' : 'New training record' }}</h2>
            <label><span class="field-label">{{ who }} *</span><select v-model="form.employee_id" class="field" required><option value="" disabled>Choose</option><option v-for="p in people" :key="p.id" :value="p.id">{{ p.name_en }} · {{ p.uid }}{{ p.status !== 'active' ? ' (left)' : '' }}</option></select></label>
            <label><span class="field-label">Training name *</span><input v-model="form.name" class="field" maxlength="150" list="training-names" required><datalist id="training-names"><option v-for="n in names" :key="n" :value="n" /></datalist></label>
            <label><span class="field-label">Organizer *</span><input v-model="form.organizer" class="field" maxlength="120" list="organizers" required><datalist id="organizers"><option v-for="o in organizers" :key="o" :value="o" /></datalist></label>
            <label><span class="field-label">Start date *</span><input v-model="form.starts_on" type="date" class="field" required></label>
            <label><span class="field-label">End date *</span><input v-model="form.ends_on" type="date" class="field" :min="form.starts_on" required></label>
            <label><span class="field-label">Duration</span><input v-model="form.duration" class="field" maxlength="60" placeholder="Counted from the dates if empty"></label>
            <label><span class="field-label">Venue</span><input v-model="form.venue" class="field" maxlength="200"></label>
            <label><span class="field-label">Certificate (PDF, JPG, PNG)</span><input ref="picker" type="file" accept=".pdf,.jpg,.jpeg,.png" class="field !h-auto py-1.5" @change="form.certificate = $event.target.files[0] || null"></label>
            <label class="flex items-end gap-2 pb-2 text-sm"><input v-model="form.is_master_trainer" type="checkbox"> Master trainer</label>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-700 sm:col-span-2 lg:col-span-3">{{ e }}</p>
            <div class="flex gap-2 sm:col-span-2 lg:col-span-3"><button type="submit" class="btn btn-primary" :disabled="form.processing">Save</button><button type="button" class="btn" @click="open = false">Close</button></div>
        </form>

        <nav class="mb-3 flex gap-1 rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900" role="tablist">
            <button v-for="[k, label] in [['records', 'Records'], ['report', 'Who received it']]" :key="k" type="button" role="tab" :aria-selected="view === k" class="rounded-md px-3 py-2 text-sm font-semibold" :class="view === k ? 'bg-brand-700 text-white' : 'hover:bg-slate-100 dark:hover:bg-slate-800'" @click="go(k)">{{ label }}</button>
        </nav>
        <form class="mb-3 flex flex-wrap items-end gap-3" @submit.prevent="go()">
            <label><span class="field-label">Training</span><select v-model="f.training" class="field !w-72" @change="go()"><option value="">{{ view === 'report' ? 'Choose a training' : 'All trainings' }}</option><option v-for="n in names" :key="n" :value="n">{{ n }}</option></select></label>
            <label v-if="view === 'records'"><span class="field-label">{{ who }}</span><span class="flex gap-2"><input v-model="f.search" type="search" class="field" maxlength="80" placeholder="Name or ID"><button type="submit" class="btn">Search</button></span></label>
            <a v-if="report" class="btn" target="_blank" rel="noopener" :href="route('hr.training.print', { kind, training: report.training })">⎙ Print report</a>
        </form>

        <template v-if="view === 'records'">
            <p v-if="!records.data.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No training record.</p>
            <div v-else class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <table class="data-table min-w-[860px]"><thead><tr><th>{{ who }}</th><th>Training</th><th>Organizer</th><th>Dates</th><th>Duration</th><th>Venue</th><th>Certificate</th><th v-if="canManage">Actions</th></tr></thead>
                    <tbody><tr v-for="r in records.data" :key="r.id">
                        <td><Link :href="route('hr.people.show', [kind, r.employee_id])" class="font-semibold hover:underline">{{ r.person }}</Link><span class="block text-xs text-slate-500">{{ r.uid }}{{ r.left ? ' · left' : '' }}</span></td>
                        <td>{{ r.name }}<span v-if="r.is_master_trainer" class="badge ml-1 bg-brand-100 text-brand-900">Master trainer</span></td><td>{{ r.organizer }}</td><td class="whitespace-nowrap">{{ r.starts_on }} – {{ r.ends_on }}</td><td>{{ r.duration }}</td><td>{{ r.venue }}</td>
                        <td><a v-if="canManage && r.certificate_name" class="font-medium text-brand-700 hover:underline" :href="route('hr.training.certificate', [kind, r.id])">Download</a><span v-else>{{ r.certificate_name ? 'On file' : '—' }}</span></td>
                        <td v-if="canManage" class="whitespace-nowrap"><button type="button" class="mr-3 font-medium text-brand-700 hover:underline" @click="edit(r)">Edit</button><button type="button" class="text-red-700 hover:underline" @click="remove(r)">Remove</button></td>
                    </tr></tbody></table>
            </div>
            <nav v-if="records.last_page > 1" class="mt-3 flex items-center gap-3 text-sm" aria-label="Pages"><Link v-if="records.prev_page_url" :href="records.prev_page_url" class="btn">‹ Previous</Link><span>Page {{ records.current_page }} of {{ records.last_page }}</span><Link v-if="records.next_page_url" :href="records.next_page_url" class="btn">Next ›</Link></nav>
        </template>
        <template v-else>
            <p v-if="!report" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">{{ names.length ? 'Choose a training to see the report.' : 'Add a training record first.' }}</p>
            <div v-else class="grid gap-4 lg:grid-cols-2">
                <section v-for="[label, list, got] in [['Received', report.received, true], ['Not received', report.missing, false]]" :key="label" class="overflow-x-auto rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="mb-2 text-sm font-semibold" :class="got ? 'text-green-800' : 'text-red-700'">{{ label }} ({{ list.length }})</h2>
                    <p v-if="!list.length" class="text-sm text-slate-500">Nobody.</p>
                    <table v-else class="data-table"><thead><tr><th>Name</th><th>Designation</th><th>{{ got ? 'Completed' : 'Mobile' }}</th></tr></thead>
                        <tbody><tr v-for="p in list" :key="p.id"><td><Link :href="route('hr.people.show', [kind, p.id])" class="font-medium hover:underline">{{ p.name }}</Link><span v-if="p.master" class="badge ml-1 bg-brand-100 text-brand-900">Master trainer</span><span class="block text-xs text-slate-500">{{ p.uid }}</span></td><td>{{ p.designation }}</td><td>{{ got ? p.ends_on : p.phone }}</td></tr></tbody></table>
                </section>
            </div>
        </template>
    </Shell>
</template>
