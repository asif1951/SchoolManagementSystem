<script setup>
import Frame from '@/Components/Sms/Frame.vue'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'
import { STATUS, cost } from '@/sms/text'
import { panel, primary, plain } from '@/library/ui'

const props = defineProps({ cards: Object, balance: Object, chart: Array, gateways: Array, recent: Array, rules: Array, hasGateway: Boolean, can: Object })
const max = computed(() => Math.max(1, ...props.chart.map((c) => c.total)))
const h = (v) => ({ height: Math.max(v ? 3 : 0, (v / max.value) * 100) + '%' })
const tiles = computed(() => [
    ['Total SMS', props.cards.total, 'text-slate-900 dark:text-white'], ['Delivered', props.cards.delivered, 'text-emerald-600'], ['Accepted, awaiting receipt', props.cards.accepted, 'text-blue-600'],
    ['Failed', props.cards.failed, 'text-red-600'], ['Waiting', props.cards.pending, 'text-amber-600'], ['Scheduled', props.cards.scheduled, 'text-violet-600'],
    ['Segments used', props.cards.segments, 'text-slate-900 dark:text-white'], ['Estimated cost', cost(props.cards.cost), 'text-slate-900 dark:text-white'],
])
const rate = (g) => (g.total ? Math.round((g.delivered / g.total) * 100) : 0)
</script>

<template>
    <Frame title="SMS Dashboard" subtitle="What was sent, what reached people and what failed.">
        <template #actions>
            <Link v-if="can.send" :href="route('sms.send.create')" :class="primary">Send SMS</Link>
            <Link :href="route('sms.report.index')" :class="plain">Report</Link>
        </template>

        <div v-if="!hasGateway" class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-800">
            No SMS gateway is switched on yet, so nothing can be sent. <Link :href="route('sms.setup.index')" class="font-semibold underline">Set one up</Link>.
        </div>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <div v-for="t in tiles" :key="t[0]" :class="[panel, 'p-4']"><p class="text-xs text-slate-500">{{ t[0] }}</p><p :class="['mt-1 text-2xl font-semibold tabular-nums', t[2]]">{{ t[1] }}</p></div>
            <div :class="[panel, 'col-span-2 p-4 md:col-span-4']"><p class="text-xs text-slate-500">Balance of the default gateway</p>
                <p v-if="balance" class="mt-1 text-lg font-semibold">{{ balance.gateway }}: <span class="tabular-nums">{{ balance.value === null ? 'not checked yet' : cost(balance.value) }}</span> <span v-if="balance.at" class="text-xs font-normal text-slate-500">checked {{ balance.at }}</span></p>
                <p v-else class="mt-1 text-sm text-slate-500">No default gateway.</p></div>
        </div>

        <div class="mt-4 grid gap-4 lg:grid-cols-3">
            <section :class="[panel, 'p-4 lg:col-span-2']">
                <h2 class="mb-3 text-sm font-semibold">Messages per month</h2>
                <div class="flex h-44 items-end gap-3">
                    <div v-for="c in chart" :key="c.month" class="flex h-full min-w-0 flex-1 flex-col justify-end">
                        <div class="flex h-full items-end justify-center"><div class="flex w-full max-w-12 flex-col justify-end overflow-hidden rounded-t bg-slate-200 dark:bg-slate-700" :style="h(c.total)" :title="c.total + ' messages'"><div class="bg-emerald-500" :style="{ height: c.total ? (c.delivered / c.total) * 100 + '%' : 0 }"></div><div class="bg-red-500" :style="{ height: c.total ? (c.failed / c.total) * 100 + '%' : 0 }"></div></div></div>
                        <p class="mt-1 text-center text-xs text-slate-500">{{ c.month }}<span class="block font-semibold text-slate-700 dark:text-slate-300">{{ c.total }}</span></p>
                    </div>
                </div>
                <p class="mt-2 text-xs text-slate-500"><i class="inline-block h-2 w-2 rounded-sm bg-emerald-500"></i> Delivered <i class="ml-3 inline-block h-2 w-2 rounded-sm bg-red-500"></i> Failed <i class="ml-3 inline-block h-2 w-2 rounded-sm bg-slate-300"></i> Other</p>
            </section>
            <section :class="[panel, 'p-4']">
                <h2 class="mb-3 text-sm font-semibold">Gateways</h2>
                <p v-if="!gateways.length" class="text-sm text-slate-500">Nothing sent yet.</p>
                <ul v-else class="space-y-3 text-sm"><li v-for="g in gateways" :key="g.name"><div class="flex justify-between"><span class="truncate font-medium">{{ g.name }}</span><span class="tabular-nums text-slate-500">{{ g.total }}</span></div>
                    <div class="mt-1 h-2 overflow-hidden rounded bg-slate-200 dark:bg-slate-700"><div class="h-full bg-emerald-500" :style="{ width: rate(g) + '%' }"></div></div>
                    <p class="mt-0.5 text-xs text-slate-500">{{ g.delivered }} delivered · {{ g.accepted }} accepted · {{ g.failed }} failed</p></li></ul>
                <h2 class="mb-2 mt-5 text-sm font-semibold">Automatic messages</h2>
                <ul class="space-y-1 text-sm"><li v-for="r in rules" :key="r.id" class="flex justify-between"><span>{{ r.name }}</span><span :class="r.is_active ? 'text-emerald-600' : 'text-slate-400'">{{ r.is_active ? 'On' : 'Off' }}</span></li></ul>
            </section>
        </div>

        <section :class="[panel, 'mt-4 p-4']">
            <h2 class="mb-3 text-sm font-semibold">Recent messages</h2>
            <p v-if="!recent.length" class="text-sm text-slate-500">Nothing sent yet.</p>
            <div v-else class="overflow-x-auto"><table class="w-full text-sm"><tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="m in recent" :key="m.id" class="whitespace-nowrap"><td class="py-2 pr-3 font-mono text-xs text-slate-500">#{{ m.id }}</td><td class="pr-3">{{ m.recipient }}</td><td class="pr-3 text-slate-500">{{ m.phone }}</td><td class="pr-3 text-xs">{{ m.category }}</td><td class="pr-3 text-slate-500">{{ m.at }}</td>
                    <td><span :class="['rounded-full px-2 py-0.5 text-xs font-semibold', STATUS[m.status][1]]">{{ STATUS[m.status][0] }}</span></td></tr></tbody></table></div>
        </section>
    </Frame>
</template>
