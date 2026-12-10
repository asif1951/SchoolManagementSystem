<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { router } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'

const props = defineProps({ years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number, rooms: Array, plan: Array, seated: Array })
const tokenClass = ref('')
watch(() => props.examId, () => { tokenClass.value = '' })
const tokenCount = computed(() => props.seated.filter((c) => !tokenClass.value || c.id === Number(tokenClass.value)).reduce((n, c) => n + c.count, 0))
const tokenUrl = computed(() => route('exam.print.tokens', tokenClass.value ? { exam: props.examId, class: tokenClass.value } : { exam: props.examId }))
const keep = { preserveScroll: true, preserveState: true }
const pickClasses = ref([])
const pickRooms = ref([])
watch(() => props.examId, () => { pickClasses.value = props.classes.map((c) => c.id); pickRooms.value = props.rooms.filter((r) => r.is_active).map((r) => r.id) }, { immediate: true })
const capacity = computed(() => props.rooms.filter((r) => pickRooms.value.includes(r.id)).reduce((n, r) => n + r.bench_rows * r.bench_columns * r.per_bench, 0))
const busy = ref(false)
const arrange = () => {
    if (props.plan.length && !window.confirm('This replaces the present seat plan of this exam. Continue?')) return
    router.post(route('exam.seats.arrange'), { exam: props.examId, classes: pickClasses.value, rooms: pickRooms.value }, { ...keep, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false } })
}
const clear = () => { if (window.confirm('Clear the seat plan of this exam?')) router.post(route('exam.seats.clear'), { exam: props.examId }, keep) }

const empty = { id: null, name: '', bench_rows: 5, bench_columns: 3, per_bench: 2, is_active: true }
const room = reactive({ ...empty })
const edit = (r) => Object.assign(room, { id: r.id, name: r.name, bench_rows: r.bench_rows, bench_columns: r.bench_columns, per_bench: r.per_bench, is_active: !!r.is_active })
const saveRoom = () => router.post(route('exam.rooms.save'), room, { ...keep, onSuccess: () => Object.assign(room, empty) })
const open = reactive({})
</script>

<template>
    <Shell title="Exam Seat Plan" subtitle="Rooms, then seats: classes are mixed so neighbours differ." route="exam.seats" v-bind="{ years, year, exams, examId, classes, classId }" hide-class>
        <div class="grid gap-4 lg:grid-cols-2">
            <section class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-2 font-semibold">Rooms</h2>
                <ul class="max-h-48 overflow-y-auto"><li v-for="r in rooms" :key="r.id" class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 py-1.5 dark:border-slate-800">
                    <span :class="!r.is_active && 'text-slate-400 line-through'">{{ r.name }} · {{ r.bench_rows }}×{{ r.bench_columns }} benches · {{ r.per_bench }} each = {{ r.bench_rows * r.bench_columns * r.per_bench }} seats</span>
                    <span class="flex gap-3"><button type="button" class="text-brand-700 hover:underline" @click="edit(r)">Edit</button><button type="button" class="text-red-700 hover:underline" @click="router.delete(route('exam.rooms.destroy', r.id), keep)">Delete</button></span></li></ul>
                <form class="mt-3 grid grid-cols-2 gap-2 border-t pt-3 sm:grid-cols-4" @submit.prevent="saveRoom">
                    <label class="col-span-2 sm:col-span-4"><span class="field-label">Room name</span><input v-model="room.name" class="field" required maxlength="60"></label>
                    <label><span class="field-label">Rows</span><input v-model="room.bench_rows" type="number" min="1" max="40" class="field" required></label>
                    <label><span class="field-label">Benches in a row</span><input v-model="room.bench_columns" type="number" min="1" max="12" class="field" required></label>
                    <label><span class="field-label">Seats a bench</span><input v-model="room.per_bench" type="number" min="1" max="4" class="field" required></label>
                    <label class="flex items-end gap-2 pb-2"><input v-model="room.is_active" type="checkbox"> In use</label>
                    <div class="col-span-2 flex gap-2 sm:col-span-4"><button type="submit" class="btn btn-primary">{{ room.id ? 'Save room' : 'Add room' }}</button><button v-if="room.id" type="button" class="btn" @click="Object.assign(room, empty)">Cancel</button></div>
                </form>
            </section>
            <section class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-2 font-semibold">Arrange seats</h2>
                <p class="field-label">Classes</p>
                <div class="mb-2 grid max-h-32 grid-cols-2 gap-1 overflow-y-auto sm:grid-cols-3"><label v-for="c in classes" :key="c.id" class="flex items-center gap-2"><input v-model="pickClasses" type="checkbox" :value="c.id">{{ c.label }}</label></div>
                <p class="field-label">Rooms</p>
                <div class="mb-2 flex flex-wrap gap-3"><label v-for="r in rooms.filter((x) => x.is_active)" :key="r.id" class="flex items-center gap-2"><input v-model="pickRooms" type="checkbox" :value="r.id">{{ r.name }}</label></div>
                <p class="mb-2">Seats chosen: <b>{{ capacity }}</b></p>
                <div class="flex gap-2"><button type="button" class="btn btn-primary" :disabled="busy || !pickClasses.length || !pickRooms.length" @click="arrange">Arrange seats</button><button v-if="plan.length" type="button" class="btn btn-danger" @click="clear">Clear plan</button></div>
            </section>
        </div>
        <section v-if="seated.length" class="mt-4 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="font-semibold">Seat tokens</h2>
            <p class="mb-3 text-slate-500 dark:text-slate-400">One slip for each student with name, roll, room and seat. Choose a class, print, then cut along the dotted lines.</p>
            <div class="flex flex-wrap items-end gap-3">
                <label class="w-full sm:w-72"><span class="field-label">Class</span>
                    <select v-model="tokenClass" class="field">
                        <option value="">All classes</option>
                        <option v-for="c in seated" :key="c.id" :value="String(c.id)">{{ c.label }} ({{ c.count }})</option>
                    </select>
                </label>
                <a class="btn btn-primary" target="_blank" rel="noopener" :href="tokenUrl">⎙ Print {{ tokenCount }} token(s)</a>
            </div>
        </section>
        <section v-if="plan.length" class="mt-4">
            <div class="mb-2 flex items-center justify-between"><h2 class="font-semibold">Seat plan</h2><a class="btn" target="_blank" rel="noopener" :href="route('exam.print.seats', { exam: examId })">⎙ Print all rooms</a></div>
            <div v-for="r in plan" :key="r.room_id" class="mb-2 rounded-lg border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-2"><button type="button" class="font-semibold" :aria-expanded="!!open[r.room_id]" @click="open[r.room_id] = !open[r.room_id]">{{ open[r.room_id] ? '▾' : '▸' }} {{ r.room }} · {{ r.count }} students</button>
                    <span class="text-xs text-slate-500">{{ r.classes.join(' · ') }}</span><a class="text-brand-700 hover:underline" target="_blank" rel="noopener" :href="route('exam.print.seats', { exam: examId, room: r.room_id })">Print</a></div>
                <div v-if="open[r.room_id]" class="mt-2 overflow-x-auto"><table class="data-table"><thead><tr><th>Row</th><th>Bench</th><th>Seat</th><th>Roll</th><th>Name</th><th>Class</th></tr></thead>
                    <tbody><tr v-for="(s, i) in r.seats" :key="i"><td>{{ s.row }}</td><td>{{ s.column }}</td><td>{{ s.place }}</td><td>{{ s.roll }}</td><td>{{ s.name }}</td><td>{{ s.class }}</td></tr></tbody></table></div>
            </div>
        </section>
    </Shell>
</template>
