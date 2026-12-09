<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import CardFace from '@/Components/IdCards/CardFace.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import axios from 'axios'
import { FONT_HREF, THEMES, TYPES, preset, sample } from '@/idcards/core'

const props = defineProps({
    type: { type: String, required: true },
    classes: { type: Array, default: () => [] },
    designs: { type: Array, default: () => [] },
    school: { type: Object, required: true },
    limit: { type: Number, default: 200 },
    can: { type: Object, default: () => ({}) },
})

const today = () => new Date().toLocaleDateString('en-CA')
const yearEnd = () => `${new Date().getFullYear()}-12-31`

// ---------------------------------------------------------------- the design
const orientation = ref('portrait')
const choices = computed(() => [
    ...props.designs.map((d) => ({ key: 'saved-' + d.id, id: d.id, name: d.name, layout: d.layout, saved: true })),
    ...THEMES.map((t) => ({ key: t.key, id: null, name: t.name, layout: preset(t.key, props.type, orientation.value), saved: false })),
])
const chosenKey = ref(props.designs.length ? 'saved-' + props.designs[0].id : THEMES[0].key)
const design = computed(() => choices.value.find((c) => c.key === chosenKey.value) || choices.value[0])

// ---------------------------------------------------------------- the people
const classId = ref('')
const q = ref('')
const people = ref([])
const picked = ref(new Map())
const loading = ref(false)
const searched = ref(false)
const failed = ref('')
let timer = null
let asked = 0

const load = async () => {
    if (props.type === 'student' && !classId.value && q.value.trim().length < 2) {
        people.value = []
        searched.value = false
        return
    }
    const mine = ++asked
    loading.value = true
    failed.value = ''
    try {
        const res = await axios.get(route('idcards.people'), { params: { type: props.type, class_id: classId.value || undefined, q: q.value.trim() || undefined } })
        if (mine !== asked) return
        people.value = res.data
        searched.value = true
    } catch {
        if (mine === asked) failed.value = 'The list could not be loaded. Please try again.'
    } finally {
        if (mine === asked) loading.value = false
    }
}
watch(q, () => { clearTimeout(timer); timer = setTimeout(load, 350) })
watch(classId, load)
if (props.type !== 'student') load()
onBeforeUnmount(() => clearTimeout(timer))

const toggle = (p) => {
    const next = new Map(picked.value)
    if (next.has(p.person_id)) next.delete(p.person_id)
    else if (next.size < props.limit) next.set(p.person_id, p)
    picked.value = next
}
const allShown = computed(() => people.value.length > 0 && people.value.every((p) => picked.value.has(p.person_id)))
const toggleAll = () => {
    const next = new Map(picked.value)
    if (allShown.value) people.value.forEach((p) => next.delete(p.person_id))
    else people.value.forEach((p) => { if (next.size < props.limit) next.set(p.person_id, p) })
    picked.value = next
}
const withoutCard = () => {
    const next = new Map()
    people.value.filter((p) => !p.card).slice(0, props.limit).forEach((p) => next.set(p.person_id, p))
    picked.value = next
}

// ---------------------------------------------------------------- preview
const index = ref(0)
const list = computed(() => [...picked.value.values()])
watch(list, (l) => { if (index.value >= l.length) index.value = Math.max(0, l.length - 1) })

const form = useForm({ type: props.type, ids: [], design_id: null, layout: null, design_name: '', issue_date: today(), valid_until: yearEnd() })

const nice = (d) => (d ? new Date(d + 'T00:00:00').toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) : '')
const data = computed(() => {
    const p = list.value[index.value]
    const extra = { serial: 'ID-' + new Date().getFullYear() + '-00000', issue_date: nice(form.issue_date), valid_until: nice(form.valid_until) }
    return p ? { ...props.school, ...p.data, ...extra } : { ...sample(props.type, props.school), ...extra }
})
const narrow = window.innerWidth < 480
const scale = computed(() => (design.value.layout.orientation === 'landscape' ? (narrow ? 0.32 : 0.4) : 0.42))
// the small design pictures show made-up details, so choosing people redraws only the preview
const thumb = sample(props.type, props.school)

const issue = () => {
    const again = list.value.filter((p) => p.card).length
    if (again && !confirm(`${again} of the chosen people already hold a card. Issue new cards anyway? The old ones stay valid until you cancel them.`)) return
    form.transform((d) => ({
        ...d,
        ids: list.value.map((p) => p.person_id),
        design_id: design.value.id,
        layout: design.value.id ? null : design.value.layout,
        design_name: design.value.name,
        valid_until: d.valid_until || null,
    })).post(route('idcards.issue'))
}

const input = 'h-9 w-full rounded-md border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'
const label = 'mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400'
const panel = 'rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900'
const small = 'rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium hover:bg-slate-100 disabled:opacity-40 dark:border-slate-700 dark:hover:bg-slate-800'
</script>

<template>
    <Head :title="TYPES[type] + ' ID Card'"><link rel="stylesheet" :href="FONT_HREF" /></Head>

    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="mx-auto max-w-[1500px] px-3 py-5 sm:px-6 lg:px-8 lg:py-7">
                <nav class="mb-2 text-xs text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">ID Card / <span class="font-medium text-slate-700 dark:text-slate-200">{{ TYPES[type] }} ID Card</span></nav>
                <header class="mb-4 flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                    <div>
                        <h1 class="text-xl font-semibold text-slate-900 dark:text-white">{{ TYPES[type] }} ID Card</h1>
                        <p class="mt-1 text-sm text-slate-500">Choose a design, pick the people, check the preview, then issue and print.</p>
                    </div>
                    <div class="flex gap-2">
                        <Link :href="route('idcards.history', { type })" :class="small">History</Link>
                        <Link v-if="can.design" :href="route('idcards.designs.index')" :class="small">Manage designs</Link>
                    </div>
                </header>

                <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_420px]">
                    <div class="min-w-0 space-y-4">
                        <section :class="panel">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <h2 class="text-sm font-semibold">1. Design</h2>
                                <div class="flex items-center gap-1 text-xs text-slate-500">Ready-made:
                                    <button v-for="o in ['portrait', 'landscape']" :key="o" type="button" :class="[small, 'capitalize', orientation === o ? '!border-brand-700 !bg-brand-700 text-white' : '']" @click="orientation = o">{{ o }}</button>
                                </div>
                            </div>
                            <div class="flex gap-3 overflow-x-auto pb-2">
                                <button v-for="c in choices" :key="c.key + orientation" type="button" :aria-pressed="design.key === c.key" :class="['flex flex-none flex-col items-center gap-1.5 rounded-lg border-2 p-2', design.key === c.key ? 'border-brand-700 bg-brand-50 dark:bg-slate-800' : 'border-transparent hover:border-slate-300 dark:hover:border-slate-700']" @click="chosenKey = c.key">
                                    <div class="shadow-md"><CardFace :layout="c.layout" :data="thumb" :scale="0.17" /></div>
                                    <span class="max-w-[150px] truncate text-xs font-medium">{{ c.name }}</span>
                                    <span v-if="c.saved" class="rounded bg-green-100 px-1.5 text-[10px] font-semibold text-green-800">Saved</span>
                                </button>
                            </div>
                        </section>

                        <section :class="panel">
                            <h2 class="mb-3 text-sm font-semibold">2. {{ type === 'student' ? 'Students' : type === 'teacher' ? 'Teachers' : 'Staff' }}</h2>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div v-if="type === 'student'"><label :class="label" for="class">Class</label><select id="class" v-model="classId" :class="input"><option value="">Choose a class…</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option></select></div>
                                <div><label :class="label" for="q">Search by name or ID</label><input id="q" v-model="q" type="search" autocomplete="off" :class="input" /></div>
                            </div>

                            <div class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                                <button type="button" :class="small" :disabled="!people.length" @click="toggleAll">{{ allShown ? 'Unselect all' : 'Select all' }}</button>
                                <button type="button" :class="small" :disabled="!people.length" @click="withoutCard">Only those without a card</button>
                                <button type="button" :class="small" :disabled="!picked.size" @click="picked = new Map()">Clear</button>
                                <span class="ml-auto font-semibold">{{ picked.size }} chosen <span class="font-normal text-slate-500">(up to {{ limit }})</span></span>
                            </div>

                            <p v-if="failed" class="mt-3 text-sm text-red-600" role="alert">{{ failed }}</p>
                            <p v-else-if="loading" class="mt-3 text-sm text-slate-500">Loading…</p>
                            <p v-else-if="!people.length" class="mt-3 rounded-md border border-dashed border-slate-300 px-4 py-8 text-center text-sm text-slate-500 dark:border-slate-700">{{ searched ? 'Nobody found.' : 'Choose a class, or type at least two letters.' }}</p>
                            <ul v-else class="mt-3 max-h-[420px] divide-y divide-slate-100 overflow-auto rounded-md border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                                <li v-for="p in people" :key="p.person_id">
                                    <label class="flex cursor-pointer items-center gap-3 px-3 py-2 hover:bg-slate-50 dark:hover:bg-slate-800">
                                        <input type="checkbox" :checked="picked.has(p.person_id)" class="rounded border-slate-300" @change="toggle(p)" />
                                        <img v-if="p.data.photo" :src="'/storage/' + p.data.photo" alt="" loading="lazy" class="h-9 w-9 rounded-full object-cover" />
                                        <span v-else class="flex h-9 w-9 items-center justify-center rounded-full bg-slate-200 text-xs font-semibold text-slate-600 dark:bg-slate-700 dark:text-slate-200" title="No photo">{{ p.name.slice(0, 1) }}</span>
                                        <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium">{{ p.name }}</span><span class="block truncate text-xs text-slate-500">{{ p.code }} · {{ p.detail }}</span></span>
                                        <span v-if="!p.data.photo" class="rounded border border-amber-300 px-1.5 text-[10px] text-amber-700">No photo</span>
                                        <span v-if="p.card" class="hidden rounded border sm:inline border-green-300 px-1.5 font-mono text-[10px] text-green-700">{{ p.card }}</span>
                                    </label>
                                </li>
                            </ul>
                        </section>
                    </div>

                    <aside class="space-y-4 lg:sticky lg:top-4 lg:self-start">
                        <section :class="panel">
                            <div class="mb-3 flex items-center justify-between">
                                <h2 class="text-sm font-semibold">Preview</h2>
                                <div v-if="list.length > 1" class="flex items-center gap-2 text-xs">
                                    <button type="button" :class="small" :disabled="index === 0" aria-label="Previous" @click="index--">‹</button>
                                    <span class="tabular-nums">{{ index + 1 }} / {{ list.length }}</span>
                                    <button type="button" :class="small" :disabled="index >= list.length - 1" aria-label="Next" @click="index++">›</button>
                                </div>
                            </div>
                            <p v-if="!list.length" class="mb-2 text-center text-xs text-slate-500">Sample details — choose someone to see their card.</p>
                            <div class="flex flex-wrap justify-center gap-3" :key="design.key + orientation">
                                <div class="shadow-xl"><CardFace :layout="design.layout" side="front" :data="data" :scale="design.layout.back.enabled && design.layout.orientation === 'portrait' ? 0.34 : scale" /></div>
                                <div v-if="design.layout.back.enabled" class="shadow-xl"><CardFace :layout="design.layout" side="back" :data="data" :scale="design.layout.orientation === 'portrait' ? 0.34 : scale" /></div>
                            </div>
                            <div v-if="can.design" class="mt-3 text-center">
                                <Link :href="design.id ? route('idcards.designs.edit', design.id) : route('idcards.designs.create', { type, preset: design.key, orientation })" class="text-xs font-semibold text-brand-700 hover:underline dark:text-brand-300">✎ Customize this design</Link>
                            </div>
                        </section>

                        <form :class="panel" @submit.prevent="issue">
                            <h2 class="mb-3 text-sm font-semibold">3. Issue</h2>
                            <div class="grid grid-cols-2 gap-3">
                                <div><label :class="label" for="issued">Issue date</label><input id="issued" v-model="form.issue_date" type="date" required :class="input" /></div>
                                <div><label :class="label" for="until">Valid until</label><input id="until" v-model="form.valid_until" type="date" :min="form.issue_date" :class="input" /></div>
                            </div>
                            <p v-if="Object.keys(form.errors).length" class="mt-2 text-xs text-red-600" role="alert">{{ Object.values(form.errors)[0] }}</p>
                            <button type="submit" :disabled="!list.length || form.processing" class="mt-3 h-10 w-full rounded-md bg-brand-700 text-sm font-semibold text-white hover:bg-brand-800 disabled:opacity-50">{{ form.processing ? 'Issuing…' : `Issue ${list.length || ''} card${list.length === 1 ? '' : 's'} & print` }}</button>
                            <p class="mt-2 text-xs text-slate-500">Each card gets its own serial number and is kept in ID Card History.</p>
                        </form>
                    </aside>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
