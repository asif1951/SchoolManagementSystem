<script setup>
import Frame from '@/Components/Sms/Frame.vue'
import Picker from '@/Components/Library/Picker.vue'
import { router, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { count, cost } from '@/sms/text'
import { area, input, label, panel, plain, primary, select, small } from '@/library/ui'

const props = defineProps({ gateways: Array, categories: Array, templates: Array, years: Array, classNames: Array, classes: Array, groups: Array, exams: Array, audiences: Object, to: Object, variables: Object, token: String })

const today = new Date().toISOString().slice(0, 10)
const form = useForm({
    audience: 'students', scope: 'all', year: String(props.years[0] ?? ''), class_name: '', class_id: '', group_id: '', student_ids: [], to: 'guardian', numbers: '',
    body: '', category_id: '', template_id: '', gateway_id: props.gateways.find((g) => g.is_default)?.id ?? props.gateways[0]?.id ?? '', exam_id: '', attendance_date: today,
    token: props.token, when: 'now', scheduled_at: '',
})
const picked = ref([])       // [{id, label}]
const box = ref(null)
const stats = computed(() => count(form.body))
const used = computed(() => [...form.body.matchAll(/\{([a-z_]+)\}/g)].map((m) => m[1]))
const sections = computed(() => props.classes.filter((c) => (!form.class_name || c.name === form.class_name) && (!form.year || c.year === form.year)))
const gateway = computed(() => props.gateways.find((g) => g.id === form.gateway_id))
const myTemplates = computed(() => props.templates.filter((t) => !form.category_id || t.category_id === form.category_id))

const useTemplate = () => {
    const t = props.templates.find((x) => x.id === form.template_id)
    if (t) { form.body = t.body; if (t.category_id) form.category_id = t.category_id }
}
const put = (k) => {
    const el = box.value; const at = el.selectionStart ?? form.body.length
    form.body = form.body.slice(0, at) + `{${k}}` + form.body.slice(el.selectionEnd ?? at)
    form.template_id = ''
}
const addStudent = (s) => { if (s && !picked.value.some((p) => p.id === s.id)) picked.value.push(s); form.student_ids = picked.value.map((p) => p.id) }
const dropStudent = (id) => { picked.value = picked.value.filter((p) => p.id !== id); form.student_ids = picked.value.map((p) => p.id) }
const pickOne = ref(null)

// what would go out, asked of the server after every change
const preview = ref(null)
const loading = ref(false)
let timer = null
let seq = 0
const payload = () => { const d = form.data(); delete d.token; delete d.when; delete d.scheduled_at; return d }
const ask = async () => {
    const n = ++seq
    if (!form.body.trim()) { preview.value = null; return }
    loading.value = true
    try { const { data } = await window.axios.post(route('sms.send.preview'), payload()); if (n === seq) preview.value = data } catch (e) { if (n === seq) preview.value = null } finally { if (n === seq) loading.value = false }
}
watch(() => JSON.stringify(payload()), () => { clearTimeout(timer); timer = setTimeout(ask, 500) }, { immediate: true })
onBeforeUnmount(() => clearTimeout(timer))

const submit = () => {
    const n = preview.value?.count ?? 0
    const when = form.when === 'later' ? `scheduled for ${form.scheduled_at.replace('T', ' ')}` : 'now'
    if (!confirm(`Send ${n} message(s) (${preview.value?.segments ?? 0} SMS parts${preview.value?.cost ? ', about ' + cost(preview.value.cost) : ''}) ${when}?`)) return
    form.post(route('sms.send.store'), { preserveScroll: true })
}

// one real test message
const testPhone = ref('')
const sendTest = () => router.post(route('sms.send.test'), { gateway_id: form.gateway_id, phone: testPhone.value, body: form.body }, { preserveScroll: true, preserveState: true })
</script>

<template>
    <Frame title="SMS Send" subtitle="Choose who, write or pick the message, check it, then send now or later.">
        <div v-if="!gateways.length" class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-800">No gateway is switched on. Ask an administrator to set one up in SMS Setup.</div>

        <form class="grid gap-4 lg:grid-cols-3" @submit.prevent="submit">
            <div class="space-y-4 lg:col-span-2">
                <section :class="[panel, 'p-4']">
                    <h2 class="mb-3 text-sm font-semibold">1. Who gets it</h2>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label><span :class="label">Send to</span><select v-model="form.audience" :class="select"><option v-for="(n, k) in audiences" :key="k" :value="k">{{ n }}</option></select></label>
                        <label v-if="form.audience === 'students'" class="sm:col-span-2"><span :class="label">Number used</span><select v-model="form.to" :class="select"><option v-for="(n, k) in to" :key="k" :value="k">{{ n }}</option></select></label>
                    </div>
                    <template v-if="form.audience === 'students'">
                        <div class="mt-3 flex gap-4 text-sm"><label class="flex items-center gap-2"><input v-model="form.scope" type="radio" value="all" /> By session, class, section, group</label><label class="flex items-center gap-2"><input v-model="form.scope" type="radio" value="one" /> Pick students one by one</label></div>
                        <div v-if="form.scope === 'all'" class="mt-3 grid gap-3 sm:grid-cols-4">
                            <label><span :class="label">Session</span><select v-model="form.year" :class="select"><option value="">All</option><option v-for="y in years" :key="y" :value="String(y)">{{ y }}</option></select></label>
                            <label><span :class="label">Class</span><select v-model="form.class_name" :class="select" @change="form.class_id = ''"><option value="">All classes</option><option v-for="c in classNames" :key="c" :value="c">{{ c }}</option></select></label>
                            <label><span :class="label">Section</span><select v-model="form.class_id" :class="select"><option value="">All sections</option><option v-for="c in sections" :key="c.id" :value="c.id">{{ c.label }}</option></select></label>
                            <label><span :class="label">Group</span><select v-model="form.group_id" :class="select"><option value="">All groups</option><option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option></select></label>
                        </div>
                        <div v-else class="mt-3"><span :class="label">Search a student by name or ID</span><Picker v-model="pickOne" :url="route('sms.send.students')" placeholder="Type a name or ID…" @update:model-value="(s) => { addStudent(s); pickOne = null }" />
                            <div class="mt-2 flex flex-wrap gap-1.5"><span v-for="p in picked" :key="p.id" class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-1 text-xs dark:bg-slate-800">{{ p.label }}<button type="button" class="text-slate-400 hover:text-red-600" aria-label="Remove" @click="dropStudent(p.id)">×</button></span></div></div>
                    </template>
                    <label v-if="form.audience === 'custom'" class="mt-3 block"><span :class="label">Mobile numbers (separate by comma, space or new line)</span><textarea v-model="form.numbers" rows="4" placeholder="01XXXXXXXXX, 01XXXXXXXXX" :class="area"></textarea></label>
                </section>

                <section :class="[panel, 'p-4']">
                    <h2 class="mb-3 text-sm font-semibold">2. The message</h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label><span :class="label">Category</span><select v-model="form.category_id" :class="select"><option value="">—</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
                        <label><span :class="label">Template</span><select v-model="form.template_id" :class="select" @change="useTemplate"><option value="">Write my own</option><option v-for="t in myTemplates" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
                    </div>
                    <label class="mt-3 block"><span :class="label">Message *</span><textarea ref="box" v-model="form.body" rows="5" maxlength="1000" :class="area"></textarea><span v-if="form.errors.body" class="text-xs text-red-600">{{ form.errors.body }}</span></label>
                    <p class="mt-1 text-xs" :class="stats.segments > 1 ? 'text-amber-600' : 'text-slate-500'">{{ stats.chars }} characters · {{ stats.segments }} SMS part(s) as typed · {{ stats.unicode ? 'Bangla / special letters: 70 per part' : 'English: 160 per part' }}</p>
                    <p :class="[label, 'mt-3']">Click to put a detail where the cursor is; each person gets their own.</p>
                    <div class="flex flex-wrap gap-1"><button v-for="(n, k) in variables" :key="k" type="button" :class="small" @click="put(k)">{{ n }}</button></div>
                    <div v-if="used.includes('exam_name') || used.includes('result') || used.includes('attendance_date')" class="mt-3 grid gap-3 sm:grid-cols-2">
                        <label v-if="used.includes('exam_name') || used.includes('result')"><span :class="label">Exam (for exam name and result)</span><select v-model="form.exam_id" :class="select"><option value="">—</option><option v-for="e in exams" :key="e.id" :value="e.id">{{ e.name }} · {{ e.academic_year }}</option></select></label>
                        <label v-if="used.includes('attendance_date')"><span :class="label">Attendance date</span><input v-model="form.attendance_date" type="date" :class="input" /></label>
                    </div>
                </section>
            </div>

            <aside class="space-y-4">
                <section :class="[panel, 'p-4']">
                    <h2 class="mb-3 text-sm font-semibold">3. Check and send</h2>
                    <label><span :class="label">Gateway</span><select v-model="form.gateway_id" :class="select"><option v-for="g in gateways" :key="g.id" :value="g.id">{{ g.name }}{{ g.is_default ? ' (default)' : '' }}</option></select></label>
                    <div class="mt-3 text-sm">
                        <p v-if="!form.body.trim()" class="text-slate-500">Write the message to see who gets it.</p>
                        <p v-else-if="loading && !preview" class="text-slate-500">Checking…</p>
                        <template v-else-if="preview">
                            <p class="text-2xl font-semibold tabular-nums">{{ preview.count }} <span class="text-sm font-normal text-slate-500">recipient(s)</span></p>
                            <p class="text-xs text-slate-500">{{ preview.segments }} SMS part(s) · cost about {{ gateway && gateway.price_per_segment > 0 ? cost(preview.cost) : 'not set' }}<span v-if="preview.balance !== null"> · balance {{ cost(preview.balance) }}</span></p>
                            <p v-if="preview.duplicates" class="mt-1 text-xs text-amber-600">{{ preview.duplicates }} repeated number(s) are sent once only.</p>
                            <details v-if="preview.invalid_count" class="mt-1 text-xs text-red-600"><summary>{{ preview.invalid_count }} without a usable number (skipped)</summary><ul class="mt-1 text-slate-600"><li v-for="(x, i) in preview.invalid" :key="i">{{ x.name }}: {{ x.why }}{{ x.phone ? ' (' + x.phone + ')' : '' }}</li></ul></details>
                            <div v-if="preview.sample.length" class="mt-3 space-y-2"><p :class="label">How it will look</p><div v-for="(s, i) in preview.sample" :key="i" class="rounded-md bg-slate-50 p-2 text-xs dark:bg-slate-800"><p class="mb-0.5 text-slate-500">{{ s.name }} · {{ s.phone }} · {{ s.segments }} part(s)</p><p class="whitespace-pre-wrap break-words">{{ s.body }}</p></div></div>
                            <details v-if="preview.people.length" class="mt-2 text-xs"><summary class="cursor-pointer text-slate-500">First {{ preview.people.length }} recipients</summary><ul class="mt-1"><li v-for="(p, i) in preview.people" :key="i">{{ p.name }} · {{ p.phone }}</li></ul></details>
                        </template>
                    </div>
                    <div class="mt-4 space-y-2 border-t border-slate-200 pt-3 text-sm dark:border-slate-700">
                        <label class="flex items-center gap-2"><input v-model="form.when" type="radio" value="now" /> Send now</label>
                        <label class="flex items-center gap-2"><input v-model="form.when" type="radio" value="later" /> Send later</label>
                        <input v-if="form.when === 'later'" v-model="form.scheduled_at" type="datetime-local" required :class="input" /><span v-if="form.errors.scheduled_at" class="text-xs text-red-600">{{ form.errors.scheduled_at }}</span>
                    </div>
                    <button type="submit" :class="[primary, 'mt-4 w-full']" :disabled="form.processing || !preview || !preview.count || !gateways.length">{{ form.processing ? 'Sending…' : form.when === 'later' ? 'Schedule' : 'Send' }}</button>
                </section>
                <section :class="[panel, 'p-4']">
                    <h2 class="mb-2 text-sm font-semibold">Send a test first</h2>
                    <div class="flex gap-2"><input v-model="testPhone" placeholder="01XXXXXXXXX" maxlength="30" :class="input" /><button type="button" :class="plain" :disabled="!testPhone || !form.body.trim()" @click="sendTest">Test</button></div>
                    <p class="mt-1 text-xs text-slate-500">One real message with example details, to your own number.</p>
                </section>
            </aside>
        </form>
    </Frame>
</template>
