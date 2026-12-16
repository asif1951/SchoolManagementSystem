<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref } from 'vue'

const props = defineProps({ kind: String, person: Object, designations: Array, subjects: Array, canSalary: Boolean })
const teachers = computed(() => props.kind === 'teachers')
const p = props.person ?? {}
const money = ['pay_grade', 'basic_salary', 'mpo_amount', 'school_allowance', 'bank_name', 'bank_branch', 'bank_account_name', 'bank_account_no']
const text = ['name_en', 'name_bn', 'father_name', 'mother_name', 'date_of_birth', 'religion', 'blood_group', 'nid', 'phone', 'email', 'present_address', 'permanent_address', 'joining_date', 'mpo_index']
const preview = ref(null)
const forget = () => preview.value && URL.revokeObjectURL(preview.value)
const pickPhoto = (event) => {
    forget()
    form.photo = event.target.files[0] || null
    preview.value = form.photo ? URL.createObjectURL(form.photo) : null
}
onBeforeUnmount(forget)
const form = useForm({
    experience: p.experience ?? '', whatsapp: p.whatsapp ?? '', onWhatsapp: props.person ? !!p.whatsapp && p.whatsapp === p.phone : true,
    ...Object.fromEntries([...text, ...(props.canSalary ? money : [])].map((k) => [k, p[k] ?? ''])),
    gender: p.gender ?? '', designation_name: props.designations.find((d) => d.id === p.designation_id)?.name ?? '', ...(props.kind === 'teachers' ? { subject_id: p.subject_id ?? '' } : {}),
    education: (p.education ?? []).map((e) => ({ ...e })), photo: null, signature: null,
    show_on_website: props.person ? !!p.show_on_website : true, website_order: p.website_order ?? 0, bio: p.bio ?? '',
})
// the designation is an ordinary text field; the list under it only suggests
const suggesting = ref(false)
const typing = ref(false)
const at = ref(-1)
const suggestions = computed(() => {
    const q = typing.value ? form.designation_name.trim().toLowerCase() : ''
    return props.designations.filter((d) => !q || d.name.toLowerCase().includes(q))
})
const openList = () => { suggesting.value = true; typing.value = false; at.value = -1 }
const typed = () => { suggesting.value = true; typing.value = true; at.value = -1 }
const choose = (d) => { form.designation_name = d.name; suggesting.value = false }
const move = (by) => {
    suggesting.value = true
    const n = suggestions.value.length
    if (n) at.value = (at.value + by + n) % n
}
const enter = (event) => {
    if (suggesting.value && suggestions.value[at.value]) { event.preventDefault(); choose(suggestions.value[at.value]) }
}
const same = () => { form.permanent_address = form.present_address }
const save = () => {
    // files need a POST; the method field makes it an update
    form.transform(({ onWhatsapp, ...d }) => ({ ...d, whatsapp: onWhatsapp ? d.phone : d.whatsapp, show_on_website: d.show_on_website ? 1 : 0, ...(props.person ? { _method: 'put' } : {}) }))
        .post(props.person ? route('hr.people.update', [props.kind, props.person.id]) : route('hr.people.store', props.kind), { forceFormData: true, preserveScroll: true })
}
</script>

<template>
    <Shell :title="person ? `Edit: ${person.name_en}` : teachers ? 'Teacher Entry' : 'Staff Entry'" :subtitle="person ? `ID ${person.uid}` : 'Fields marked * are required. An ID is given automatically.'">
        <form class="space-y-4" @submit.prevent="save">
            <fieldset class="grid gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-3 dark:border-slate-800 dark:bg-slate-900">
                <legend class="px-1 text-sm font-semibold">Personal</legend>
                <label><span class="field-label">Name (English) *</span><input v-model="form.name_en" class="field" maxlength="150" required></label>
                <label><span class="field-label">নাম (বাংলা)</span><input v-model="form.name_bn" class="field" maxlength="150" lang="bn"></label>
                <label><span class="field-label">Date of birth</span><input v-model="form.date_of_birth" type="date" class="field"></label>
                <label><span class="field-label">Father's name</span><input v-model="form.father_name" class="field" maxlength="150"></label>
                <label><span class="field-label">Mother's name</span><input v-model="form.mother_name" class="field" maxlength="150"></label>
                <label><span class="field-label">Gender *</span><select v-model="form.gender" class="field" required><option value="" disabled>Choose</option><option>Male</option><option>Female</option><option>Other</option></select></label>
                <label><span class="field-label">Religion</span><input v-model="form.religion" class="field" maxlength="40" list="religions"><datalist id="religions"><option>Islam</option><option>Hinduism</option><option>Buddhism</option><option>Christianity</option></datalist></label>
                <label><span class="field-label">Blood group</span><select v-model="form.blood_group" class="field"><option value="">Not known</option><option v-for="b in ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']" :key="b">{{ b }}</option></select><span v-if="form.errors.blood_group" class="text-xs text-red-600">{{ form.errors.blood_group }}</span></label>
                <label><span class="field-label">NID number</span><input v-model="form.nid" class="field" inputmode="numeric" maxlength="20" placeholder="10, 13 or 17 digits"></label>
                <label><span class="field-label">Mobile *</span><input v-model="form.phone" class="field" inputmode="tel" maxlength="20" required placeholder="01XXXXXXXXX"></label>
                <div>
                    <label class="flex items-center gap-2 text-sm sm:pt-6"><input v-model="form.onWhatsapp" type="checkbox" class="rounded"> This mobile number is on WhatsApp</label>
                    <label v-if="!form.onWhatsapp" class="mt-2 block"><span class="field-label">WhatsApp number</span><input v-model="form.whatsapp" class="field" inputmode="tel" maxlength="20" placeholder="01XXXXXXXXX (leave empty if none)"></label>
                </div>
                <label><span class="field-label">Email</span><input v-model="form.email" type="email" class="field" maxlength="150"></label>
                <label class="sm:col-span-2 lg:col-span-3"><span class="field-label">Present address</span><textarea v-model="form.present_address" rows="2" class="field" maxlength="500" /></label>
                <label class="sm:col-span-2 lg:col-span-3"><span class="field-label flex justify-between">Permanent address <button type="button" class="text-brand-700 hover:underline" @click="same">Same as present</button></span><textarea v-model="form.permanent_address" rows="2" class="field" maxlength="500" /></label>
                <label><span class="field-label">Photo {{ person?.photo ? '(choose to replace)' : '' }}</span>
                    <span class="flex items-center gap-3">
                        <img v-if="preview || person?.photo" :src="preview || `/storage/${person.photo}`" alt="Photo" class="h-20 w-20 max-w-none shrink-0 rounded-xl border border-slate-200 object-cover dark:border-slate-700">
                        <span v-else class="flex h-20 w-20 shrink-0 items-center justify-center rounded-xl bg-brand-100 text-2xl">📷</span>
                        <input type="file" accept=".jpg,.jpeg,.png,.webp" class="field !h-auto min-w-0 py-1.5" @change="pickPhoto">
                    </span></label>
                <label><span class="field-label">Signature {{ person?.has_signature ? '(choose to replace)' : '' }}</span><input type="file" accept=".jpg,.jpeg,.png,.webp" class="field !h-auto py-1.5" @change="form.signature = $event.target.files[0] || null"></label>
            </fieldset>
            <fieldset class="grid gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4 dark:border-slate-800 dark:bg-slate-900">
                <legend class="px-1 text-sm font-semibold">Job</legend>
                <div class="relative">
                    <label class="block"><span class="field-label">Designation *</span>
                        <input v-model="form.designation_name" class="field" maxlength="120" required autocomplete="off" role="combobox" aria-autocomplete="list" :aria-expanded="suggesting && suggestions.length > 0" placeholder="Type or choose from the list"
                               @focus="openList" @click="openList" @input="typed" @blur="suggesting = false" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter="enter" @keydown.esc="suggesting = false"></label>
                    <ul v-if="suggesting && suggestions.length" role="listbox" class="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white py-1 text-sm shadow-lg dark:border-slate-700 dark:bg-slate-900">
                        <li v-for="(d, i) in suggestions" :key="d.id" role="option" :aria-selected="i === at" class="cursor-pointer px-3 py-2 hover:bg-brand-50 dark:hover:bg-slate-800" :class="i === at ? 'bg-brand-50 dark:bg-slate-800' : ''" @mousedown.prevent="choose(d)">{{ d.name }}</li>
                    </ul>
                </div>
                <label v-if="teachers"><span class="field-label">Subject</span><select v-model="form.subject_id" class="field"><option value="">None</option><option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
                <label><span class="field-label">Joining date *</span><input v-model="form.joining_date" type="date" class="field" required></label>
                <label><span class="field-label">MPO / index number</span><input v-model="form.mpo_index" class="field" maxlength="30"></label>
            </fieldset>
            <fieldset class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <legend class="px-1 text-sm font-semibold">Educational qualifications</legend>
                <div v-for="(e, i) in form.education" :key="i" class="mb-2 grid gap-2 sm:grid-cols-[1.2fr_1.5fr_1fr_6rem_6rem_auto]">
                    <input v-model="e.degree" class="field" placeholder="Degree *" maxlength="100" required aria-label="Degree"><input v-model="e.institution" class="field" placeholder="Institution" maxlength="150" aria-label="Institution"><input v-model="e.board" class="field" placeholder="Board / university" maxlength="100" aria-label="Board or university">
                    <input v-model="e.year" type="number" class="field" placeholder="Year" aria-label="Passing year"><input v-model="e.result" class="field" placeholder="Result" maxlength="50" aria-label="Result"><button type="button" class="btn btn-danger" aria-label="Remove" @click="form.education.splice(i, 1)">×</button>
                </div>
                <button v-if="form.education.length < 12" type="button" class="btn" @click="form.education.push({ degree: '', institution: '', board: '', year: '', result: '' })">+ Add qualification</button>
                <label class="mt-4 block"><span class="field-label">Experience</span><textarea v-model="form.experience" rows="2" class="field" maxlength="500" placeholder="e.g. 8 years of teaching Mathematics at ..." /></label>
            </fieldset>
            <fieldset v-if="canSalary" class="grid gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4 dark:border-slate-800 dark:bg-slate-900">
                <legend class="px-1 text-sm font-semibold">Salary and bank account</legend>
                <label><span class="field-label">Pay grade / scale</span><input v-model="form.pay_grade" class="field" maxlength="30"></label>
                <label><span class="field-label">Basic salary (৳)</span><input v-model="form.basic_salary" type="number" min="0" step="0.01" class="field"></label>
                <label><span class="field-label">MPO amount (৳)</span><input v-model="form.mpo_amount" type="number" min="0" step="0.01" class="field"></label>
                <label><span class="field-label">School allowance (৳)</span><input v-model="form.school_allowance" type="number" min="0" step="0.01" class="field"></label>
                <label><span class="field-label">Bank</span><input v-model="form.bank_name" class="field" maxlength="100"></label>
                <label><span class="field-label">Branch</span><input v-model="form.bank_branch" class="field" maxlength="100"></label>
                <label><span class="field-label">Account name</span><input v-model="form.bank_account_name" class="field" maxlength="150"></label>
                <label><span class="field-label">Account number</span><input v-model="form.bank_account_no" class="field" maxlength="40"></label>
            </fieldset>
            <fieldset class="grid gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-2 dark:border-slate-800 dark:bg-slate-900">
                <legend class="px-1 text-sm font-semibold">Public website</legend>
                <label class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="form.show_on_website" type="checkbox" class="rounded"> Show on the website's {{ teachers ? 'Our Teachers' : 'Staff' }} page</label>
                <p v-if="form.show_on_website" class="text-xs text-slate-500 sm:col-span-2 dark:text-slate-400">What visitors see (mobile, email, address …) is chosen once for everyone: {{ teachers ? 'Teachers' : 'Staff' }} list → “Website settings”.</p>
                <label><span class="field-label">Display order (smaller number shows first)</span><input v-model="form.website_order" type="number" min="0" class="field" :disabled="!form.show_on_website"></label>
                <label class="sm:col-span-2"><span class="field-label">Short introduction</span><textarea v-model="form.bio" rows="2" class="field" maxlength="2000" :disabled="!form.show_on_website" /></label>
            </fieldset>
            <ul v-if="Object.keys(form.errors).length" class="rounded-md border border-red-300 bg-red-50 px-4 py-2 text-sm text-red-800" role="alert"><li v-for="(e, k) in form.errors" :key="k">{{ e }}</li></ul>
            <p class="text-xs text-slate-500">{{ person ? '' : 'Documents can be uploaded on the profile after saving.' }}</p>
            <div class="flex gap-2"><button type="submit" class="btn btn-primary" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Save' }}</button><Link :href="person ? route('hr.people.show', [kind, person.id]) : route('hr.people.current', kind)" class="btn">Cancel</Link></div>
        </form>
    </Shell>
</template>
