<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({ people: Array, types: Array, recent: Object, canApply: Boolean })
const form = useForm({ employee_id: '', leave_type_id: '', starts_on: '', ends_on: '', half_day: false, reason: '', substitute_id: '', document: null })
const kind = ref('teacher')
const person = computed(() => props.people.find((p) => p.id === form.employee_id))
const choices = computed(() => props.types.filter((t) => person.value && ['both', person.value.kind].includes(t.applies_to) && (!t.gender || t.gender === person.value.gender)))
const type = computed(() => props.types.find((t) => t.id === form.leave_type_id))
watch(kind, () => { form.employee_id = '' })
watch(() => form.employee_id, () => { if (!choices.value.some((t) => t.id === form.leave_type_id)) form.leave_type_id = ''; form.substitute_id = '' })

const preview = ref(null)
let asked = 0
watch(() => [form.employee_id, form.leave_type_id, form.starts_on, form.ends_on, form.half_day, props.recent], async () => {
    preview.value = null
    if (!form.employee_id || !form.leave_type_id) return
    const ticket = ++asked
    try {
        const data = (await window.axios.get(route('hr.leave.preview'), { params: { employee_id: form.employee_id, leave_type_id: form.leave_type_id, starts_on: form.starts_on || null, ends_on: (form.half_day ? form.starts_on : form.ends_on) || null, half_day: form.half_day ? 1 : 0 } })).data
        if (ticket === asked) preview.value = data
    } catch (e) { if (ticket === asked) preview.value = { problem: e.response?.data?.message || 'The balance could not be loaded.' } }
})
const picker = ref(null)
const save = () => form.transform((d) => ({ ...d, half_day: d.half_day ? 1 : 0, ends_on: d.half_day ? d.starts_on : d.ends_on, substitute_id: d.substitute_id || null }))
    .post(route('hr.leave.store'), { preserveScroll: true, forceFormData: true, onSuccess: (page) => { if (page.props.flash?.success) { form.reset(); if (picker.value) picker.value.value = '' } } })
const cancel = (l) => { if (window.confirm(`Cancel the application of ${l.name}?`)) router.post(route('hr.leave.cancel', l.id), {}, { preserveScroll: true }) }
const look = { pending: 'bg-yellow-100 text-yellow-900', approved: 'bg-green-100 text-green-900', rejected: 'bg-red-100 text-red-900', cancelled: 'bg-slate-200 text-slate-700' }
const fmt = (v) => (v === null || v === undefined ? 'No limit' : v)
</script>

<template>
    <Shell title="Leave Application" subtitle="Working days are counted from the Academic Calendar: weekly off days, holidays and closures are left out.">
        <form v-if="canApply" class="mb-5 grid gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3 dark:border-slate-800 dark:bg-slate-900" @submit.prevent="save">
            <label><span class="field-label">Section</span><select v-model="kind" class="field"><option value="teacher">Teacher</option><option value="staff">Staff</option></select></label>
            <label><span class="field-label">{{ kind === 'teacher' ? 'Teacher' : 'Staff member' }} *</span><select v-model="form.employee_id" class="field" required><option value="" disabled>Choose</option><option v-for="p in people.filter((x) => x.kind === kind)" :key="p.id" :value="p.id">{{ p.name_en }} · {{ p.uid }}</option></select></label>
            <label><span class="field-label">Leave type *</span><select v-model="form.leave_type_id" class="field" :disabled="!person" required><option value="" disabled>Choose</option><option v-for="t in choices" :key="t.id" :value="t.id">{{ t.name_en }}{{ t.name_bn ? ` · ${t.name_bn}` : '' }}{{ t.is_paid ? '' : ' (unpaid)' }}</option></select></label>
            <label><span class="field-label">{{ form.half_day ? 'Date' : 'Start date' }} *</span><input v-model="form.starts_on" type="date" class="field" required></label>
            <label v-if="!form.half_day"><span class="field-label">End date *</span><input v-model="form.ends_on" type="date" class="field" :min="form.starts_on" required></label>
            <label class="flex items-end gap-2 pb-2 text-sm"><input v-model="form.half_day" type="checkbox"> Half day</label>
            <div v-if="preview" class="rounded-md border px-4 py-3 text-sm sm:col-span-2 lg:col-span-3" :class="preview.problem ? 'border-red-300 bg-red-50 text-red-900' : 'border-brand-200 bg-brand-50 text-brand-900'" role="status" aria-live="polite">
                <p class="flex flex-wrap gap-x-6 gap-y-1"><span><b>{{ preview.days ?? 0 }}</b> working day(s)</span>
                    <template v-if="preview.balance"><span>{{ preview.year }} balance: <b>{{ fmt(preview.balance.remaining) }}</b></span><span v-if="preview.balance.entitled !== null">entitled {{ preview.balance.entitled }}{{ preview.balance.carried ? ` + ${preview.balance.carried} carried` : '' }}</span><span>used {{ preview.balance.used }}</span><span v-if="preview.balance.pending">waiting {{ preview.balance.pending }}</span></template></p>
                <p v-if="preview.problem" class="mt-1 font-semibold">{{ preview.problem }}</p>
            </div>
            <label v-if="person?.kind === 'teacher'"><span class="field-label">Substitute teacher</span><select v-model="form.substitute_id" class="field"><option value="">None</option><option v-for="p in people.filter((x) => x.kind === 'teacher' && x.id !== form.employee_id)" :key="p.id" :value="p.id">{{ p.name_en }}</option></select></label>
            <label class="sm:col-span-2"><span class="field-label">Document{{ type?.needs_document ? ' *' : '' }} (PDF, JPG, PNG · 4 MB)</span><input ref="picker" type="file" accept=".pdf,.jpg,.jpeg,.png" class="field !h-auto py-1.5" :required="type?.needs_document" @change="form.document = $event.target.files[0] || null"></label>
            <label class="sm:col-span-2 lg:col-span-3"><span class="field-label">Reason *</span><textarea v-model="form.reason" rows="2" class="field" maxlength="1000" required /></label>
            <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-700 sm:col-span-2 lg:col-span-3">{{ e }}</p>
            <div class="sm:col-span-2 lg:col-span-3"><button type="submit" class="btn btn-primary" :disabled="form.processing || !!preview?.problem">{{ form.processing ? 'Saving…' : 'Submit application' }}</button></div>
        </form>

        <h2 class="mb-2 text-sm font-semibold">Applications</h2>
        <p v-if="!recent.data.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No application yet.</p>
        <div v-else class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[820px]"><thead><tr><th>Name</th><th>Leave type</th><th>Dates</th><th class="text-right">Days</th><th>Status</th><th>Entered by</th><th></th></tr></thead>
                <tbody><tr v-for="l in recent.data" :key="l.id">
                    <td><b>{{ l.name }}</b><span class="block text-xs text-slate-500">{{ l.uid }}</span></td><td>{{ l.type }}<span v-if="l.half_day" class="text-xs"> (half day)</span><span class="block max-w-[18rem] truncate text-xs text-slate-500">{{ l.reason }}</span></td>
                    <td class="whitespace-nowrap">{{ l.starts_on }}<template v-if="l.ends_on !== l.starts_on"> – {{ l.ends_on }}</template></td><td class="text-right">{{ l.days }}</td>
                    <td><span class="badge capitalize" :class="look[l.status]">{{ l.status }}</span></td><td>{{ l.applied_by }}<span class="block text-xs text-slate-500">{{ l.applied_on }}</span></td>
                    <td class="whitespace-nowrap"><a v-if="l.document" class="mr-3 font-medium text-brand-700 hover:underline" :href="route('hr.leave.document', l.id)">Document</a><button v-if="l.status === 'pending'" type="button" class="text-red-700 hover:underline" @click="cancel(l)">Cancel</button></td>
                </tr></tbody></table>
        </div>
        <nav v-if="recent.last_page > 1" class="mt-3 flex items-center gap-3 text-sm" aria-label="Pages"><Link v-if="recent.prev_page_url" :href="recent.prev_page_url" class="btn">‹ Previous</Link><span>Page {{ recent.current_page }} of {{ recent.last_page }}</span><Link v-if="recent.next_page_url" :href="recent.next_page_url" class="btn">Next ›</Link></nav>
    </Shell>
</template>
