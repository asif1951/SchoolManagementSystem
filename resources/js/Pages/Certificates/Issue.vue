<script setup>
import Frame from '@/Components/Certificates/Frame.vue'
import CardFace from '@/Components/IdCards/CardFace.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import axios from 'axios'
import { THEMES, fillWords, preset, sample } from '@/certificates/core'
import { area, input, label, panel, plain, primary, select, small } from '@/certificates/ui'

const props = defineProps({
    types: { type: Array, required: true }, typeId: { type: Number, default: null }, templates: { type: Array, default: () => [] },
    classes: { type: Array, default: () => [] }, school: { type: Object, required: true }, limit: { type: Number, default: 200 }, can: { type: Object, default: () => ({}) },
})

const type = computed(() => props.types.find((t) => t.id === props.typeId))
const typed = computed(() => type.value?.audience === 'other')
const changeType = (id) => router.get(route('certs.issue.create'), { type: id }, { preserveScroll: true })

// ---- the look
const looks = computed(() => [
    ...props.templates.map((t) => ({ key: 't' + t.id, id: t.id, name: t.name, layout: t.layout })),
    ...THEMES.map((t) => ({ key: 'p' + t.key, name: t.name, layout: preset(t.key, 'landscape') })),
])
const picked = ref('')
const look = computed(() => looks.value.find((l) => l.key === picked.value) || looks.value[0])

// ---- the people
const classId = ref('')
const q = ref('')
const found = shallowRef([])
const chosen = ref(new Map())
const loading = ref(false)
const problem = ref('')
const names = ref('')
let timer = null
let asked = 0
const load = async () => {
    const turn = ++asked
    if (!type.value || typed.value || (type.value.audience === 'student' && !classId.value && q.value.trim().length < 2)) { found.value = []; loading.value = false; return }
    loading.value = true
    problem.value = ''
    try {
        const res = await axios.get(route('certs.people'), { params: { type: type.value.id, class_id: classId.value || null, q: q.value.trim() } })
        if (turn === asked) found.value = res.data
    } catch {
        if (turn === asked) problem.value = 'The list could not be loaded.'
    } finally {
        if (turn === asked) loading.value = false
    }
}
watch(q, () => { clearTimeout(timer); timer = setTimeout(load, 300) })
watch(classId, load)
onBeforeUnmount(() => clearTimeout(timer))

// the list is paged here: it has already been narrowed by the server
const PER = 25
const page = ref(1)
watch(found, () => { page.value = 1 })
const pages = computed(() => Math.max(1, Math.ceil(found.value.length / PER)))
const shown = computed(() => found.value.slice((page.value - 1) * PER, page.value * PER))
const flip = (p) => {
    const next = new Map(chosen.value)
    next.has(p.person_id) ? next.delete(p.person_id) : next.size < props.limit && next.set(p.person_id, p)
    chosen.value = next
}
const all = () => {
    const next = new Map(chosen.value)
    for (const p of found.value) if (next.size < props.limit && !p.held) next.set(p.person_id, p)
    chosen.value = next
}

// ---- the words
const form = useForm({ title: '', body: '', note: '', issue_date: new Date().toLocaleDateString('en-CA') })
const reset = () => {
    form.title = type.value?.title ?? ''
    form.body = type.value?.body ?? ''
    chosen.value = new Map()
    found.value = []
    classId.value = ''
    q.value = ''
    names.value = ''
    picked.value = ''
}
watch(() => props.typeId, reset, { immediate: true })

const typedList = computed(() => names.value.split('\n').map((l) => l.trim()).filter(Boolean))
const count = computed(() => (typed.value ? typedList.value.length : chosen.value.size))

const preview = computed(() => {
    if (!type.value) return {}
    const base = sample({ ...type.value, title: form.title }, props.school)
    const first = typed.value ? (typedList.value[0] ? { name: typedList.value[0].split('|')[0].trim(), detail: (typedList.value[0].split('|')[1] || '').trim() } : null) : [...chosen.value.values()][0]?.data
    const data = { ...base, ...(first || {}), note: form.note || base.note, certificate_title: form.title }
    data.body = fillWords(form.body, data)
    return data
})
const scale = computed(() => (look.value?.layout.orientation === 'portrait' ? 0.34 : 0.4))

const issue = () => {
    form.transform((d) => ({
        ...d, type_id: type.value.id,
        ...(typed.value ? { names: names.value } : { ids: [...chosen.value.keys()] }),
        ...(look.value.id ? { template_id: look.value.id } : { layout: look.value.layout, template_name: look.value.name }),
    })).post(route('certs.issue.store'), { preserveScroll: true, preserveState: 'errors' })
}
</script>

<template>
    <Frame title="Certificate Issue" subtitle="Choose the certificate, the design and the people. Numbers are given automatically.">
        <template #actions><Link :href="route('certs.report')" :class="plain">Issued certificates</Link></template>

        <p v-if="!type" class="text-sm text-slate-500">There is no active certificate type. Add one in Certificate Type Setup.</p>
        <template v-else>
            <section :class="[panel, 'mb-3 p-4']">
                <label :class="label" for="ct">1. Certificate type</label>
                <select id="ct" :value="typeId" :class="[select, 'sm:!w-96']" @change="changeType($event.target.value)"><option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option></select>
                <p v-if="type.code === 'TRC'" class="mt-2 text-xs text-amber-700">Unpaid dues are not checked here. A student's official transfer, with the dues check, is in Student Module → Transfers.</p>
            </section>

            <section :class="[panel, 'mb-3 p-4']">
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2"><span :class="label">2. Design</span><Link v-if="can.setup" :href="route('certs.templates.index', { type: typeId })" :class="small">Design your own</Link></div>
                <div class="flex gap-3 overflow-x-auto pb-2">
                    <button v-for="l in looks" :key="typeId + l.key" type="button" :aria-pressed="look.key === l.key" :class="['flex flex-none flex-col items-center gap-1 rounded-lg border-2 p-1.5', look.key === l.key ? 'border-brand-700' : 'border-transparent']" @click="picked = l.key">
                        <CardFace :layout="l.layout" :data="preview" :scale="l.layout.orientation === 'portrait' ? 0.1 : 0.12" />
                        <span class="text-xs">{{ l.name }}{{ l.id ? ' ★' : '' }}</span>
                    </button>
                </div>
            </section>

            <div class="grid gap-3 lg:grid-cols-2">
                <section :class="[panel, 'p-4']">
                    <span :class="label">3. {{ typed ? 'Names (one per line; "Name | detail" if you like)' : 'People' }}</span>
                    <textarea v-if="typed" v-model="names" rows="9" :class="area" placeholder="Abdul Karim&#10;Salma Begum | Guest speaker"></textarea>
                    <template v-else>
                        <div class="mb-2 flex flex-wrap gap-2">
                            <select v-if="type.audience === 'student'" v-model="classId" aria-label="Class" :class="[select, 'sm:!w-56']"><option value="">Choose a class…</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option></select>
                            <input v-model="q" type="search" aria-label="Search by ID or name" placeholder="Search by ID or name" :class="[input, 'min-w-0 flex-1']" />
                            <button type="button" :class="small" :disabled="!found.length" @click="all">Select all</button>
                            <button type="button" :class="small" :disabled="!chosen.size" @click="chosen = new Map()">Clear</button>
                        </div>
                        <p v-if="problem" class="text-sm text-red-600" role="alert">{{ problem }}</p>
                        <p v-else-if="loading" class="py-4 text-center text-sm text-slate-500">Loading…</p>
                        <p v-else-if="!found.length" class="py-4 text-center text-sm text-slate-500">{{ type.audience === 'student' ? 'Choose a class or type at least two letters.' : 'Nobody found.' }}</p>
                        <ul v-else class="divide-y divide-slate-100 dark:divide-slate-800">
                            <li v-for="p in shown" :key="p.person_id">
                                <label class="flex cursor-pointer items-center gap-3 py-1.5 text-sm">
                                    <input type="checkbox" :checked="chosen.has(p.person_id)" class="rounded border-slate-300" @change="flip(p)" />
                                    <span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ p.name }}</span><span class="block truncate text-xs text-slate-500">{{ p.code }} · {{ p.detail }}</span></span>
                                    <span v-if="p.held" class="flex-none rounded border border-amber-300 px-1.5 text-xs text-amber-700" :title="'Already holds ' + p.held">has one</span>
                                </label>
                            </li>
                        </ul>
                        <div v-if="pages > 1" class="mt-2 flex items-center justify-between text-xs">
                            <button type="button" :class="small" :disabled="page === 1" @click="page--">‹ Previous</button><span>Page {{ page }} of {{ pages }} · {{ found.length }} people</span><button type="button" :class="small" :disabled="page === pages" @click="page++">Next ›</button>
                        </div>
                    </template>
                    <p class="mt-2 text-sm font-semibold">{{ count }} chosen <span class="font-normal text-slate-500">(at most {{ limit }})</span></p>
                </section>

                <section :class="[panel, 'space-y-3 p-4']">
                    <span :class="label">4. Wording and date</span>
                    <label class="block"><span :class="label">Heading</span><input v-model="form.title" type="text" maxlength="150" :class="input" /></label>
                    <label class="block"><span :class="label">Wording <span class="font-normal">({name}, {father} … are filled in for each person)</span></span><textarea v-model="form.body" rows="5" maxlength="2000" :class="area"></textarea></label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label><span :class="label">Note / reason <span v-pre>({note})</span></span><input v-model="form.note" type="text" maxlength="255" :class="input" /></label>
                        <label><span :class="label">Issue date</span><input v-model="form.issue_date" type="date" :class="input" /></label>
                    </div>
                    <p v-if="Object.keys(form.errors).length" class="text-sm text-red-600" role="alert">{{ Object.values(form.errors)[0] }}</p>
                    <button type="button" :class="[primary, 'w-full']" :disabled="!count || !form.title.trim() || !form.body.trim() || form.processing" @click="issue">{{ form.processing ? 'Issuing…' : `Issue ${count || ''} certificate(s)` }}</button>
                </section>
            </div>

            <section :class="[panel, 'mt-3 p-4']">
                <span :class="label">Preview {{ count ? '(first person chosen)' : '(sample details)' }}</span>
                <div class="overflow-auto"><div class="mx-auto w-fit shadow-xl"><CardFace v-if="look" :layout="look.layout" :data="preview" :scale="scale" /></div></div>
            </section>
        </template>
    </Frame>
</template>
