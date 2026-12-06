<script setup>
import Frame from '@/Components/Sms/Frame.vue'
import Modal from '@/Components/Library/Modal.vue'
import Pager from '@/Components/Pager.vue'
import { router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useLibFilters } from '@/library/filters'
import { STATUS, cost } from '@/sms/text'
import { input, label, panel, select, small, plain } from '@/library/ui'

const props = defineProps({ tab: String, filters: Object, statuses: Object, gateways: Array, categories: Array, page: Object, summary: Object, totals: Object, can: Object })
const f = useLibFilters('sms.report.index', {}, props.filters)
const tabs = computed(() => [{ label: 'SMS history', href: route('sms.report.index', { ...query.value, tab: 'history' }), active: props.tab === 'history' }, { label: 'Summaries', href: route('sms.report.index', { ...query.value, tab: 'summary' }), active: props.tab === 'summary' }])
const query = computed(() => Object.fromEntries(Object.entries(f).filter(([k, v]) => v !== '' && v !== null && k !== 'tab')))
const exportUrl = computed(() => route('sms.report.export', query.value))
const t = computed(() => props.totals ?? props.summary?.totals)

const tiles = computed(() => t.value ? [['Total SMS', t.value.total], ['Sent to the gateway', t.value.sent], ['Delivered', t.value.delivered], ['Failed', t.value.failed], ['Waiting', t.value.pending], ['Scheduled', t.value.scheduled], ['SMS parts', t.value.segments], ['Estimated cost', cost(t.value.cost)]] : [])

const detail = ref(null)
const open = async (m) => {
    detail.value = { ...m, loading: true }
    const { data } = await window.axios.get(route('sms.report.show', m.id))
    detail.value = data
}
const act = (name, m) => router.post(route(name, m.id), {}, { preserveScroll: true, preserveState: true, onSuccess: () => { detail.value = null } })
const groups = computed(() => props.summary ? [['By gateway', props.summary.gateway], ['By category', props.summary.category], ['By template', props.summary.template], ['By date', props.summary.date], ['By recipient (top 20)', props.summary.recipient]] : [])
</script>

<template>
    <Frame title="SMS Report" subtitle="Delivered means the mobile network confirmed it. Accepted only means the gateway took it." :tabs="tabs">
        <template #actions><a :href="exportUrl" :class="plain">Excel (CSV)</a></template>

        <div v-if="tiles.length" class="mb-3 grid grid-cols-2 gap-3 md:grid-cols-4"><div v-for="x in tiles" :key="x[0]" :class="[panel, 'p-3']"><p class="text-xs text-slate-500">{{ x[0] }}</p><p class="text-xl font-semibold tabular-nums">{{ x[1] }}</p></div></div>

        <section :class="[panel, 'mb-3 grid grid-cols-2 gap-3 p-4 md:grid-cols-6']">
            <div class="col-span-2"><label :class="label" for="rs">Search name, number, text, provider ID</label><input id="rs" v-model="f.search" type="search" :class="input" /></div>
            <div><label :class="label" for="rst">Status</label><select id="rst" v-model="f.status" :class="select"><option value="">All</option><option v-for="(n, k) in statuses" :key="k" :value="k">{{ n }}</option></select></div>
            <div><label :class="label" for="rc">Category</label><select id="rc" v-model="f.category" :class="select"><option value="">All</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select></div>
            <div><label :class="label" for="rg">Gateway</label><select id="rg" v-model="f.gateway" :class="select"><option value="">All</option><option v-for="g in gateways" :key="g.id" :value="g.id">{{ g.name }}</option></select></div>
            <div class="grid grid-cols-2 gap-2"><div><label :class="label" for="rf">From</label><input id="rf" v-model="f.from" type="date" :class="input" /></div><div><label :class="label" for="rt">To</label><input id="rt" v-model="f.to" type="date" :class="input" /></div></div>
        </section>

        <div v-if="tab === 'history'">
            <div :class="[panel, 'overflow-x-auto']">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800/50"><tr><th class="px-3 py-2">ID</th><th class="px-3 py-2">Recipient</th><th class="px-3 py-2">Message</th><th class="px-3 py-2">Category</th><th class="px-3 py-2">Gateway</th><th class="px-3 py-2">Sent</th><th class="px-3 py-2 text-right">Cost</th><th class="px-3 py-2">Status</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <tr v-for="m in page.data" :key="m.id" class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40" @click="open(m)">
                            <td class="whitespace-nowrap px-3 py-2 font-mono text-xs">#{{ m.id }}</td><td class="px-3 py-2"><p class="font-medium">{{ m.recipient }}</p><p class="text-xs text-slate-500">{{ m.phone }}</p></td>
                            <td class="max-w-xs px-3 py-2"><p class="line-clamp-2 text-xs">{{ m.body }}</p></td><td class="whitespace-nowrap px-3 py-2 text-xs">{{ m.category || '—' }}</td><td class="whitespace-nowrap px-3 py-2 text-xs">{{ m.gateway || '—' }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-xs text-slate-500">{{ m.sent_at || m.scheduled_at || m.created_at }}</td><td class="px-3 py-2 text-right tabular-nums">{{ cost(m.cost) }}</td>
                            <td class="whitespace-nowrap px-3 py-2"><span :class="['rounded-full px-2 py-0.5 text-xs font-semibold', STATUS[m.status][1]]">{{ STATUS[m.status][0] }}</span></td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="!page.data.length" class="px-4 py-10 text-center text-sm text-slate-500">No message matches.</p>
            </div>
            <Pager :page="page" />
        </div>

        <div v-else class="grid gap-4 lg:grid-cols-2">
            <section v-for="[title, rows] in groups" :key="title" :class="[panel, 'overflow-x-auto p-4']">
                <h2 class="mb-2 text-sm font-semibold">{{ title }}</h2>
                <table class="w-full text-sm"><thead class="text-left text-xs text-slate-500"><tr><th class="py-1"></th><th class="py-1 text-right">Total</th><th class="py-1 text-right">Delivered</th><th class="py-1 text-right">Failed</th><th class="py-1 text-right">Parts</th><th class="py-1 text-right">Cost</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800"><tr v-for="(r, i) in rows" :key="i"><td class="max-w-[12rem] truncate py-1.5">{{ r.label }}</td><td class="text-right tabular-nums">{{ r.total }}</td><td class="text-right tabular-nums">{{ r.delivered }}</td><td class="text-right tabular-nums">{{ r.failed }}</td><td class="text-right tabular-nums">{{ r.segments }}</td><td class="text-right tabular-nums">{{ cost(r.cost) }}</td></tr></tbody></table>
                <p v-if="!rows.length" class="py-4 text-center text-sm text-slate-500">Nothing in this period.</p>
            </section>
        </div>

        <Modal v-if="detail" :title="'SMS #' + detail.id" wide @close="detail = null">
            <p v-if="detail.loading" class="text-sm text-slate-500">Loading…</p>
            <template v-else>
                <div class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                    <p>To: <b>{{ detail.recipient }}</b> · {{ detail.phone }}</p><p>Status: <span :class="['rounded-full px-2 py-0.5 text-xs font-semibold', STATUS[detail.status][1]]">{{ STATUS[detail.status][0] }}</span></p>
                    <p>Category: {{ detail.category || '—' }}</p><p>Template: {{ detail.template || 'typed message' }}</p><p>Gateway: {{ detail.gateway || '—' }}</p><p>Provider message ID: <span class="font-mono text-xs">{{ detail.provider_id || '—' }}</span></p>
                    <p>Created: {{ detail.created_at }}</p><p>Sent: {{ detail.sent_at || '—' }}</p><p>Delivered: {{ detail.delivered_at || '—' }}</p><p>Scheduled for: {{ detail.scheduled_at || '—' }}</p>
                    <p>Parts: {{ detail.segments }} · Cost: {{ cost(detail.cost) }}</p><p>Attempts: {{ detail.attempts }} · By: {{ detail.by || detail.source }}</p>
                </div>
                <p class="mt-3 whitespace-pre-wrap break-words rounded-md bg-slate-50 p-3 text-sm dark:bg-slate-800">{{ detail.body }}</p>
                <p v-if="detail.error" class="mt-2 text-sm text-red-600">{{ detail.error }}</p>
                <h3 class="mb-1 mt-4 text-sm font-semibold">What the gateway answered</h3>
                <p v-if="!detail.logs.length" class="text-xs text-slate-500">Nothing recorded.</p>
                <ul v-else class="max-h-48 space-y-1 overflow-auto text-xs"><li v-for="(l, i) in detail.logs" :key="i" class="rounded bg-slate-50 p-2 font-mono dark:bg-slate-800"><span class="text-slate-500">{{ l.at }} · {{ l.kind }}{{ l.http ? ' · HTTP ' + l.http : '' }}</span><br />{{ l.summary }}</li></ul>
                <div class="mt-4 flex justify-end gap-2"><button v-if="can.send && detail.status === 'failed'" type="button" :class="small" @click="act('sms.report.retry', detail)">Try again</button><button v-if="can.send && ['scheduled', 'pending'].includes(detail.status)" type="button" :class="[small, 'text-red-700']" @click="act('sms.report.cancel', detail)">Cancel this message</button><button type="button" :class="plain" @click="detail = null">Close</button></div>
            </template>
        </Modal>
    </Frame>
</template>
