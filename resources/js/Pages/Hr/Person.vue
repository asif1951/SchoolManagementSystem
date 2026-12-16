<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({ kind: String, person: Object, documents: Array, trainings: Array, leftStatuses: Object, can: Object, login: Object, workload: Object, roles: Array, owing: Object })
const teachers = computed(() => props.kind === 'teachers')
const active = computed(() => props.person.status === 'active')
const rows = (list) => list.filter(([, v]) => v !== null && v !== '' && v !== undefined)
const blocks = computed(() => {
    const p = props.person
    return [
        ['Personal', [['Father', p.father_name], ['Mother', p.mother_name], ['Date of birth', p.date_of_birth], ['Gender', p.gender], ['Religion', p.religion], ['Blood group', p.blood_group], ['NID', p.nid], ['Mobile', p.phone], ['WhatsApp', p.whatsapp], ['Email', p.email], ['Present address', p.present_address], ['Permanent address', p.permanent_address]]],
        ['Job', [['Designation', p.designation], ...(teachers.value ? [['Subject', p.subject]] : []), ['Joining date', p.joining_date], ['MPO / index no', p.mpo_index], ['Experience', p.experience]]],
        ...(props.can.salary ? [['Salary and bank', [['Pay grade', p.pay_grade], ['Basic salary', p.basic_salary], ['MPO amount', p.mpo_amount], ['School allowance', p.school_allowance], ['Bank', p.bank_name], ['Branch', p.bank_branch], ['Account name', p.bank_account_name], ['Account number', p.bank_account_no]]]] : []),
    ]
})
const leaving = ref(false)
const move = useForm({ status: 'retired', left_on: new Date().toISOString().slice(0, 10), leaving_reason: '', login: true })
const holds = computed(() => !!props.workload && (props.workload.class_teacher.length + props.workload.subjects.length + props.workload.periods > 0))
const account = useForm({ email: props.person.email ?? '', password: '', role: props.kind === 'teachers' ? 'teacher' : '' })
const giveLogin = () => account.post(route('hr.people.login', [props.kind, props.person.id]), { preserveScroll: true, onSuccess: () => account.reset('password') })
const leave = () => move.post(route('hr.people.status', [props.kind, props.person.id]), { preserveScroll: true, onSuccess: () => { leaving.value = false } })
const rejoin = () => { if (window.confirm(`Move ${props.person.name_en} back to the current list${props.login ? ' and switch the login on again' : ''}?`)) router.post(route('hr.people.status', [props.kind, props.person.id]), { status: 'active', login: !!props.login }, { preserveScroll: true }) }
const doc = useForm({ title: '', file: null })
const picker = ref(null)
const upload = () => doc.post(route('hr.people.documents.store', [props.kind, props.person.id]), { preserveScroll: true, forceFormData: true, onSuccess: () => { doc.reset(); picker.value.value = '' } })
const removeDoc = (d) => { if (window.confirm(`Remove "${d.title}"?`)) router.delete(route('hr.people.documents.destroy', [props.kind, props.person.id, d.id]), { preserveScroll: true }) }
</script>

<template>
    <Shell :title="person.name_en" :subtitle="[person.name_bn, person.designation, `ID ${person.uid}`].filter(Boolean).join(' · ')">
        <template #actions>
            <Link :href="route(active ? 'hr.people.current' : 'hr.people.old', kind)" class="btn">‹ List</Link>
            <template v-if="can.manage">
                <Link :href="route('hr.people.edit', [kind, person.id])" class="btn btn-primary">Edit</Link>
                <button v-if="active" type="button" class="btn btn-danger" @click="leaving = !leaving">Mark as left</button>
                <button v-else type="button" class="btn" @click="rejoin">Move to current</button>
            </template>
        </template>
        <p v-if="!active" class="mb-3 rounded-md border border-orange-300 bg-orange-50 px-4 py-2.5 text-sm text-orange-950"><b>{{ leftStatuses[person.status] }}</b> on {{ person.left_on }}. {{ person.leaving_reason }}</p>
        <p v-if="owing && !active" class="mb-3 rounded-md border border-orange-300 bg-orange-50 px-4 py-2.5 text-sm text-orange-950">Final settlement: advances and loans outstanding <b>৳ {{ owing.loan }}</b>, salary not yet paid <b>৳ {{ owing.salary }}</b>.
            <Link :href="route('pay.settlement', { employee: person.id })" class="font-semibold underline">Open the settlement</Link></p>
        <form v-if="leaving && active" class="mb-3 grid gap-3 rounded-lg border-2 border-red-300 bg-white p-4 sm:grid-cols-3 dark:bg-slate-900" @submit.prevent="leave">
            <label><span class="field-label">Left as</span><select v-model="move.status" class="field"><option v-for="(label, k) in leftStatuses" :key="k" :value="k">{{ label }}</option></select></label>
            <label><span class="field-label">Leaving date</span><input v-model="move.left_on" type="date" class="field" required></label>
            <label class="sm:col-span-3"><span class="field-label">Reason</span><textarea v-model="move.leaving_reason" rows="2" class="field" maxlength="500" required /></label>
            <p v-if="owing && Number(owing.loan) > 0" class="text-sm font-semibold text-red-700 sm:col-span-3">Advance or loan not repaid: ৳ {{ owing.loan }}. It will show in the final settlement.</p>
            <div v-if="holds" class="rounded-md border border-orange-300 bg-orange-50 px-3 py-2 text-sm text-orange-950 sm:col-span-3">
                <p class="font-semibold">This will be handed back; give it to someone else afterwards.</p>
                <p v-if="workload.class_teacher.length"><b>Class teacher:</b> {{ workload.class_teacher.join(', ') }}</p>
                <p v-if="workload.subjects.length"><b>Subjects:</b> {{ workload.subjects.join(' · ') }}</p>
                <p v-if="workload.periods"><b>Routine periods:</b> {{ workload.periods }} (another teacher of the subject takes them where free)</p>
            </div>
            <label v-if="login" class="flex items-center gap-2 text-sm sm:col-span-3"><input v-model="move.login" type="checkbox"> Switch off the login ({{ login.email }})</label>
            <p v-for="(e, k) in move.errors" :key="k" class="text-sm text-red-700 sm:col-span-3">{{ e }}</p>
            <div class="flex gap-2 sm:col-span-3"><button type="submit" class="btn btn-primary" :disabled="move.processing">Move to old list</button><button type="button" class="btn" @click="leaving = false">Cancel</button></div>
        </form>

        <p v-if="person.incomplete" class="mb-3 rounded-md border border-yellow-300 bg-yellow-50 px-4 py-2.5 text-sm text-yellow-950"><b>Incomplete record.</b> Add the gender, mobile, designation and joining date (Edit). Leave cannot be applied until then.</p>
        <section class="mb-4 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-1 font-semibold">Login</h2>
            <p v-if="login">{{ login.email }} · role {{ login.role }} <span class="badge ml-1" :class="login.status === 'active' ? 'bg-green-100 text-green-900' : 'bg-slate-200 text-slate-700'">{{ login.status }}</span></p>
            <template v-else-if="can.accounts && active">
                <p class="mb-2 text-slate-500">No login yet. Give an email and password to make one, or the email of an existing account to link it.</p>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="giveLogin">
                    <label><span class="field-label">Email</span><input v-model="account.email" type="email" class="field !w-64" required></label>
                    <label><span class="field-label">Password (new account)</span><input v-model="account.password" type="password" minlength="8" class="field" autocomplete="new-password"></label>
                    <label><span class="field-label">Role</span><select v-model="account.role" class="field" required><option value="" disabled>Choose</option><option v-for="r in roles" :key="r.slug" :value="r.slug">{{ r.name }}</option></select></label>
                    <button type="submit" class="btn btn-primary" :disabled="account.processing">Create or link</button>
                </form>
                <p v-for="(e, k) in account.errors" :key="k" class="mt-1 text-red-700">{{ e }}</p>
            </template>
            <p v-else class="text-slate-500">No login.</p>
        </section>

        <div class="grid gap-4 lg:grid-cols-[14rem_1fr]">
            <aside class="self-start rounded-lg border border-slate-200 bg-white p-4 text-center dark:border-slate-800 dark:bg-slate-900">
                <img v-if="person.photo" :src="`/storage/${person.photo}`" :alt="person.name_en" class="mx-auto h-32 w-32 rounded-lg object-cover"><div v-else class="mx-auto flex h-32 w-32 items-center justify-center rounded-lg bg-brand-100 text-4xl font-semibold text-brand-800">{{ person.name_en.charAt(0) }}</div>
                <span class="badge mt-3" :class="active ? 'bg-green-100 text-green-900' : 'bg-orange-100 text-orange-900'">{{ active ? 'Current' : leftStatuses[person.status] }}</span>
                <p v-if="can.manage && person.has_signature" class="mt-3 text-sm"><a class="font-medium text-brand-700 hover:underline" :href="route('hr.people.signature', [kind, person.id])">⇩ Signature</a></p>
            </aside>
            <div class="min-w-0 space-y-4">
                <section v-for="[head, list] in blocks" :key="head" class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="mb-2 text-sm font-semibold">{{ head }}</h2>
                    <p v-if="!rows(list).length" class="text-sm text-slate-500">Nothing recorded.</p>
                    <dl v-else class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3"><div v-for="[k, v] in rows(list)" :key="k"><dt class="text-xs text-slate-500">{{ k }}</dt><dd class="break-words font-medium">{{ v }}</dd></div></dl>
                </section>
                <section class="overflow-x-auto rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="mb-2 text-sm font-semibold">Educational qualifications</h2>
                    <p v-if="!person.education?.length" class="text-sm text-slate-500">Nothing recorded.</p>
                    <table v-else class="data-table"><thead><tr><th>Degree</th><th>Institution</th><th>Board / university</th><th>Year</th><th>Result</th></tr></thead><tbody><tr v-for="(e, i) in person.education" :key="i"><td>{{ e.degree }}</td><td>{{ e.institution }}</td><td>{{ e.board }}</td><td>{{ e.year }}</td><td>{{ e.result }}</td></tr></tbody></table>
                </section>
                <section class="overflow-x-auto rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                    <div class="mb-2 flex items-center justify-between"><h2 class="text-sm font-semibold">Training ({{ trainings.length }})</h2><Link v-if="can.manage" :href="route('hr.training', { kind, person: person.id })" class="text-sm font-medium text-brand-700 hover:underline">+ Add training</Link></div>
                    <p v-if="!trainings.length" class="text-sm text-slate-500">No training recorded.</p>
                    <table v-else class="data-table"><thead><tr><th>Training</th><th>Organizer</th><th>Dates</th><th>Duration</th><th>Venue</th><th>Certificate</th></tr></thead>
                        <tbody><tr v-for="t in trainings" :key="t.id"><td>{{ t.name }}<span v-if="t.is_master_trainer" class="badge ml-1 bg-brand-100 text-brand-900">Master trainer</span></td><td>{{ t.organizer }}</td><td class="whitespace-nowrap">{{ t.starts_on }} – {{ t.ends_on }}</td><td>{{ t.duration }}</td><td>{{ t.venue }}</td>
                            <td><a v-if="can.manage && t.certificate_name" class="font-medium text-brand-700 hover:underline" :href="route('hr.training.certificate', [kind, t.id])">Download</a><span v-else>{{ t.certificate_name ? 'On file' : '—' }}</span></td></tr></tbody></table>
                </section>
                <section v-if="can.manage" class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="mb-2 text-sm font-semibold">Documents ({{ documents.length }})</h2>
                    <ul><li v-for="d in documents" :key="d.id" class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 py-1.5 dark:border-slate-800"><span><b>{{ d.title }}</b> <span class="text-slate-500">{{ d.file_name }} · {{ d.added }}</span></span><span class="flex gap-3"><a class="font-medium text-brand-700 hover:underline" :href="route('hr.people.documents.show', [kind, person.id, d.id])">Download</a><button type="button" class="text-red-700 hover:underline" @click="removeDoc(d)">Remove</button></span></li></ul>
                    <form class="mt-3 flex flex-wrap items-end gap-2" @submit.prevent="upload">
                        <label><span class="field-label">Title</span><input v-model="doc.title" class="field" maxlength="150" required placeholder="NID, certificate, appointment letter…"></label>
                        <label><span class="field-label">File (PDF, JPG, PNG · 4 MB)</span><input ref="picker" type="file" accept=".pdf,.jpg,.jpeg,.png" class="field !h-auto py-1.5" required @change="doc.file = $event.target.files[0] || null"></label>
                        <button type="submit" class="btn btn-primary" :disabled="doc.processing || !doc.file">Upload</button>
                    </form>
                    <p v-for="(e, k) in doc.errors" :key="k" class="mt-1 text-red-700">{{ e }}</p>
                </section>
            </div>
        </div>
    </Shell>
</template>
