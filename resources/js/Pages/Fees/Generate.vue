<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'

const props = defineProps({ classes: Array, heads: Array, frequencies: Object, exams: Array, today: String, result: Object, history: Array, auto: Object, autoLast: Object })
const auto = reactive({ enabled: props.auto.enabled, day: props.auto.day, due_day: props.auto.due_day, classes: [...props.auto.classes] })
const classNames = computed(() => [...new Set(props.classes.map((c) => c.name))])
const savingAuto = ref(false)
const saveAuto = () => {
    if (auto.enabled && !window.confirm('From the chosen day of every month the monthly fees will be raised and posted to the ledger without asking. If that day has passed, this month is raised now. Continue?')) return
    router.put(route('fee.generate.auto'), { ...auto }, { preserveScroll: true, preserveState: true, onStart: () => { savingAuto.value = true }, onFinish: () => { savingAuto.value = false } })
}
const sessions = computed(() => [...new Set(props.classes.map((c) => c.session))])
const f = reactive({ session: sessions.value[0] ?? '', classes: [], frequency: 'monthly', month: props.today.slice(0, 7), exam_id: '', label: '', heads: [], due_date: `${props.today.slice(0, 8)}${props.today.slice(8) > '10' ? props.today.slice(8) : '10'}` })
const mine = computed(() => props.classes.filter((c) => c.session === f.session))
const fitting = computed(() => props.heads.filter((h) => h.frequency === f.frequency))
watch(() => f.frequency, () => { f.heads = fitting.value.map((h) => h.id) }, { immediate: true })
watch(() => f.session, () => { f.classes = []; f.exam_id = '' })
const all = computed({ get: () => mine.value.length > 0 && f.classes.length === mine.value.length, set: (v) => { f.classes = v ? mine.value.map((c) => c.id) : [] } })
const previewed = ref('')
const shown = ref(null)
watch(() => props.result, (r) => { shown.value = r }, { immediate: true })
const key = () => JSON.stringify(f)
const busy = ref(false)
const run = (confirm) => {
    if (confirm && !window.confirm(`Raise ${shown.value.dues} due(s) of ৳ ${shown.value.amount} for ${shown.value.students} student(s)? They are posted to the ledger.`)) return
    router.post(route('fee.generate.run'), { ...f, confirm }, { preserveScroll: true, preserveState: true, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false }, onSuccess: () => { previewed.value = confirm ? '' : key() } })
}
const ready = computed(() => f.classes.length && f.heads.length && f.due_date && (f.frequency !== 'monthly' || f.month) && (f.frequency !== 'per_exam' || f.exam_id) && (f.frequency !== 'custom' || f.label.trim()))
</script>

<template>
    <Shell title="Fee Generation" subtitle="Raise the dues of a month, a term or an exam. Students already charged for it are skipped.">
        <form class="mb-4 space-y-3 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900" @submit.prevent="saveAuto">
            <div>
                <h2 class="font-semibold">Automatic monthly entry</h2>
                <p class="text-slate-500">Every month the monthly fees are raised by themselves, each class at its own amount from <Link :href="route('fee.setup')" class="font-medium text-brand-700 hover:underline">Fee Setup</Link>.</p>
            </div>
            <label class="flex items-center gap-2 font-medium"><input v-model="auto.enabled" type="checkbox"> Switch on</label>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <label><span class="field-label">Raise on day of month (1–28)</span><input v-model.number="auto.day" type="number" min="1" max="28" class="field" required></label>
                <label><span class="field-label">Last date of payment (day)</span><input v-model.number="auto.due_day" type="number" min="1" max="28" class="field" required></label>
            </div>
            <fieldset><legend class="field-label">Classes (tick none for all classes)</legend><label v-for="n in classNames" :key="n" class="mr-4 inline-flex items-center gap-1.5"><input v-model="auto.classes" type="checkbox" :value="n"> {{ n }}</label></fieldset>
            <p v-if="autoLast" :class="autoLast.error ? 'text-red-700' : 'text-slate-500'">Last run {{ autoLast.at }} for {{ autoLast.month }}: {{ autoLast.error ?? `${autoLast.dues} new due(s), ৳ ${autoLast.amount}` }}</p>
            <button type="submit" class="btn btn-primary" :disabled="savingAuto">{{ savingAuto ? 'Saving…' : 'Save' }}</button>
        </form>
        <h2 class="mb-2 text-sm font-semibold">Raise by hand</h2>
        <section class="space-y-3 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <label><span class="field-label">Session</span><select v-model="f.session" class="field"><option v-for="s in sessions" :key="s">{{ s }}</option></select></label>
                <label><span class="field-label">Kind of fee</span><select v-model="f.frequency" class="field"><option v-for="(l, k) in frequencies" :key="k" :value="k">{{ l }}</option></select></label>
                <label v-if="f.frequency === 'monthly'"><span class="field-label">Month</span><input v-model="f.month" type="month" class="field"></label>
                <label v-else-if="f.frequency === 'per_exam'"><span class="field-label">Exam</span><select v-model="f.exam_id" class="field"><option value="">Choose</option><option v-for="e in exams.filter((x) => String(x.academic_year) === f.session)" :key="e.id" :value="e.id">{{ e.name }}</option></select></label>
                <label v-else-if="f.frequency === 'custom'"><span class="field-label">Name of the period</span><input v-model="f.label" class="field" maxlength="60" placeholder="Term 1"></label>
                <label><span class="field-label">Due date</span><input v-model="f.due_date" type="date" class="field"></label>
            </div>
            <fieldset><legend class="field-label">Fee heads</legend><label v-for="h in fitting" :key="h.id" class="mr-4 inline-flex items-center gap-1.5"><input v-model="f.heads" type="checkbox" :value="h.id"> {{ h.name_en }}</label><span v-if="!fitting.length" class="text-slate-500">No active fee head of this kind.</span></fieldset>
            <fieldset><legend class="field-label">Classes</legend><label class="mr-4 inline-flex items-center gap-1.5 font-semibold"><input v-model="all" type="checkbox"> All</label><label v-for="c in mine" :key="c.id" class="mr-4 inline-flex items-center gap-1.5"><input v-model="f.classes" type="checkbox" :value="c.id"> {{ c.label }}</label></fieldset>
            <div class="flex flex-wrap gap-2"><button type="button" class="btn" :disabled="busy || !ready" @click="run(false)">1. Preview</button><button type="button" class="btn btn-primary" :disabled="busy || previewed !== key() || !shown?.dues || shown?.done" @click="run(true)">2. Raise dues</button><span v-if="busy" class="self-center text-slate-500">Working…</span></div>
        </section>
        <section v-if="shown" class="mt-4 overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <h2 class="px-4 pt-3 font-semibold">{{ shown.done ? 'Raised' : 'Preview (nothing raised yet)' }}: {{ shown.dues }} due(s), {{ shown.students }} student(s)</h2>
            <table class="data-table min-w-[640px]"><thead><tr><th>Class</th><th class="text-right">Students</th><th class="text-right">Dues</th><th class="text-right">Skipped</th><th class="text-right">Fees</th><th class="text-right">Waiver</th><th class="text-right">From advance</th></tr></thead>
                <tbody><tr v-for="c in shown.classes" :key="c.class"><td>{{ c.class }}</td><td class="text-right">{{ c.students }}</td><td class="text-right">{{ c.dues }}</td><td class="text-right">{{ c.skipped }}</td><td class="text-right">{{ c.amount }}</td><td class="text-right">{{ c.waiver }}</td><td class="text-right">{{ c.advance }}</td></tr>
                    <tr class="font-semibold"><td>Total</td><td class="text-right">{{ shown.students }}</td><td class="text-right">{{ shown.dues }}</td><td /><td class="text-right">{{ shown.amount }}</td><td class="text-right">{{ shown.waiver }}</td><td class="text-right">{{ shown.advance }}</td></tr></tbody></table>
            <p v-if="!shown.dues" class="px-4 pb-3 text-sm text-orange-700">Nothing to raise: everyone is already charged, or no amount is set for these classes under Fee Setup.</p>
        </section>
        <p class="mt-3 text-sm text-slate-500">Raised something wrongly? Cancel the batch under <Link :href="route('fee.cancellations')" class="font-medium text-brand-700 hover:underline">Due Cancellation</Link>.</p>
        <section v-if="history.length" class="mt-6 overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <h2 class="px-4 pt-3 font-semibold">Raised before</h2>
            <table class="data-table min-w-[640px]"><thead><tr><th>Session</th><th>Period</th><th>Due date</th><th>Raised on</th><th class="text-right">Students</th><th class="text-right">Dues</th><th class="text-right">Net fees</th><th class="text-right">Still due</th></tr></thead>
                <tbody><tr v-for="(h, i) in history" :key="i"><td>{{ h.academic_year }}</td><td>{{ h.period_label }}</td><td>{{ h.due_date }}</td><td>{{ h.raised }}</td><td class="text-right">{{ h.students }}</td><td class="text-right">{{ h.dues }}</td><td class="text-right">{{ h.amount }}</td><td class="text-right">{{ h.balance }}</td></tr></tbody></table>
        </section>
    </Shell>
</template>
