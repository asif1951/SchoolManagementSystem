<script setup>
import Frame from '@/Components/Sms/Frame.vue'
import Modal from '@/Components/Library/Modal.vue'
import Pager from '@/Components/Pager.vue'
import { router, useForm } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'
import { cost } from '@/sms/text'
import { input, label, panel, plain, primary, select, small, area } from '@/library/ui'

const props = defineProps({ tab: String, gateways: Array, rules: Array, templates: Array, categories: Array, history: Object, variables: Object, can: Object })
const tabs = computed(() => [['gateways', 'Gateways'], ['rules', 'Automatic messages'], ['history', 'Change history']].map(([k, n]) => ({ label: n, href: route('sms.setup.index', { tab: k }), active: props.tab === k })))

const PRESETS = {
    custom: { name: '', driver: 'http', api_url: '', http_method: 'POST', body_format: 'form', auth: 'none', params: '{\n  "to": "{to}",\n  "message": "{message}",\n  "sender": "{sender}",\n  "api_key": "{api_key}"\n}', success_path: '', success_values: '', id_path: '', error_path: '', balance_url: '', balance_path: '', status_url: '', status_path: '', dlr_id_field: '', dlr_status_field: '', delivered_values: 'delivered', failed_values: 'failed,undelivered' },
    bulksmsbd: { name: 'BulkSMSBD', driver: 'http', api_url: 'http://bulksmsbd.net/api/smsapi', http_method: 'GET', body_format: 'query', auth: 'none', params: '{\n  "api_key": "{api_key}",\n  "type": "text",\n  "number": "{to}",\n  "senderid": "{sender}",\n  "message": "{message}"\n}', success_path: 'response_code', success_values: '202', id_path: '', error_path: 'error_message', balance_url: 'http://bulksmsbd.net/api/getBalanceApi?api_key={api_key}', balance_path: 'balance' },
    twilio: { name: 'Twilio', driver: 'http', api_url: 'https://api.twilio.com/2010-04-01/Accounts/YOUR_ACCOUNT_SID/Messages.json', http_method: 'POST', body_format: 'form', auth: 'basic', params: '{\n  "To": "+{to}",\n  "From": "{sender}",\n  "Body": "{message}"\n}', success_path: 'status', success_values: 'queued,accepted,sending,sent,delivered', id_path: 'sid', error_path: 'message', dlr_id_field: 'MessageSid', dlr_status_field: 'MessageStatus', delivered_values: 'delivered', failed_values: 'failed,undelivered' },
    log: { name: 'Test gateway (sends nothing)', driver: 'log', api_url: '' },
}

const editing = ref(null)
const preset = ref('custom')
const blank = () => ({ ...PRESETS.custom, price_per_segment: 0, rate_per_minute: 120, is_active: true, sender_id: '', api_key: '', api_secret: '' })
const form = useForm(blank())
const open = (g = null) => {
    form.clearErrors()
    const src = g ? { ...blank(), ...Object.fromEntries(Object.keys(blank()).map((k) => [k, g[k] ?? ''])), api_key: '', api_secret: '' } : blank()
    Object.assign(form, src)
    preset.value = 'custom'
    editing.value = g || {}
}
const usePreset = () => Object.assign(form, { ...blank(), ...PRESETS[preset.value] })
const save = () => {
    const done = { preserveScroll: true, onSuccess: () => { editing.value = null } }
    editing.value.id ? form.put(route('sms.setup.update', editing.value.id), done) : form.post(route('sms.setup.store'), done)
}
const post = (name, id, data = {}) => router.post(route(name, id), data, { preserveScroll: true, preserveState: true })
const remove = (g) => { if (confirm(`Delete the gateway "${g.name}"?`)) router.delete(route('sms.setup.destroy', g.id), { preserveScroll: true, preserveState: true }) }
const copy = (t) => navigator.clipboard?.writeText(t)

// test message
const testing = ref(null)
const test = useForm({ phone: '', message: 'Test message.' })
const sendTest = () => test.post(route('sms.setup.test', testing.value.id), { preserveScroll: true, onSuccess: () => { testing.value = null } })

// rules
const drafts = reactive({})
const make = (r) => ({ is_active: r.is_active, template_id: r.template_id, send_after: r.settings?.send_after ?? null, day_of_month: r.settings?.day_of_month ?? null, min_due: r.settings?.min_due ?? null, skip_bulk_over: r.settings?.skip_bulk_over ?? null })
const sync = () => props.rules.forEach((r) => { drafts[r.id] = make(r) })
sync()
watch(() => props.rules, sync)
const draft = (r) => drafts[r.id] ?? make(r)
const saveRule = (r) => router.put(route('sms.setup.rules.update', r.id), { ...draft(r) }, { preserveScroll: true, preserveState: true, onSuccess: sync })
const flip = (r) => { draft(r).is_active = !draft(r).is_active; saveRule(r) }
</script>

<template>
    <Frame title="SMS Setup" subtitle="Gateways, the automatic messages, and what changed." :tabs="tabs">
        <template #actions><button v-if="tab === 'gateways' && can.setup" type="button" :class="primary" @click="open()">+ Add gateway</button></template>

        <div v-if="tab === 'gateways'" class="grid gap-3 lg:grid-cols-2">
            <article v-for="g in gateways" :key="g.id" :class="[panel, 'p-4', g.is_active ? '' : 'opacity-60']">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0"><h2 class="font-semibold">{{ g.name }} <span v-if="g.is_default" class="ml-1 rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">Default</span></h2>
                        <p class="truncate text-xs text-slate-500">{{ g.driver === 'log' ? 'Test gateway: nothing is really sent' : g.api_url }}</p></div>
                    <span :class="['flex-none rounded-full px-2.5 py-1 text-xs font-semibold', g.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600']">{{ g.is_active ? 'On' : 'Off' }}</span>
                </div>
                <dl class="mt-3 grid grid-cols-2 gap-2 text-xs text-slate-500">
                    <div>Sender ID: <b class="text-slate-700 dark:text-slate-300">{{ g.sender_id || '—' }}</b></div><div>Price per SMS part: <b class="text-slate-700 dark:text-slate-300">{{ cost(g.price_per_segment) }}</b></div>
                    <div>Key: <b class="text-slate-700 dark:text-slate-300">{{ g.has_key ? 'saved' : 'not set' }}</b> · Secret: <b class="text-slate-700 dark:text-slate-300">{{ g.has_secret ? 'saved' : 'not set' }}</b></div>
                    <div>Balance: <b class="text-slate-700 dark:text-slate-300">{{ g.balance === null ? 'unknown' : cost(g.balance) }}</b><span v-if="g.balance_checked_at"> ({{ g.balance_checked_at }})</span></div>
                </dl>
                <p v-if="g.receipt_url" class="mt-2 break-all text-xs text-slate-500">Delivery receipt address (give it to the provider): <button type="button" class="text-brand-700 underline dark:text-brand-300" @click="copy(g.receipt_url)">copy</button><br /><span class="font-mono">{{ g.receipt_url }}</span></p>
                <div v-if="can.setup" class="mt-3 flex flex-wrap gap-1.5">
                    <button type="button" :class="small" @click="open(g)">Edit</button>
                    <button v-if="!g.is_default && g.is_active" type="button" :class="small" @click="post('sms.setup.default', g.id)">Make default</button>
                    <button type="button" :class="small" @click="post('sms.setup.balance', g.id)">Check balance</button>
                    <button type="button" :class="small" @click="test.reset(); testing = g">Send test SMS</button>
                    <button type="button" :class="[small, 'ml-auto text-red-700']" @click="remove(g)">Delete</button>
                </div>
            </article>
            <p v-if="!gateways.length" class="rounded-lg border border-dashed border-slate-300 px-4 py-10 text-center text-sm text-slate-500 lg:col-span-2 dark:border-slate-700">No gateway yet. Add one to start sending.</p>
        </div>

        <div v-else-if="tab === 'rules'" class="grid gap-3 lg:grid-cols-2">
            <article v-for="r in rules" :key="r.id" :class="[panel, 'p-4']">
                <div class="flex items-start justify-between gap-2"><div><h2 class="font-semibold">{{ r.name }}</h2><p class="text-xs text-slate-500">{{ r.about }}</p></div>
                    <button v-if="can.setup" type="button" :class="['flex-none rounded-full px-3 py-1 text-xs font-semibold', draft(r).is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600']" @click="flip(r)">{{ draft(r).is_active ? 'On' : 'Off' }}</button></div>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <label class="sm:col-span-2"><span :class="label">Template</span><select v-model="draft(r).template_id" :disabled="!can.setup" :class="select"><option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
                    <label v-if="draft(r).send_after !== null"><span :class="label">Send after (time of day)</span><input v-model="draft(r).send_after" type="time" :disabled="!can.setup" :class="input" /></label>
                    <label v-if="draft(r).day_of_month !== null"><span :class="label">Day of the month</span><input v-model="draft(r).day_of_month" type="number" min="1" max="28" :disabled="!can.setup" :class="input" /></label>
                    <label v-if="draft(r).min_due !== null"><span :class="label">Only if the due is at least</span><input v-model="draft(r).min_due" type="number" min="0" step="0.01" :disabled="!can.setup" :class="input" /></label>
                    <label v-if="draft(r).skip_bulk_over !== null"><span :class="label">Treat more than this many at once as an import (send nothing)</span><input v-model="draft(r).skip_bulk_over" type="number" min="1" :disabled="!can.setup" :class="input" /></label>
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ r.enabled_at ? 'On since ' + r.enabled_at + '. ' : '' }}{{ r.last_run ? 'Last checked ' + r.last_run + '.' : 'Not checked yet.' }}</p>
                <div v-if="can.setup" class="mt-2 flex justify-end"><button type="button" :class="small" @click="saveRule(r)">Save</button></div>
            </article>
        </div>

        <div v-else :class="[panel, 'divide-y divide-slate-100 dark:divide-slate-800']">
            <div v-for="h in history.data" :key="h.id" class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm"><span><b>{{ h.gateway }}</b> {{ h.action }}<span v-if="h.changes?.length" class="text-xs text-slate-500"> ({{ h.changes.join(', ') }})</span></span><span class="text-xs text-slate-500">{{ h.by || 'system' }} · {{ h.at }}</span></div>
            <p v-if="!history.data.length" class="px-4 py-10 text-center text-sm text-slate-500">No change yet.</p>
        </div>
        <Pager v-if="history" :page="history" />

        <Modal v-if="editing" :title="editing.id ? 'Edit gateway' : 'Add gateway'" wide @close="editing = null">
            <form @submit.prevent="save">
                <div v-if="!editing.id" class="mb-3 flex flex-wrap items-end gap-2"><label class="flex-1"><span :class="label">Start from</span><select v-model="preset" :class="select" @change="usePreset"><option value="custom">Any HTTP gateway (fill in)</option><option value="bulksmsbd">BulkSMSBD</option><option value="twilio">Twilio</option><option value="log">Test gateway (sends nothing)</option></select></label></div>
                <p v-if="!editing.id && preset !== 'custom' && preset !== 'log'" class="mb-3 rounded bg-amber-50 p-2 text-xs text-amber-800">This is a starting point. Check every field against your provider's own documentation before using it.</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label><span :class="label">Name *</span><input v-model="form.name" required maxlength="80" :class="input" /><span v-if="form.errors.name" class="text-xs text-red-600">{{ form.errors.name }}</span></label>
                    <label><span :class="label">Sender ID</span><input v-model="form.sender_id" maxlength="30" :class="input" /></label>
                    <template v-if="form.driver === 'http'">
                        <label class="sm:col-span-2"><span :class="label">API address (URL) *</span><input v-model="form.api_url" type="url" maxlength="500" :class="input" /><span v-if="form.errors.api_url" class="text-xs text-red-600">{{ form.errors.api_url }}</span></label>
                        <label><span :class="label">API key {{ editing.id && editing.has_key ? '(saved: leave blank to keep)' : '' }}</span><input v-model="form.api_key" type="password" autocomplete="new-password" maxlength="500" :class="input" /></label>
                        <label><span :class="label">API secret / password {{ editing.id && editing.has_secret ? '(saved: leave blank to keep)' : '' }}</span><input v-model="form.api_secret" type="password" autocomplete="new-password" maxlength="500" :class="input" /></label>
                        <label><span :class="label">Method</span><select v-model="form.http_method" :class="select"><option>POST</option><option>GET</option></select></label>
                        <label><span :class="label">Fields are sent as</span><select v-model="form.body_format" :class="select"><option value="form">Form</option><option value="json">JSON</option><option value="query">Address (query)</option></select></label>
                        <label><span :class="label">Login by</span><select v-model="form.auth" :class="select"><option value="none">Fields only</option><option value="basic">Key + secret (Basic)</option><option value="bearer">Key as Bearer token</option></select></label>
                        <label class="sm:col-span-2"><span :class="label">Fields to send (JSON) — use {to} {message} {sender} {api_key} {secret}</span><textarea v-model="form.params" rows="6" :class="[area, 'font-mono text-xs']"></textarea><span v-if="form.errors.params" class="text-xs text-red-600">{{ form.errors.params }}</span></label>
                        <label><span :class="label">Accepted when this answer field…</span><input v-model="form.success_path" placeholder="e.g. response_code" :class="input" /></label>
                        <label><span :class="label">…is one of (comma separated)</span><input v-model="form.success_values" placeholder="e.g. 202" :class="input" /></label>
                        <label><span :class="label">Provider message ID is in field</span><input v-model="form.id_path" placeholder="e.g. message_id" :class="input" /></label>
                        <label><span :class="label">Error text is in field</span><input v-model="form.error_path" :class="input" /></label>
                        <label class="sm:col-span-2"><span :class="label">Balance address (optional)</span><input v-model="form.balance_url" type="url" :class="input" /></label>
                        <label><span :class="label">Balance is in field</span><input v-model="form.balance_path" :class="input" /></label>
                        <div></div>
                        <label class="sm:col-span-2"><span :class="label">Status check address (optional, use {id})</span><input v-model="form.status_url" type="url" :class="input" /></label>
                        <label><span :class="label">State is in field</span><input v-model="form.status_path" :class="input" /></label>
                        <div></div>
                        <label><span :class="label">Delivery receipt: message ID field</span><input v-model="form.dlr_id_field" :class="input" /></label>
                        <label><span :class="label">Delivery receipt: status field</span><input v-model="form.dlr_status_field" :class="input" /></label>
                        <label><span :class="label">These words mean delivered</span><input v-model="form.delivered_values" :class="input" /></label>
                        <label><span :class="label">These words mean failed</span><input v-model="form.failed_values" :class="input" /></label>
                    </template>
                    <label><span :class="label">Price of one SMS part *</span><input v-model="form.price_per_segment" type="number" min="0" step="0.0001" required :class="input" /></label>
                    <label><span :class="label">Most per minute *</span><input v-model="form.rate_per_minute" type="number" min="1" required :class="input" /></label>
                    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" /> Switched on</label>
                </div>
                <div class="mt-5 flex justify-end gap-2"><button type="button" :class="plain" @click="editing = null">Cancel</button><button type="submit" :class="primary" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Save' }}</button></div>
            </form>
        </Modal>

        <Modal v-if="testing" :title="'Test SMS through ' + testing.name" @close="testing = null">
            <form class="grid gap-3" @submit.prevent="sendTest">
                <label><span :class="label">Mobile number *</span><input v-model="test.phone" required maxlength="30" placeholder="01XXXXXXXXX" :class="input" /><span v-if="test.errors.phone" class="text-xs text-red-600">{{ test.errors.phone }}</span></label>
                <label><span :class="label">Message</span><textarea v-model="test.message" rows="3" maxlength="500" :class="area"></textarea></label>
                <div class="flex justify-end gap-2"><button type="button" :class="plain" @click="testing = null">Cancel</button><button type="submit" :class="primary" :disabled="test.processing">{{ test.processing ? 'Sending…' : 'Send' }}</button></div>
            </form>
        </Modal>
    </Frame>
</template>
