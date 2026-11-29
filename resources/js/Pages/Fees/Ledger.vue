<script setup>
import StudentSearch from '@/Components/Fees/StudentSearch.vue'
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'

defineProps({ q: String, found: Array, student: Object, statement: Object })
const pick = (s) => router.get(route('fee.ledger'), { student: s.id })
</script>

<template>
    <Shell title="Student Ledger" subtitle="The full fee statement of a student.">
        <template #actions><template v-if="student"><Link :href="route('fee.ledger')" class="btn">← Another student</Link><a :href="route('fee.ledger.print', student.id)" target="_blank" class="btn btn-primary">🖨 Print / PDF</a></template></template>
        <StudentSearch v-if="!student" :q="q" :found="found" @pick="pick" />
        <template v-else>
            <p class="mb-3 text-sm"><b class="text-base">{{ student.name }}</b> · {{ student.code }} · {{ student.class }}, roll {{ student.roll }} · <Link :href="route('fee.collect', { student: student.id })" class="font-medium text-brand-700 hover:underline">Collect</Link></p>
            <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <table class="data-table min-w-[760px]"><thead><tr><th>Date</th><th>Particulars</th><th>Reference</th><th class="text-right">Charged</th><th class="text-right">Paid / reduced</th><th class="text-right">Balance</th></tr></thead>
                    <tbody><tr v-for="(r, i) in statement.rows" :key="i" :class="r.void && 'text-slate-400 line-through'"><td class="whitespace-nowrap">{{ r.date }}</td><td>{{ r.text }}</td><td class="whitespace-nowrap">{{ r.ref }}</td><td class="text-right tabular-nums">{{ r.charge }}</td><td class="text-right tabular-nums">{{ r.credit }}</td><td class="text-right tabular-nums">{{ r.balance }}</td></tr>
                        <tr v-if="!statement.rows.length"><td colspan="6" class="py-6 text-center text-slate-500">Nothing yet.</td></tr>
                        <tr v-else class="font-semibold"><td colspan="3">Total</td><td class="text-right">{{ statement.charge }}</td><td class="text-right">{{ statement.credit }}</td><td class="text-right">{{ statement.balance }}</td></tr></tbody></table>
            </div>
            <p class="mt-2 text-xs text-slate-500">A negative balance is advance money held for the student.</p>
        </template>
    </Shell>
</template>
