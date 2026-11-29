<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({ years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number, students: Array })
const chosen = ref([])
const note = ref('')
const busy = ref(false)
watch(() => props.classId, () => { chosen.value = [] })
const all = computed({ get: () => props.students?.length > 0 && chosen.value.length === props.students.length, set: (v) => { chosen.value = v ? props.students.map((s) => s.id) : [] } })
const issued = computed(() => props.students?.filter((s) => s.serial).length ?? 0)
const send = (name) => router.post(route(name), { exam: props.examId, class: props.classId, students: chosen.value, dues_note: note.value || null },
    { preserveScroll: true, preserveState: true, onStart: () => { busy.value = true }, onSuccess: () => { chosen.value = [] }, onFinish: () => { busy.value = false } })
const withdraw = () => { if (window.confirm(`Withdraw ${chosen.value.length} admit card(s)?`)) send('exam.admit.revoke') }
</script>

<template>
    <Shell title="Admit Card Issue" subtitle="Students with unpaid fees are held back unless you give a reason." route="exam.admit" v-bind="{ years, year, exams, examId, classes, classId }" need-class>
        <template v-if="students">
            <div class="mb-3 flex flex-wrap items-end gap-2">
                <span class="badge bg-brand-100 text-brand-900">{{ issued }} of {{ students.length }} issued</span><span class="flex-1" />
                <label><span class="field-label">Reason to issue despite unpaid fees</span><input v-model="note" class="field !w-72" maxlength="200" placeholder="Leave empty to hold them back"></label>
                <button type="button" class="btn btn-primary" :disabled="busy || !chosen.length" @click="send('exam.admit.issue')">Issue ({{ chosen.length }})</button>
                <button type="button" class="btn btn-danger" :disabled="busy || !chosen.length" @click="withdraw">Withdraw</button>
                <a v-if="issued" class="btn" target="_blank" rel="noopener" :href="route('exam.print.admit', { exam: examId, class: classId })">⎙ Print all issued</a>
            </div>
            <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <table class="data-table min-w-[640px]">
                    <thead><tr><th><input v-model="all" type="checkbox" aria-label="Choose all"></th><th>Roll</th><th>Name</th><th class="text-right">Unpaid fees</th><th>Admit card</th><th></th></tr></thead>
                    <tbody>
                        <tr v-for="s in students" :key="s.id">
                            <td><input v-model="chosen" type="checkbox" :value="s.id" :aria-label="s.name"></td><td>{{ s.roll || '—' }}</td><td>{{ s.name }}<span class="block text-xs text-slate-500">{{ s.code }}</span></td>
                            <td class="text-right tabular-nums" :class="s.dues > 0 && 'font-semibold text-red-700'">{{ s.dues > 0 ? s.dues : '—' }}</td>
                            <td><template v-if="s.serial"><span class="badge bg-green-100 text-green-900">✓ {{ s.serial }}</span><span v-if="s.dues_note" class="block text-xs text-orange-700">{{ s.dues_note }}</span></template><span v-else class="badge bg-slate-100 text-slate-700">Not issued</span></td>
                            <td><a v-if="s.serial" class="text-sm font-medium text-brand-700 hover:underline" target="_blank" rel="noopener" :href="route('exam.print.admit', { exam: examId, class: classId, student: s.id })">Print</a></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </Shell>
</template>
