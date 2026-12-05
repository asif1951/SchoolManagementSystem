<script setup>
import Frame from '@/Components/Certificates/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import axios from 'axios'
import { useFilters } from '@/composables/useFilters'
import { toast } from '@/toast'
import { input, label, panel, plain, primary, select, small } from '@/certificates/ui'

// the report and the delivery desk are the same list, opened for two jobs
const props = defineProps({
    mode: { type: String, required: true }, records: { type: Object, required: true }, stats: { type: Object, required: true },
    filters: { type: Object, required: true }, types: { type: Array, required: true }, words: { type: Object, required: true }, can: { type: Object, default: () => ({}) },
})

const desk = computed(() => props.mode === 'delivery')
const filters = useFilters(props.mode === 'delivery' ? 'certs.delivery' : 'certs.report', props.filters)
const exportUrl = computed(() => route('certs.export', Object.fromEntries(Object.entries(props.filters).filter(([, v]) => v !== ''))))
const figures = computed(() => [['Total', props.stats.total], ['Pending', props.stats.pending], ['Ready', props.stats.ready], ['Delivered', props.stats.delivered], ['Cancelled', props.stats.void]])

const ticked = ref(new Set())
watch(() => props.records, () => { ticked.value = new Set() })
const usable = computed(() => props.records.data.filter((r) => !r.void))
const tick = (id) => { const next = new Set(ticked.value); next.has(id) ? next.delete(id) : next.add(id); ticked.value = next }
const tickAll = (event) => { ticked.value = new Set(event.target.checked ? usable.value.map((r) => r.id) : []) }

// ---- delivery
const sending = ref(null)                 // the ids being moved
const form = useForm({ status: 'delivered', method: 'hand', recipient: '', note: '' })
const deliver = (ids, name = '') => { form.clearErrors(); Object.assign(form, { status: 'delivered', method: 'hand', recipient: name, note: '' }); sending.value = ids }
const save = () => form.transform((d) => ({ ...d, ids: sending.value })).post(route('certs.deliver'), { preserveScroll: true, preserveState: true, onSuccess: () => { sending.value = null } })

const log = ref(null)
const history = async (r) => {
    log.value = { number: r.number, rows: null }
    try { log.value.rows = (await axios.get(route('certs.history', r.id))).data } catch { log.value = null; toast('The history could not be loaded.', 'error') }
}

const copy = async (r) => {
    try { await navigator.clipboard.writeText(r.url); toast('Link copied.') } catch { window.prompt('Copy this link', r.url) }
}
const whatsapp = (r) => `https://wa.me/?text=${encodeURIComponent(`${r.type} ${r.number} — ${r.name}\n${r.url}`)}`
const mail = (r) => `mailto:?subject=${encodeURIComponent(`${r.type} ${r.number}`)}&body=${encodeURIComponent(`Dear ${r.name},\n\nYour certificate: ${r.url}`)}`
const toggleLink = (r) => router.post(route('certs.link', r.id), {}, { preserveScroll: true, preserveState: true })

const voiding = ref(null)
const reason = ref('')
const doVoid = () => router.post(route('certs.void', voiding.value.id), { reason: reason.value }, { preserveScroll: true, preserveState: true, onSuccess: () => { voiding.value = null; reason.value = '' } })

const badge = { pending: 'border-amber-300 text-amber-700', ready: 'border-sky-300 text-sky-700', delivered: 'border-green-300 text-green-700', void: 'border-red-300 text-red-700' }
const state = (r) => (r.void ? 'void' : r.delivery)
const word = (r) => (r.void ? 'Cancelled' : props.words.delivery[r.delivery])
</script>

<template>
    <Frame :title="desk ? 'Certificate Delivery' : 'Certificate Report'" :subtitle="desk ? 'Hand certificates over, send their online copy and keep a record of it.' : 'Every certificate issued: view, print, download and export.'">
        <template #actions>
            <a v-if="!desk" :href="exportUrl" :class="plain">⬇ Export (CSV)</a>
            <Link v-if="can.issue" :href="route('certs.issue.create')" :class="primary">+ Issue certificate</Link>
        </template>

        <div class="mb-3 grid grid-cols-2 gap-2 sm:grid-cols-5">
            <div v-for="[n, v] in figures" :key="n" :class="[panel, 'px-4 py-3']"><div class="text-xs text-slate-500">{{ n }}</div><div class="text-xl font-semibold tabular-nums">{{ v }}</div></div>
        </div>

        <section :class="[panel, 'mb-3 grid grid-cols-1 gap-3 p-4 sm:grid-cols-3 lg:grid-cols-6']">
            <div class="sm:col-span-3 lg:col-span-2"><label :class="label" for="rs">Search number, ID or name</label><input id="rs" v-model="filters.search" type="search" :class="input" /></div>
            <div><label :class="label" for="rt">Type</label><select id="rt" v-model="filters.type" :class="select"><option value="">All</option><option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option></select></div>
            <div><label :class="label" for="rd">Delivery</label><select id="rd" v-model="filters.delivery" :class="select"><option :value="desk ? 'all' : ''">All</option><option value="open">Not yet delivered</option><option v-for="(n, k) in words.delivery" :key="k" :value="k">{{ n }}</option></select></div>
            <div><label :class="label" for="rf">From date</label><input id="rf" v-model="filters.from" type="date" :class="input" /></div>
            <div><label :class="label" for="ro">To date</label><input id="ro" v-model="filters.to" type="date" :class="input" /></div>
            <div v-if="!desk"><label :class="label" for="rv">Status</label><select id="rv" v-model="filters.status" :class="select"><option value="">All</option><option value="valid">Valid</option><option value="void">Cancelled</option></select></div>
        </section>

        <div v-if="can.issue && usable.length" class="mb-2 flex flex-wrap items-center gap-3 text-sm">
            <label class="flex items-center gap-2"><input type="checkbox" class="rounded border-slate-300" :checked="ticked.size === usable.length" @change="tickAll" /> Select this page</label>
            <button type="button" :class="small" :disabled="!ticked.size" @click="deliver([...ticked])">Update delivery of {{ ticked.size || '' }} selected</button>
        </div>

        <ul :class="[panel, 'divide-y divide-slate-200 dark:divide-slate-800']">
            <li v-for="r in records.data" :key="r.id" :class="['flex flex-wrap items-start gap-x-4 gap-y-2 p-3 text-sm', r.void ? 'opacity-60' : '']">
                <input v-if="can.issue" type="checkbox" class="mt-1 rounded border-slate-300 disabled:opacity-30" :aria-label="'Select ' + r.number" :disabled="r.void" :checked="ticked.has(r.id)" @change="tick(r.id)" />
                <div class="min-w-0 flex-1 basis-52">
                    <div class="font-medium">{{ r.name }}</div>
                    <div class="text-xs text-slate-500"><template v-if="r.code">{{ r.code }} · </template>{{ r.detail }}</div>
                </div>
                <div class="min-w-0 basis-44 text-xs text-slate-500">
                    <div class="font-mono text-slate-700 dark:text-slate-300">{{ r.number }}</div>
                    <div>{{ r.type }}</div>
                    <div>{{ r.issued }}<template v-if="r.by"> · {{ r.by }}</template> · printed {{ r.prints }}×</div>
                </div>
                <div class="basis-36 text-xs">
                    <span :class="['rounded border px-1.5', badge[state(r)]]">{{ word(r) }}</span>
                    <div v-if="!r.void && r.delivery === 'delivered'" class="mt-1 text-slate-500">{{ r.method }} · {{ r.delivered }}<template v-if="r.to"><br />to {{ r.to }}</template></div>
                    <div v-if="r.void" class="mt-1 text-slate-500">{{ r.void_reason }}</div>
                </div>
                <div class="flex w-full flex-wrap items-center gap-1.5 lg:w-auto lg:max-w-sm lg:justify-end">
                    <template v-if="!r.void">
                        <Link :href="route('certs.print', { batch: r.batch_id, issue: r.id })" :class="small">View / Print / PDF</Link>
                        <button v-if="can.issue" type="button" :class="small" @click="deliver([r.id], r.name)">Delivery</button>
                        <template v-if="r.link">
                            <button type="button" :class="small" @click="copy(r)">Copy link</button>
                            <a v-if="desk" :href="whatsapp(r)" target="_blank" rel="noopener" :class="small">WhatsApp</a>
                            <a v-if="desk" :href="mail(r)" :class="small">Email</a>
                        </template>
                        <button v-if="desk" type="button" :class="small" @click="toggleLink(r)">{{ r.link ? 'Switch link off' : 'Switch link on' }}</button>
                    </template>
                    <button type="button" :class="small" @click="history(r)">History</button>
                    <button v-if="can.issue && !r.void" type="button" class="ml-1 text-xs font-medium text-red-700 hover:underline" @click="voiding = r; reason = ''">Cancel</button>
                </div>
            </li>
            <li v-if="!records.data.length" class="px-4 py-10 text-center text-sm text-slate-500">No certificate found.</li>
        </ul>
        <Pager :page="records" />

        <div v-if="sending" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-3" @click.self="sending = null">
            <form :class="[panel, 'w-full max-w-md space-y-3 p-5 shadow-2xl']" @submit.prevent="save">
                <h2 class="text-lg font-semibold">Delivery of {{ sending.length }} certificate(s)</h2>
                <label class="block"><span :class="label">State</span><select v-model="form.status" :class="select"><option v-for="(n, k) in words.delivery" :key="k" :value="k">{{ n }}</option></select></label>
                <template v-if="form.status === 'delivered'">
                    <label class="block"><span :class="label">How</span><select v-model="form.method" :class="select"><option v-for="(n, k) in words.methods" :key="k" :value="k">{{ n }}</option></select></label>
                    <label class="block"><span :class="label">Received by</span><input v-model="form.recipient" type="text" maxlength="150" :class="input" /></label>
                </template>
                <label class="block"><span :class="label">Note</span><input v-model="form.note" type="text" maxlength="255" :class="input" /></label>
                <p v-if="Object.keys(form.errors).length" class="text-sm text-red-600" role="alert">{{ Object.values(form.errors)[0] }}</p>
                <div class="flex justify-end gap-2"><button type="button" :class="plain" @click="sending = null">Close</button><button type="submit" :class="primary" :disabled="form.processing">Save</button></div>
            </form>
        </div>

        <div v-if="voiding" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-3" @click.self="voiding = null">
            <form :class="[panel, 'w-full max-w-md space-y-3 p-5 shadow-2xl']" @submit.prevent="doVoid">
                <label class="block"><span :class="label">Why is {{ voiding.number }} ({{ voiding.name }}) being cancelled? This cannot be undone.</span><input v-model="reason" type="text" maxlength="255" required :class="input" /></label>
                <div class="flex justify-end gap-2"><button type="button" :class="plain" @click="voiding = null">Close</button><button type="submit" class="rounded-md bg-red-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" :disabled="!reason.trim()">Cancel certificate</button></div>
            </form>
        </div>

        <div v-if="log" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-3" @click.self="log = null">
            <div :class="[panel, 'max-h-[80vh] w-full max-w-md overflow-auto p-5 shadow-2xl']">
                <div class="mb-3 flex items-center justify-between"><h2 class="font-semibold">Delivery history · {{ log.number }}</h2><button type="button" aria-label="Close" @click="log = null">✕</button></div>
                <p v-if="!log.rows" class="text-sm text-slate-500">Loading…</p>
                <p v-else-if="!log.rows.length" class="text-sm text-slate-500">Nothing recorded yet.</p>
                <ul v-else class="space-y-2 text-sm">
                    <li v-for="(h, i) in log.rows" :key="i" class="border-l-2 border-brand-500 pl-3">
                        <div class="font-medium">{{ h.status }}<template v-if="h.method"> · {{ h.method }}</template></div>
                        <div class="text-xs text-slate-500">{{ h.at }} · {{ h.by }}<template v-if="h.recipient"> · to {{ h.recipient }}</template></div>
                        <div v-if="h.note" class="text-xs">{{ h.note }}</div>
                    </li>
                </ul>
            </div>
        </div>
    </Frame>
</template>
