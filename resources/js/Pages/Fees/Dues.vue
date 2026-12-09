<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'
import CopyPicker from '@/Components/Fees/CopyPicker.vue'
import { useCopies } from '@/composables/useCopies'
import { computed, ref } from 'vue'

const props = defineProps({ copies: Object, rows: Array, totals: Object, classes: Array, filters: Object })
const go = (change) => router.get(route('fee.dues'), Object.fromEntries(Object.entries({ ...props.filters, ...change }).map(([k, v]) => [k, v === true ? 1 : v]).filter(([, v]) => v)), { preserveScroll: true })
const sessions = computed(() => [...new Set(props.classes.map((c) => c.session))])
const mine = computed(() => props.classes.filter((c) => c.session === props.filters.session))
const names = computed(() => [...new Set(mine.value.map((c) => c.name))])
const sections = computed(() => mine.value.filter((c) => c.name === props.filters.class_name))
const print = computed(() => route('fee.dues.print', Object.fromEntries(Object.entries(props.filters).map(([k, v]) => [k, v === true ? 1 : v]).filter(([, v]) => v))))
// fee memos (due slips): every student of one chosen class, or one student from the row
const printing = useCopies(props.copies.usual)
const memoClass = ref('')
const classMemoUrl = computed(() => route('fee.slips', { class_id: memoClass.value, copies: printing.value }))
const rowMemo = (id) => route('fee.slips', { student: id, copies: printing.value })
</script>

<template>
    <Shell title="Student Due List" :subtitle="`${rows.length} student(s) owe ৳ ${totals.due}`">
        <template #actions><a :href="print" target="_blank" class="btn btn-primary">🖨 Print / PDF</a></template>
        <div class="mb-3 flex flex-wrap items-end gap-3 rounded-lg border-2 border-brand-600 bg-white p-3 text-sm dark:bg-slate-900">
            <span><b>Student Fees Memo, whole class</b><span class="block text-xs text-slate-500 dark:text-slate-400">Choose a class to print or save as PDF the memo of every student who owes fees.</span></span>
            <label><span class="field-label">Class</span><select v-model="memoClass" class="field !w-64"><option value="">Choose a class</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }} ({{ c.session }})</option></select></label>
            <CopyPicker v-model="printing" :all="copies.all" />
            <a v-if="memoClass" :href="classMemoUrl" target="_blank" rel="noopener" class="btn btn-primary sm:ml-auto">🖨 Print / PDF memos</a>
            <button v-else type="button" class="btn sm:ml-auto" disabled>🖨 Print / PDF memos</button>
        </div>
        <div class="mb-3 flex flex-wrap items-end gap-2">
            <label><span class="field-label">Session</span><select class="field !w-32" :value="filters.session" @change="go({ session: $event.target.value, class_name: '', class_id: '' })"><option v-for="s in sessions" :key="s">{{ s }}</option></select></label>
            <label><span class="field-label">Class</span><select class="field !w-44" :value="filters.class_name" @change="go({ class_name: $event.target.value, class_id: '' })"><option value="">All classes</option><option v-for="n in names" :key="n">{{ n }}</option></select></label>
            <label v-if="filters.class_name"><span class="field-label">Section / group</span><select class="field !w-36" :value="filters.class_id" @change="go({ class_id: $event.target.value })"><option value="">All sections</option><option v-for="c in sections" :key="c.id" :value="c.id">{{ c.part }}</option></select></label>
            <label class="flex items-center gap-1.5 pb-2 text-sm"><input type="checkbox" :checked="filters.overdue" @change="go({ overdue: $event.target.checked })"> Overdue only</label>
        </div>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="data-table min-w-[900px]"><thead><tr><th>Class</th><th>Roll</th><th>Student</th><th>Mobile</th><th class="text-right">Items</th><th class="text-right">Overdue</th><th class="text-right">Total due</th><th class="text-right">Late fee today</th><th class="text-right">Advance</th><th /></tr></thead>
                <tbody><tr v-for="r in rows" :key="r.id"><td>{{ r.class }}</td><td>{{ r.roll }}</td><td>{{ r.name }}<span class="block text-xs text-slate-500">{{ r.code }} · oldest {{ r.oldest }}</span></td><td>{{ r.phone }}</td><td class="text-right">{{ r.items }}</td><td class="text-right tabular-nums text-red-700">{{ r.overdue }}</td><td class="text-right font-semibold tabular-nums">{{ r.due }}</td><td class="text-right tabular-nums">{{ r.late }}</td><td class="text-right tabular-nums">{{ r.advance }}</td>
                    <td class="whitespace-nowrap"><Link :href="route('fee.collect', { student: r.id })" class="mr-3 font-medium text-brand-700 hover:underline">Collect</Link><a :href="rowMemo(r.id)" target="_blank" rel="noopener" class="mr-3 font-medium text-brand-700 hover:underline">Memo</a><Link :href="route('fee.ledger', { student: r.id })" class="font-medium text-brand-700 hover:underline">Ledger</Link></td></tr>
                    <tr v-if="!rows.length"><td colspan="10" class="py-6 text-center text-slate-500">Nothing is due.</td></tr>
                    <tr v-else class="font-semibold"><td colspan="5">Total</td><td class="text-right">{{ totals.overdue }}</td><td class="text-right">{{ totals.due }}</td><td class="text-right">{{ totals.late }}</td><td class="text-right">{{ totals.advance }}</td><td /></tr></tbody></table>
        </div>
    </Shell>
</template>
