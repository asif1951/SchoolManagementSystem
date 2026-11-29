<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import CommitteeForm from '@/Components/Hr/CommitteeForm.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, reactive, ref } from 'vue'

const props = defineProps({ committee: Object, members: Array, meetings: Array, types: Array, positions: Array, categories: Array, teachers: Array, canManage: Boolean })
const editing = ref(false)
const tab = ref('members')
const look = { active: 'bg-green-100 text-green-900', expired: 'bg-orange-100 text-orange-900', dissolved: 'bg-slate-200 text-slate-700' }
const remove = () => { if (window.confirm('Delete this committee?')) router.delete(route('hr.committees.destroy', props.committee.id)) }

// ---- members
const emptyMember = () => ({ employee_id: '', name: '', phone: '', nid: '', address: '', position_id: '', category_id: '', left_on: '', photo: null })
const member = useForm(emptyMember())
const memberId = ref(null)
const memberOpen = ref(false)
const linkable = computed(() => props.categories.find((c) => c.id === member.category_id)?.links_teacher)
const openMember = (m = null) => { memberId.value = m?.id ?? null; Object.assign(member, emptyMember(), m ? { employee_id: m.employee_id ?? '', name: m.name, phone: m.phone ?? '', nid: m.nid ?? '', address: m.address ?? '', position_id: m.position_id, category_id: m.category_id, left_on: m.left_on ?? '' } : {}); member.clearErrors(); memberOpen.value = true }
const pickTeacher = () => { const t = props.teachers.find((x) => x.id === member.employee_id); if (t) Object.assign(member, { name: t.name_en, phone: t.phone ?? '', nid: t.nid ?? '', address: t.present_address ?? '' }) }
const saveMember = () => member.transform((d) => ({ ...d, employee_id: linkable.value ? d.employee_id || null : null, left_on: d.left_on || null, ...(memberId.value ? { _method: 'put' } : {}) }))
    .post(memberId.value ? route('hr.committees.members.update', [props.committee.id, memberId.value]) : route('hr.committees.members.store', props.committee.id), { forceFormData: true, preserveScroll: true, preserveState: true, onSuccess: () => { memberOpen.value = false } })
const removeMember = (m) => { if (window.confirm(`Remove ${m.name}?`)) router.delete(route('hr.committees.members.destroy', [props.committee.id, m.id]), { preserveScroll: true, preserveState: true }) }
const photoOf = (m) => m.photo || props.teachers.find((t) => t.id === m.employee_id)?.photo

// ---- meetings
const meeting = useForm({ held_on: '', agenda: '', minutes: '', resolutions: '', document: null, attendance: {} })
const meetingId = ref(null)
const meetingOpen = ref(false)
const attendees = computed(() => props.members.filter((m) => !m.left_on || m.left_on >= meeting.held_on || m.id in meeting.attendance))
const openMeeting = (x = null) => {
    meetingId.value = x?.id ?? null
    const attendance = x ? { ...x.attendance } : Object.fromEntries(props.members.filter((m) => !m.left_on).map((m) => [m.id, true]))
    Object.assign(meeting, { held_on: x?.held_on ?? new Date().toISOString().slice(0, 10), agenda: x?.agenda ?? '', minutes: x?.minutes ?? '', resolutions: x?.resolutions ?? '', document: null, attendance })
    meeting.clearErrors(); meetingOpen.value = true
}
const saveMeeting = () => meeting.transform((d) => ({ ...d, attendance: Object.fromEntries(attendees.value.map((m) => [m.id, d.attendance[m.id] ? 1 : 0])), ...(meetingId.value ? { _method: 'put' } : {}) }))
    .post(meetingId.value ? route('hr.committees.meetings.update', [props.committee.id, meetingId.value]) : route('hr.committees.meetings.store', props.committee.id), { forceFormData: true, preserveScroll: true, preserveState: true, onSuccess: () => { meetingOpen.value = false } })
const opened = reactive({})
const present = (x) => `${Object.values(x.attendance).filter(Boolean).length}/${Object.keys(x.attendance).length}`
const nameOf = (id) => props.members.find((m) => m.id === Number(id))?.name
</script>

<template>
    <Shell :title="committee.type" :subtitle="`Term ${committee.term_starts_on} – ${committee.term_ends_on}`">
        <template #actions>
            <Link :href="route('hr.committees')" class="btn">‹ Committees</Link>
            <template v-if="canManage"><button type="button" class="btn btn-primary" @click="editing = !editing">Edit</button><button v-if="!members.length && !meetings.length" type="button" class="btn btn-danger" @click="remove">Delete</button></template>
        </template>
        <CommitteeForm v-if="editing" :types="types" :committee="committee" class="mb-4" @close="editing = false" />
        <section class="mb-4 flex flex-wrap items-center gap-x-6 gap-y-2 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <span class="badge capitalize" :class="look[committee.state]">{{ committee.state }}</span>
            <span><span class="text-slate-500">Formed:</span> {{ committee.formed_on }}</span>
            <span v-if="committee.state === 'active'"><span class="text-slate-500">Days left:</span> {{ committee.days_left }}</span>
            <span v-if="committee.dissolved_on"><span class="text-slate-500">Dissolved:</span> {{ committee.dissolved_on }}</span>
            <span><span class="text-slate-500">Approval memo:</span> {{ committee.memo_no || '—' }}</span>
            <a v-if="committee.document" class="font-medium text-brand-700 hover:underline" :href="route('hr.committees.approval', committee.id)">⇩ {{ committee.document }}</a>
            <span v-if="committee.note" class="w-full text-slate-600">{{ committee.note }}</span>
        </section>

        <nav class="mb-3 flex gap-1 rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900" role="tablist">
            <button v-for="[k, label] in [['members', `Members (${members.filter((m) => !m.left_on).length})`], ['meetings', `Meetings (${meetings.length})`]]" :key="k" type="button" role="tab" :aria-selected="tab === k" class="rounded-md px-3 py-2 text-sm font-semibold" :class="tab === k ? 'bg-brand-700 text-white' : 'hover:bg-slate-100 dark:hover:bg-slate-800'" @click="tab = k">{{ label }}</button>
        </nav>

        <section v-show="tab === 'members'">
            <button v-if="canManage" type="button" class="btn btn-primary mb-3" @click="openMember()">+ Add member</button>
            <form v-if="memberOpen" class="mb-3 grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3 dark:bg-slate-900" @submit.prevent="saveMember">
                <label><span class="field-label">Category *</span><select v-model="member.category_id" class="field" required><option value="" disabled>Choose</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
                <label><span class="field-label">Position *</span><select v-model="member.position_id" class="field" required><option value="" disabled>Choose</option><option v-for="p in positions" :key="p.id" :value="p.id">{{ p.name }}</option></select></label>
                <label v-if="linkable"><span class="field-label">Teacher record</span><select v-model="member.employee_id" class="field" @change="pickTeacher"><option value="">Not linked</option><option v-for="t in teachers" :key="t.id" :value="t.id">{{ t.name_en }} · {{ t.uid }}</option></select></label>
                <label><span class="field-label">Name *</span><input v-model="member.name" class="field" maxlength="150" :required="!member.employee_id"></label>
                <label><span class="field-label">Mobile</span><input v-model="member.phone" class="field" maxlength="20" inputmode="tel"></label>
                <label><span class="field-label">NID</span><input v-model="member.nid" class="field" maxlength="20" inputmode="numeric"></label>
                <label class="sm:col-span-2"><span class="field-label">Address</span><input v-model="member.address" class="field" maxlength="500"></label>
                <label><span class="field-label">Photo</span><input type="file" accept=".jpg,.jpeg,.png,.webp" class="field !h-auto py-1.5" @change="member.photo = $event.target.files[0] || null"></label>
                <label v-if="memberId"><span class="field-label">Left the committee on</span><input v-model="member.left_on" type="date" class="field"></label>
                <p v-for="(e, k) in member.errors" :key="k" class="text-sm text-red-700 sm:col-span-2 lg:col-span-3">{{ e }}</p>
                <div class="flex gap-2 sm:col-span-2 lg:col-span-3"><button type="submit" class="btn btn-primary" :disabled="member.processing">Save member</button><button type="button" class="btn" @click="memberOpen = false">Cancel</button></div>
            </form>
            <p v-if="!members.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No member yet.</p>
            <div v-else class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <table class="data-table min-w-[760px]"><thead><tr><th>Name</th><th>Position</th><th>Category</th><th>Mobile</th><th>NID</th><th>Address</th><th v-if="canManage">Actions</th></tr></thead>
                    <tbody><tr v-for="m in members" :key="m.id" :class="m.left_on && 'opacity-60'">
                        <td><span class="flex items-center gap-2"><img v-if="photoOf(m)" :src="`/storage/${photoOf(m)}`" alt="" class="h-9 w-9 rounded-full object-cover"><span v-else class="flex h-9 w-9 items-center justify-center rounded-full bg-brand-100 text-sm font-semibold text-brand-800">{{ m.name.charAt(0) }}</span>
                            <span><b>{{ m.name }}</b><Link v-if="m.employee_id" :href="route('hr.people.show', ['teachers', m.employee_id])" class="block text-xs text-brand-700 hover:underline">Teacher record</Link><span v-if="m.left_on" class="block text-xs">Left {{ m.left_on }}</span></span></span></td>
                        <td>{{ m.position }}</td><td>{{ m.category }}</td><td>{{ m.phone || '—' }}</td><td>{{ m.nid || '—' }}</td><td class="max-w-[14rem]">{{ m.address }}</td>
                        <td v-if="canManage" class="whitespace-nowrap"><button type="button" class="mr-3 font-medium text-brand-700 hover:underline" @click="openMember(m)">Edit</button><button type="button" class="text-red-700 hover:underline" @click="removeMember(m)">Remove</button></td>
                    </tr></tbody></table>
            </div>
        </section>

        <section v-show="tab === 'meetings'">
            <button v-if="canManage" type="button" class="btn btn-primary mb-3" @click="openMeeting()">+ New meeting</button>
            <form v-if="meetingOpen" class="mb-3 grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-4 dark:bg-slate-900" @submit.prevent="saveMeeting">
                <div class="grid gap-3 sm:grid-cols-2"><label><span class="field-label">Date *</span><input v-model="meeting.held_on" type="date" class="field" :min="committee.formed_on" required></label>
                    <label><span class="field-label">Minutes document (PDF, JPG, PNG)</span><input type="file" accept=".pdf,.jpg,.jpeg,.png" class="field !h-auto py-1.5" @change="meeting.document = $event.target.files[0] || null"></label></div>
                <label><span class="field-label">Agenda *</span><textarea v-model="meeting.agenda" rows="3" class="field" maxlength="5000" required /></label>
                <fieldset><legend class="field-label">Attendance ({{ attendees.filter((m) => meeting.attendance[m.id]).length }} of {{ attendees.length }} present)</legend>
                    <p v-if="!attendees.length" class="text-sm text-slate-500">Add members first.</p>
                    <div class="grid gap-1 sm:grid-cols-2 lg:grid-cols-3"><label v-for="m in attendees" :key="m.id" class="flex items-center gap-2 rounded-md border border-slate-200 px-2 py-1.5 text-sm dark:border-slate-700"><input v-model="meeting.attendance[m.id]" type="checkbox"><span class="min-w-0 truncate">{{ m.name }} <span class="text-slate-500">· {{ m.position }}</span></span></label></div></fieldset>
                <label><span class="field-label">Minutes</span><textarea v-model="meeting.minutes" rows="5" class="field" maxlength="30000" /></label>
                <label><span class="field-label">Resolutions</span><textarea v-model="meeting.resolutions" rows="4" class="field" maxlength="30000" /></label>
                <p v-for="(e, k) in meeting.errors" :key="k" class="text-sm text-red-700">{{ e }}</p>
                <div class="flex gap-2"><button type="submit" class="btn btn-primary" :disabled="meeting.processing">Save meeting</button><button type="button" class="btn" @click="meetingOpen = false">Cancel</button></div>
            </form>
            <p v-if="!meetings.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No meeting recorded.</p>
            <article v-for="x in meetings" :key="x.id" class="mb-2 rounded-lg border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-center gap-3"><button type="button" class="font-semibold" :aria-expanded="!!opened[x.id]" @click="opened[x.id] = !opened[x.id]">{{ opened[x.id] ? '▾' : '▸' }} {{ x.held_on }}</button><span class="min-w-0 flex-1 truncate">{{ x.agenda }}</span><span class="text-slate-500">Present {{ present(x) }}</span>
                    <a v-if="x.document" class="font-medium text-brand-700 hover:underline" :href="route('hr.committees.meetings.document', [committee.id, x.id])">⇩ Document</a><button v-if="canManage" type="button" class="font-medium text-brand-700 hover:underline" @click="openMeeting(x)">Edit</button></div>
                <dl v-if="opened[x.id]" class="mt-2 space-y-2 border-t border-slate-100 pt-2 dark:border-slate-800">
                    <div><dt class="text-xs text-slate-500">Agenda</dt><dd class="whitespace-pre-wrap">{{ x.agenda }}</dd></div>
                    <div v-if="x.minutes"><dt class="text-xs text-slate-500">Minutes</dt><dd class="whitespace-pre-wrap">{{ x.minutes }}</dd></div>
                    <div v-if="x.resolutions"><dt class="text-xs text-slate-500">Resolutions</dt><dd class="whitespace-pre-wrap">{{ x.resolutions }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Attendance</dt><dd><span v-for="(here, id) in x.attendance" :key="id" class="badge mr-1 mb-1" :class="here ? 'bg-green-100 text-green-900' : 'bg-red-100 text-red-900'">{{ here ? '✓' : '✗' }} {{ nameOf(id) }}</span></dd></div>
                </dl>
            </article>
        </section>
    </Shell>
</template>
