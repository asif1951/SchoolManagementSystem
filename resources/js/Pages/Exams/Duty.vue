<script setup>
/**
 * Exam Duty: pick an exam day, then give each room its teachers. A teacher who is already watching another room at the
 * same time is shown but cannot be chosen (the server checks it again). Everything is saved the moment it is chosen.
 */
import Shell from '@/Components/Exams/Shell.vue'
import { router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({
    years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number,
    days: { type: Array, default: () => [] }, date: String,
    cards: { type: Array, default: () => [] }, others: { type: Array, default: () => [] },
    teachers: { type: Array, default: () => [] }, noSeats: Boolean,
})

const only = ['cards', 'others', 'date', 'noSeats']
const open = (date) => router.get(route('exam.duty'), { year: props.year, exam: props.examId, date }, { preserveState: true, preserveScroll: true, replace: true, only })

// rooms the user asked to show besides the ones that have students that day
const extra = ref([])
watch(() => [props.date, props.examId], () => { extra.value = [] })
const shown = computed(() => [...props.cards, ...props.others.filter((r) => extra.value.includes(r.room_id))])
const spare = computed(() => props.others.filter((r) => !extra.value.includes(r.room_id)))

const add = (card, ev) => {
    const teacher = Number(ev.target.value)
    ev.target.value = ''
    if (!teacher) return
    router.post(route('exam.duty.add'), { exam: props.examId, date: props.date, room: card.room_id, teacher }, { preserveScroll: true, preserveState: true, only: [...only, 'flash'] })
}
const remove = (d) => router.delete(route('exam.duty.remove', d.id), { preserveScroll: true, preserveState: true, only: [...only, 'flash'] })
const free = (card) => props.teachers.filter((t) => !card.duties.some((d) => d.teacher_id === t.id))

const missing = computed(() => props.cards.filter((c) => !c.duties.length).length)
const printAll = computed(() => route('exam.duty.print', { exam: props.examId }))
const printDay = computed(() => route('exam.duty.print', { exam: props.examId, date: props.date }))
</script>

<template>
    <Shell title="Exam Duty" subtitle="Which teachers watch which room on each exam day. One teacher cannot be in two rooms at the same time."
           route="exam.duty" v-bind="{ years, year, exams, examId, classes, classId }" hide-class>
        <template #actions>
            <a v-if="examId && days.length" :href="printDay" target="_blank" rel="noopener" class="btn shrink-0 whitespace-nowrap" title="Print the duty list of the chosen day">Print this day</a>
            <a v-if="examId && days.length > 1" :href="printAll" target="_blank" rel="noopener" class="btn shrink-0 whitespace-nowrap" title="One page for each exam day">Print all days</a>
        </template>

        <div v-if="!examId" class="panel px-4 py-14 text-center text-sm text-slate-500">There is no exam in this year yet.</div>
        <div v-else-if="!days.length" class="panel px-4 py-14 text-center text-sm text-slate-500">No paper of this exam has a date yet. Set the dates in Exam Routine first.</div>

        <template v-else>
            <p class="field-label">Exam day</p>
            <div class="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                <button v-for="d in days" :key="d.date" type="button" class="min-w-0 rounded-lg border px-3 py-2 text-left transition-colors" :aria-pressed="d.date === date" :title="d.classes.join(', ')"
                        :class="d.date === date ? 'border-blue-600 bg-blue-50 dark:border-blue-500 dark:bg-blue-950/50' : 'border-slate-300 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800'" @click="d.date !== date && open(d.date)">
                    <span class="block font-semibold text-slate-900 dark:text-white">{{ d.label }} <span class="text-xs font-normal text-slate-500">{{ d.weekday.slice(0, 3) }}</span></span>
                    <span class="block truncate text-xs text-slate-500">{{ d.classes.join(', ') || '—' }}</span>
                </button>
            </div>

            <p v-if="noSeats && !shown.length" class="mb-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                No room is arranged for the classes of this day. Make the seat plan first (Exam Seat Plan), or show a room below.
            </p>
            <p v-else-if="missing" class="mb-3 text-sm text-amber-700 dark:text-amber-400">{{ missing }} room{{ missing === 1 ? '' : 's' }} still without a teacher.</p>

            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <section v-for="c in shown" :key="c.room_id" class="rounded-lg border bg-white p-4 text-sm dark:bg-slate-900" :class="c.duties.length ? 'border-slate-200 dark:border-slate-800' : 'border-amber-300 dark:border-amber-800'">
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="text-base font-semibold text-slate-900 dark:text-white">{{ c.room }}</h3>
                        <span v-if="c.time" class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ c.time }}</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500"><template v-if="c.classes.length"><span v-for="(k, i) in c.classes" :key="i"><template v-if="i"> · </template>{{ k.label }}: {{ k.n }}</span></template><template v-else>No class seated here this day</template></p>

                    <ul class="my-3 flex min-h-[2rem] flex-wrap gap-2">
                        <li v-for="d in c.duties" :key="d.id" class="inline-flex items-center gap-1.5 rounded-full border border-blue-300 bg-blue-50 py-1 pl-3 pr-1.5 text-blue-900 dark:border-blue-700 dark:bg-blue-950/50 dark:text-blue-100">
                            {{ d.name }}
                            <button type="button" class="inline-flex h-5 w-5 items-center justify-center rounded-full text-base leading-none hover:bg-blue-200 dark:hover:bg-blue-800" :aria-label="`Take ${d.name} off ${c.room}`" @click="remove(d)">×</button>
                        </li>
                        <li v-if="!c.duties.length" class="text-xs text-amber-700 dark:text-amber-400">No teacher yet</li>
                    </ul>

                    <select class="field" aria-label="Add a teacher" @change="add(c, $event)">
                        <option value="">＋ Add a teacher</option>
                        <option v-for="t in free(c)" :key="t.id" :value="t.id" :disabled="!!c.busy[t.id]">{{ t.name }}{{ c.busy[t.id] ? ` — in ${c.busy[t.id]} then` : '' }}</option>
                    </select>
                </section>
            </div>

            <div v-if="spare.length" class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                <span class="text-slate-500">Another room needs a teacher?</span>
                <select class="field !w-auto" aria-label="Show another room" @change="extra.push(Number($event.target.value)); $event.target.value = ''">
                    <option value="">＋ Show a room</option>
                    <option v-for="r in spare" :key="r.room_id" :value="r.room_id">{{ r.room }}</option>
                </select>
            </div>
        </template>
    </Shell>
</template>
