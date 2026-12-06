<script setup>
import Frame from '@/Components/Library/Frame.vue'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'
import { KIND, STATUS_CLASS, money, panel, small } from '@/library/ui'

const props = defineProps({ scope: String, titles: Number, copies: Number, cards: Object, chart: Array, recent: Array, low: Array, pending: Number, can: Object })
const school = computed(() => props.scope === 'school')

const cards = computed(() => school.value ? [
    ['Total books (titles)', props.titles, 'text-slate-900'], ['Available copies', props.copies, 'text-emerald-600'], ['Distributed', props.cards.distributed, 'text-blue-600'],
    ['Returned', props.cards.returned, 'text-emerald-600'], ['Damaged / lost', props.cards.damaged + props.cards.lost, 'text-red-600'], ['With students now', props.cards.with_students, 'text-amber-600'],
] : [
    ['Book stock (copies)', props.copies, 'text-slate-900'], ['Stock value', money(props.cards.stock_value), 'text-slate-900'], ['Total purchase', money(props.cards.purchases), 'text-blue-600'], ['Total sales', money(props.cards.sales), 'text-emerald-600'],
    ['Total income', money(props.cards.income), 'text-emerald-600'], ['Total expenses', money(props.cards.expense), 'text-red-600'], ['Outstanding dues', money(props.cards.due), 'text-amber-600'],
    [props.cards.net >= 0 ? 'Net profit' : 'Net loss', money(Math.abs(props.cards.net)), props.cards.net >= 0 ? 'text-emerald-600' : 'text-red-600'],
])
const max = computed(() => Math.max(1, ...(school.value ? props.chart.map((c) => c.value) : props.chart.flatMap((c) => [c.sales, c.purchases]))))
const bar = (v) => ({ height: Math.max(2, (v / max.value) * 100) + '%' })
const r = (n, p = {}) => route(n, { scope: props.scope, ...p })
</script>

<template>
    <Frame :scope="scope" title="Dashboard" :subtitle="school ? 'Free books for students: stock and distribution at a glance.' : 'The school bookshop: stock, sales, money and profit.'">
        <template #actions>
            <Link v-if="school && can.manage" :href="route('lib.dist')" class="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">Give books</Link>
            <Link v-if="!school && can.manage" :href="route('lib.trades.create', 'sale')" class="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">New sale</Link>
            <Link v-if="pending" :href="route('lib.transfers', { status: 'pending' })" class="rounded-md bg-amber-100 px-3 py-2 text-sm font-semibold text-amber-800">{{ pending }} transfer(s) waiting</Link>
        </template>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <div v-for="c in cards" :key="c[0]" :class="[panel, 'p-4']"><p class="text-xs text-slate-500">{{ c[0] }}</p><p :class="['mt-1 text-2xl font-semibold tabular-nums', c[2]]">{{ c[1] }}</p></div>
        </div>

        <div class="mt-4 grid gap-4 lg:grid-cols-3">
            <section :class="[panel, 'p-4 lg:col-span-2']">
                <h2 class="mb-3 text-sm font-semibold">{{ school ? 'Books given, by class' : 'Sales and purchases, last six months' }}</h2>
                <p v-if="!chart.length" class="py-10 text-center text-sm text-slate-500">Nothing to show yet.</p>
                <div v-else class="flex h-48 items-end gap-3">
                    <div v-for="c in chart" :key="c.label || c.month" class="flex h-full min-w-0 flex-1 flex-col justify-end">
                        <div class="flex h-full items-end justify-center gap-1">
                            <template v-if="school"><div class="w-full max-w-10 rounded-t bg-emerald-500" :style="bar(c.value)" :title="c.value"></div></template>
                            <template v-else><div class="w-1/2 max-w-6 rounded-t bg-emerald-500" :style="bar(c.sales)" :title="'Sales ' + money(c.sales)"></div><div class="w-1/2 max-w-6 rounded-t bg-blue-500" :style="bar(c.purchases)" :title="'Purchases ' + money(c.purchases)"></div></template>
                        </div>
                        <p class="mt-1 truncate text-center text-xs text-slate-500">{{ c.label || c.month }}<span v-if="school" class="block font-semibold text-slate-700 dark:text-slate-300">{{ c.value }}</span></p>
                    </div>
                </div>
                <p v-if="!school" class="mt-2 text-xs text-slate-500"><span class="mr-3"><i class="inline-block h-2 w-2 rounded-sm bg-emerald-500"></i> Sales</span><i class="inline-block h-2 w-2 rounded-sm bg-blue-500"></i> Purchases</p>
            </section>

            <section :class="[panel, 'p-4']">
                <h2 class="mb-3 text-sm font-semibold">Low stock</h2>
                <p v-if="!low.length" class="text-sm text-slate-500">Every book is well stocked.</p>
                <ul v-else class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    <li v-for="b in low" :key="b.id" class="flex items-center justify-between gap-2 py-2"><span class="min-w-0 truncate">{{ b.title }}</span><span :class="['flex-none rounded-full px-2 py-0.5 text-xs font-semibold', b.stock ? 'bg-amber-100 text-amber-700' : 'bg-red-100 text-red-700']">{{ b.stock ? b.stock + ' left' : 'Out' }}</span></li>
                </ul>
                <Link :href="r('lib.books', { stock: 'low' })" :class="[small, 'mt-3 inline-block']">All low-stock books</Link>
            </section>
        </div>

        <section :class="[panel, 'mt-4 p-4']">
            <h2 class="mb-3 text-sm font-semibold">{{ school ? 'Recent distribution' : 'Recent transactions' }}</h2>
            <p v-if="!recent.length" class="text-sm text-slate-500">Nothing recorded yet.</p>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <tr v-for="x in recent" :key="x.id" class="whitespace-nowrap">
                            <td class="py-2 pr-3 font-mono text-xs text-slate-500">{{ x.no }}</td><td class="pr-3 text-slate-500">{{ x.date }}</td>
                            <template v-if="school"><td class="pr-3">{{ x.student }}</td><td class="pr-3">{{ x.book }}</td><td><span :class="['rounded-full px-2 py-0.5 text-xs font-semibold', STATUS_CLASS[x.status]]">{{ x.status }}</span></td></template>
                            <template v-else><td class="pr-3">{{ KIND[x.kind] }}</td><td class="pr-3">{{ x.party || '' }}</td><td :class="['text-right font-semibold tabular-nums', x.direction === 'in' ? 'text-emerald-600' : 'text-red-600']">{{ x.direction === 'in' ? '+' : '−' }}{{ money(x.amount) }}</td></template>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </Frame>
</template>
