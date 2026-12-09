<script setup>
import StudentSearch from '@/Components/Fees/StudentSearch.vue'
import Shell from '@/Components/Exams/Shell.vue'
import { router, useForm } from '@inertiajs/vue3'
import { reactive, ref, watch } from 'vue'

const props = defineProps({ sessions: Array, session: String, classNames: Array, className: String, scope: Object, sections: Array, groups: Array, shifts: Array, heads: Array, amounts: Object, all: Array, q: String, found: Array, overrides: Array })
const go = (change) => {
    const p = { session: props.session, class: props.className, section: props.scope.section, group: props.scope.study_group_id, shift: props.scope.shift_id, ...change }
    router.get(route('fee.setup'), Object.fromEntries(Object.entries(p).filter(([, v]) => v)), { preserveScroll: true })
}
const values = reactive({})
watch(() => [props.amounts, props.heads], () => { for (const h of props.heads) values[h.id] = props.amounts[h.id] ?? '' }, { immediate: true })
const busy = ref(false)
const keep = { preserveScroll: true, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false } }
const save = () => router.put(route('fee.setup.save'), { session: props.session, class_name: props.className, section: props.scope.section, study_group_id: props.scope.study_group_id, shift_id: props.scope.shift_id, amounts: { ...values } }, keep)

const own = useForm({ student_id: null, fee_head_id: '', amount: '', note: '' })
const chosen = ref(null)
const saveOwn = () => own.post(route('fee.overrides.save'), { preserveScroll: true, preserveState: true, onSuccess: () => { chosen.value = null; own.reset() } })
const removeOwn = (o) => { if (window.confirm(`Remove ${o.name}'s own amount for ${o.head}?`)) router.delete(route('fee.overrides.destroy', o.id), { preserveScroll: true }) }
</script>

<template>
    <Shell title="Fee Setup" subtitle="Amounts per class for a session. A narrower amount (section, group or shift) wins over the class amount.">
        <p v-if="!classNames.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">Create classes first.</p>
        <template v-else>
            <div class="mb-3 grid gap-3 rounded-lg border border-slate-200 bg-white p-3 sm:grid-cols-5 dark:border-slate-800 dark:bg-slate-900">
                <label><span class="field-label">Session</span><select class="field" :value="session" @change="go({ session: $event.target.value, class: '', section: '' })"><option v-for="s in sessions" :key="s">{{ s }}</option></select></label>
                <label><span class="field-label">Class</span><select class="field" :value="className" @change="go({ class: $event.target.value, section: '' })"><option v-for="c in classNames" :key="c">{{ c }}</option></select></label>
                <label><span class="field-label">Section</span><select class="field" :value="scope.section" @change="go({ section: $event.target.value })"><option value="">All sections</option><option v-for="s in sections" :key="s">{{ s }}</option></select></label>
                <label><span class="field-label">Group</span><select class="field" :value="scope.study_group_id" @change="go({ group: Number($event.target.value) })"><option :value="0">All groups</option><option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option></select></label>
                <label><span class="field-label">Shift</span><select class="field" :value="scope.shift_id" @change="go({ shift: Number($event.target.value) })"><option :value="0">All shifts</option><option v-for="s in shifts" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
            </div>
            <form class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900" @submit.prevent="save">
                <table class="data-table"><thead><tr><th>Fee head</th><th>Charged</th><th class="text-right">Amount (৳)</th></tr></thead>
                    <tbody><tr v-for="h in heads" :key="h.id"><td><b>{{ h.name_en }}</b><span class="ml-2 text-xs text-slate-500">{{ h.name_bn }}</span></td><td>{{ h.frequency.replace('_', ' ') }}</td>
                        <td class="text-right"><input v-model="values[h.id]" class="field ml-auto !h-9 !w-36 text-right" inputmode="decimal" placeholder="Not charged" :aria-label="`${h.name_en} amount`"></td></tr></tbody></table>
                <div class="flex justify-end border-t border-slate-200 p-3 dark:border-slate-800"><button type="submit" class="btn btn-primary" :disabled="busy">Save amounts</button></div>
            </form>
            <details v-if="all.length" class="mt-3 rounded-lg border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900"><summary class="cursor-pointer font-semibold">Every amount of {{ className }} in {{ session }} ({{ all.length }})</summary>
                <ul class="mt-2 grid gap-1 sm:grid-cols-2"><li v-for="(a, i) in all" :key="i"><button type="button" class="text-left hover:underline" @click="go(a.scope)">{{ a.head }} · {{ [a.section && `Section ${a.section}`, a.group, a.shift].filter(Boolean).join(', ') || 'whole class' }}: <b>৳ {{ a.amount }}</b></button></li></ul></details>

            <section class="mt-6">
                <h2 class="mb-1 font-semibold">A student's own amount</h2>
                <p class="mb-2 text-sm text-slate-500">For example a transport fee by route. It replaces the class amount; 0 means the student is not charged.</p>
                <StudentSearch v-if="!chosen" :q="q" :found="found" :only="['found', 'q']" @pick="(s) => { chosen = s; own.student_id = s.id }" />
                <form v-else class="grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-3 text-sm sm:grid-cols-4 dark:bg-slate-900" @submit.prevent="saveOwn">
                    <p class="sm:col-span-4"><b>{{ chosen.name }}</b> · {{ chosen.code }} · {{ chosen.class }} ({{ chosen.session }})</p>
                    <label><span class="field-label">Fee head *</span><select v-model="own.fee_head_id" class="field" required><option value="">Choose</option><option v-for="h in heads" :key="h.id" :value="h.id">{{ h.name_en }}</option></select></label>
                    <label><span class="field-label">Amount *</span><input v-model="own.amount" class="field" inputmode="decimal" required></label>
                    <label class="sm:col-span-2"><span class="field-label">Note</span><input v-model="own.note" class="field" maxlength="150" placeholder="Route 3, Bazar stop"></label>
                    <p v-for="(e, k) in own.errors" :key="k" class="text-red-700 sm:col-span-4">{{ e }}</p>
                    <div class="flex gap-2 sm:col-span-4"><button type="submit" class="btn btn-primary" :disabled="own.processing">Save</button><button type="button" class="btn" @click="chosen = null">Cancel</button></div>
                </form>
                <div v-if="overrides.length" class="mt-3 overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                    <table class="data-table min-w-[560px]"><thead><tr><th>Student</th><th>Class</th><th>Fee head</th><th class="text-right">Amount</th><th>Note</th><th /></tr></thead>
                        <tbody><tr v-for="o in overrides" :key="o.id"><td>{{ o.name }}<span class="ml-2 text-xs text-slate-500">{{ o.code }}</span></td><td>{{ o.class_name }} {{ o.section }}</td><td>{{ o.head }}</td><td class="text-right">{{ o.amount }}</td><td>{{ o.note }}</td><td><button type="button" class="text-red-700 hover:underline" @click="removeOwn(o)">Remove</button></td></tr></tbody></table>
                </div>
            </section>
        </template>
    </Shell>
</template>
