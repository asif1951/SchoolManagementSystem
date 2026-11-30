<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({ left: Array, person: Object, can: Object })
const owes = computed(() => props.person?.net.startsWith('-'))
</script>

<template>
    <Shell title="Final Settlement" subtitle="What is still open between the school and someone who has left.">
        <template #actions><template v-if="person"><Link :href="route('pay.settlement')" class="btn">← Everyone</Link><a :href="route('pay.settlement.print', person.id)" target="_blank" class="btn btn-primary">🖨 Print / PDF</a></template></template>
        <template v-if="person">
            <p class="mb-3 text-sm"><b class="text-base">{{ person.name }}</b> · {{ person.uid }} · {{ person.status }}<template v-if="person.left_on"> since {{ person.left_on }}</template></p>
            <div class="mb-4 rounded-lg border-2 p-4 text-sm" :class="owes ? 'border-orange-500 bg-orange-50 text-orange-900' : 'border-brand-600 bg-white dark:bg-slate-900'">
                {{ owes ? 'The employee owes the school' : 'The school owes the employee' }} <b class="ml-2 text-xl tabular-nums">৳ {{ person.net.replace('-', '') }}</b>
                <p class="mt-1 text-slate-600 dark:text-slate-400">Salary due ৳ {{ person.salary_due }} less advances and loans ৳ {{ person.loan_due }}.</p>
            </div>
            <p v-if="person.waiting.length" class="mb-3 rounded-md bg-yellow-50 p-3 text-sm text-yellow-900">Not yet approved and not counted: {{ person.waiting.join('; ') }}.</p>
            <div class="grid gap-4 lg:grid-cols-2">
                <section class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="px-4 pt-3 font-semibold">Salary not yet paid</h2>
                    <table class="data-table"><tbody><tr v-for="s in person.salary" :key="s.sheet"><td><Link :href="route('pay.sheet', s.sheet)" class="font-medium text-brand-700 hover:underline">{{ s.title }}</Link></td><td class="text-right tabular-nums">{{ s.due }}</td></tr><tr v-if="!person.salary.length"><td class="text-slate-500">None.</td></tr></tbody></table>
                </section>
                <section class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="px-4 pt-3 font-semibold">Advances and loans outstanding</h2>
                    <table class="data-table"><tbody><tr v-for="l in person.loans" :key="l.id"><td class="capitalize">{{ l.type }}<span class="block text-xs text-slate-500">{{ l.date }} · {{ l.reason }}</span></td><td class="text-right tabular-nums">{{ l.balance }}</td></tr><tr v-if="!person.loans.length"><td class="text-slate-500">None.</td></tr></tbody></table>
                    <p v-if="person.loans.length && can.manage" class="px-4 pb-3 text-sm"><Link :href="route('pay.loans')" class="font-medium text-brand-700 hover:underline">Take a repayment under Advance / Loan →</Link></p>
                </section>
            </div>
        </template>
        <div v-else class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[640px]"><thead><tr><th>Name</th><th>Left</th><th class="text-right">Salary not paid</th><th class="text-right">Advance outstanding</th><th /></tr></thead>
                <tbody><tr v-for="e in left" :key="e.id"><td><b>{{ e.name }}</b><span class="block text-xs text-slate-500">{{ e.uid }}</span></td><td>{{ e.status }}<span class="block text-xs text-slate-500">{{ e.left_on }}</span></td><td class="text-right tabular-nums">{{ e.salary }}</td>
                    <td class="text-right tabular-nums" :class="Number(e.loan) > 0 && 'font-semibold text-orange-700'">{{ e.loan }}</td><td><button type="button" class="font-medium text-brand-700 hover:underline" @click="router.get(route('pay.settlement'), { employee: e.id })">Settlement</button></td></tr>
                    <tr v-if="!left.length"><td colspan="5" class="py-6 text-center text-slate-500">Nobody has left.</td></tr></tbody></table>
        </div>
    </Shell>
</template>
