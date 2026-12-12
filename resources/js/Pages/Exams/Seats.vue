<script setup>
/**
 * Exam Seat Plan: 1 rooms, 2 arrange (live preview of who goes to which room), 3 look at the plan and print it.
 * The preview is worked out on the screen from the class sizes; the plan itself is paged, searched and filtered by the server.
 */
import Shell from '@/Components/Exams/Shell.vue'
import Pager from '@/Components/Routine/Pager.vue'
import { router } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'

const props = defineProps({
    years: Array, year: String, exams: Array, examId: Number, classes: Array, classId: Number,
    rooms: Array, plan: Array, seated: Array, counts: { type: Object, default: () => ({}) },
    done: { type: Object, default: () => ({}) }, used: { type: Array, default: () => [] },
    rows: { type: Object, required: true }, selected: { type: Array, default: () => [] }, filters: { type: Object, default: () => ({}) },
})
const keep = { preserveScroll: true, preserveState: true }

// ---- 1. rooms -------------------------------------------------------------------------------------------------------
const cap = (r) => r.bench_rows * r.bench_columns * r.per_bench
const empty = { id: null, name: '', bench_rows: 5, bench_columns: 3, per_bench: 2, is_active: true }
const room = reactive({ ...empty })
const roomsOpen = ref(!props.rooms.length)
const edit = (r) => { Object.assign(room, { id: r.id, name: r.name, bench_rows: r.bench_rows, bench_columns: r.bench_columns, per_bench: r.per_bench, is_active: !!r.is_active }); roomsOpen.value = true }
const saveRoom = () => router.post(route('exam.rooms.save'), room, { ...keep, onSuccess: () => Object.assign(room, empty) })
const roomSeats = computed(() => room.bench_rows * room.bench_columns * room.per_bench || 0)

// ---- 2. arrange -----------------------------------------------------------------------------------------------------
const count = (id) => Number(props.counts?.[id] ?? 0)
const doneOf = (id) => props.done?.[id] ?? null
const pickClasses = ref([])             // nothing is ticked at first: the user chooses the classes
const pickRooms = ref([])               // in the order they are clicked: that is the order they are filled
const mode = ref('bench')
watch(() => props.examId, () => { pickClasses.value = []; pickRooms.value = [] }, { immediate: true })
const toggleClass = (id) => { pickClasses.value = pickClasses.value.includes(id) ? pickClasses.value.filter((x) => x !== id) : [...pickClasses.value, id] }
const toggleRoom = (id) => { pickRooms.value = pickRooms.value.includes(id) ? pickRooms.value.filter((x) => x !== id) : [...pickRooms.value, id] }
const withStudents = computed(() => props.classes.filter((c) => count(c.id) > 0))
const notSeated = computed(() => withStudents.value.filter((c) => !doneOf(c.id) || doneOf(c.id).n < count(c.id)))
const seatNote = (c) => {
    const d = doneOf(c.id)
    if (!count(c.id)) return { text: 'No students', tone: 'text-slate-400' }
    if (!d) return { text: 'Not seated yet', tone: 'text-slate-400 dark:text-slate-500' }
    return d.n >= count(c.id) ? { text: `✓ Seated · ${d.rooms.join(', ')}`, tone: 'text-emerald-700 dark:text-emerald-400' } : { text: `Partly seated (${d.n} of ${count(c.id)})`, tone: 'text-amber-700 dark:text-amber-400' }
}
const activeRooms = computed(() => props.rooms.filter((r) => r.is_active))
const chosenClasses = computed(() => props.classes.filter((c) => pickClasses.value.includes(c.id)))
const chosenRooms = computed(() => pickRooms.value.map((id) => activeRooms.value.find((r) => r.id === id)).filter(Boolean))
const total = computed(() => chosenClasses.value.reduce((n, c) => n + count(c.id), 0))
// classes that are not chosen keep their seats: the chosen ones are placed in what is still free
const usedBy = (roomId, place = null) => props.used.filter(([r, c, p]) => r === roomId && !pickClasses.value.includes(c) && (place == null || p === place)).reduce((n, u) => n + u[3], 0)
const free = (r) => cap(r) - usedBy(r.id)
const capacity = computed(() => chosenRooms.value.reduce((n, r) => n + free(r), 0))
const hue = (id) => `hsl(${(props.classes.findIndex((c) => c.id === id) * 67 + 210) % 360} 62% 42%)`

// bench mode: which class sits on the left, in the middle, on the right of every bench
const maxPerBench = computed(() => Math.max(1, ...chosenRooms.value.map((r) => r.per_bench)))
const benchSeats = ref(3)
const where = reactive({})              // class id => place of the bench (1 = left)
const placeName = (p, n = benchSeats.value) => (n === 1 ? 'Seat' : n === 2 ? ['Left', 'Right'][p - 1] : n === 3 ? ['Left', 'Middle', 'Right'][p - 1] : ['Far left', 'Middle left', 'Middle right', 'Far right'][p - 1])
const settle = () => {                  // every chosen class gets a place; new ones go where the fewest students sit
    const n = benchSeats.value
    const load = Array(n + 1).fill(0)
    const ok = (c) => where[c.id] >= 1 && where[c.id] <= n
    chosenClasses.value.filter(ok).forEach((c) => { load[where[c.id]] += count(c.id) })
    chosenClasses.value.filter((c) => !ok(c)).forEach((c) => {
        let best = 1
        for (let p = 2; p <= n; p++) if (load[p] < load[best]) best = p
        where[c.id] = best; load[best] += count(c.id)
    })
}
const spread = () => { Object.keys(where).forEach((k) => delete where[k]); settle() }
watch(maxPerBench, (v) => { benchSeats.value = v; spread() })
watch([pickClasses, benchSeats], settle, { deep: true })
const placeStats = computed(() => Array.from({ length: benchSeats.value }, (_, i) => {
    const p = i + 1
    const classes = chosenClasses.value.filter((c) => where[c.id] === p && count(c.id) > 0)
    const n = classes.reduce((s, c) => s + count(c.id), 0)
    const seats = chosenRooms.value.filter((r) => r.per_bench >= p).reduce((s, r) => s + r.bench_rows * r.bench_columns - usedBy(r.id, p), 0)
    return { p, name: placeName(p), classes, n, seats, short: Math.max(0, n - seats) }
}))
const benchShort = computed(() => placeStats.value.reduce((s, x) => s + x.short, 0))
const short = computed(() => (mode.value === 'bench' ? benchShort.value : Math.max(0, total.value - capacity.value)))

// who goes to which room, as counts (the server does the same with the real students)
const preview = computed(() => {
    const left = chosenClasses.value.map((c) => ({ id: c.id, label: c.label, n: count(c.id) })).filter((c) => c.n > 0)
    const order = []
    if (mode.value === 'mix') {
        let turn = 0
        while (left.length) { turn %= left.length; order.push(left[turn].id); if (--left[turn].n === 0) left.splice(turn, 1); else turn++ }
    } else {
        for (const c of left) for (let i = 0; i < c.n; i++) order.push(c.id)
    }
    let at = 0
    return chosenRooms.value.map((r) => {
        const part = order.slice(at, at + free(r)); at += part.length
        const by = []
        for (const id of part) { const last = by.find((x) => x.id === id); last ? last.n++ : by.push({ id, n: 1, label: props.classes.find((c) => c.id === id)?.label }) }
        return { room: r, n: part.length, free: free(r) - part.length, by }
    })
})
const busy = ref(false)
const canArrange = computed(() => !busy.value && total.value > 0 && chosenRooms.value.length > 0 && short.value === 0)
const arrange = () => {
    const again = chosenClasses.value.filter((c) => doneOf(c.id)).length
    if (again && !window.confirm(`${again} of these classes already have seats. They will be arranged again; classes you did not choose keep their seats. Continue?`)) return
    const columns = mode.value === 'bench' ? placeStats.value.map((s) => s.classes.map((c) => c.id)) : undefined
    router.post(route('exam.seats.arrange'), { exam: props.examId, classes: chosenClasses.value.filter((c) => count(c.id) > 0).map((c) => c.id), rooms: pickRooms.value, mode: mode.value, columns }, { ...keep, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false } })
}
const clear = () => { if (window.confirm('Clear the seat plan of this exam? Every class will have no seat.')) router.post(route('exam.seats.clear'), { exam: props.examId }, keep) }

// ---- 3. the plan: filter by class, search, print --------------------------------------------------------------------
const picked = ref([...props.selected])
const q = ref(props.filters.q ?? '')
const allSeated = computed(() => props.seated.length > 0 && picked.value.length === props.seated.length)
const tickAll = () => { picked.value = allSeated.value ? [] : props.seated.map((c) => c.id) }
const load = () => {
    const query = Object.fromEntries(Object.entries({ year: props.year, exam: props.examId, classes: picked.value.length ? picked.value : null, q: q.value }).filter(([, v]) => v !== '' && v != null))
    router.get(route('exam.seats'), query, { preserveState: true, preserveScroll: true, replace: true, only: ['rows', 'selected', 'filters'] })
}
let timer = null
watch(q, () => { clearTimeout(timer); timer = setTimeout(load, 350) })
watch(picked, () => { clearTimeout(timer); timer = setTimeout(load, 500) })
onBeforeUnmount(() => clearTimeout(timer))
const printing = computed(() => (picked.value.length && !allSeated.value ? picked.value : undefined))
const printUrl = (mode, extra = {}) => route('exam.print.seats', { exam: props.examId, mode, classes: printing.value, ...extra })
const tokenUrl = computed(() => route('exam.print.tokens', { exam: props.examId, classes: printing.value }))
const printScope = computed(() => (printing.value ? `${picked.value.length} class${picked.value.length === 1 ? '' : 'es'}` : 'all classes'))
const chip = (on) => on ? 'border-blue-600 bg-blue-50 font-medium text-blue-800 dark:border-blue-500 dark:bg-blue-950/50 dark:text-blue-200'
    : 'border-slate-300 text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800'
</script>

<template>
    <Shell title="Exam Seat Plan" subtitle="Choose the classes and the rooms, then say who sits where. Classes already seated are marked, and keep their seats."
           route="exam.seats" v-bind="{ years, year, exams, examId, classes, classId }" hide-class>
        <template v-if="examId">
            <!-- 1. rooms -->
            <section class="mb-4 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
                <button type="button" class="flex w-full items-center justify-between text-left" :aria-expanded="roomsOpen" @click="roomsOpen = !roomsOpen">
                    <h2 class="font-semibold"><span class="mr-2 inline-flex h-6 w-6 items-center justify-center rounded-full bg-blue-600 text-xs text-white">1</span>Rooms <span class="font-normal text-slate-500">({{ rooms.length }})</span></h2>
                    <span class="text-xs text-slate-500">{{ roomsOpen ? 'Hide ▴' : 'Add or change rooms ▾' }}</span>
                </button>
                <div v-if="roomsOpen" class="mt-3">
                    <ul v-if="rooms.length" class="mb-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        <li v-for="r in rooms" :key="r.id" class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 dark:border-slate-700">
                            <span :class="!r.is_active && 'text-slate-400 line-through'"><b>{{ r.name }}</b><span class="block text-xs text-slate-500">{{ r.bench_rows }} rows × {{ r.bench_columns }} benches × {{ r.per_bench }} = {{ cap(r) }} seats</span></span>
                            <span class="flex shrink-0 gap-3 text-xs"><button type="button" class="text-blue-700 hover:underline dark:text-blue-400" @click="edit(r)">Edit</button><button type="button" class="text-red-700 hover:underline" @click="router.delete(route('exam.rooms.destroy', r.id), keep)">Delete</button></span>
                        </li>
                    </ul>
                    <form class="grid grid-cols-2 gap-2 border-t border-slate-200 pt-3 sm:grid-cols-6 dark:border-slate-800" @submit.prevent="saveRoom">
                        <label class="col-span-2"><span class="field-label">Room name</span><input v-model="room.name" class="field" required maxlength="60" placeholder="Room 101"></label>
                        <label><span class="field-label">Rows</span><input v-model="room.bench_rows" type="number" min="1" max="40" class="field" required></label>
                        <label><span class="field-label">Benches in a row</span><input v-model="room.bench_columns" type="number" min="1" max="12" class="field" required></label>
                        <label><span class="field-label">Seats a bench</span><input v-model="room.per_bench" type="number" min="1" max="4" class="field" required></label>
                        <label class="flex items-end gap-2 pb-2"><input v-model="room.is_active" type="checkbox"> In use</label>
                        <div class="col-span-2 flex flex-wrap items-center gap-2 sm:col-span-6">
                            <button type="submit" class="btn btn-primary">{{ room.id ? 'Save room' : 'Add room' }}</button>
                            <button v-if="room.id" type="button" class="btn" @click="Object.assign(room, empty)">Cancel</button>
                            <span class="text-xs text-slate-500">This room holds {{ roomSeats }} students.</span>
                        </div>
                    </form>
                </div>
            </section>

            <!-- 2. arrange -->
            <section class="mb-4 rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-3 font-semibold"><span class="mr-2 inline-flex h-6 w-6 items-center justify-center rounded-full bg-blue-600 text-xs text-white">2</span>Arrange seats</h2>

                <p class="field-label">Which classes? <span class="font-normal text-slate-500">Tick the classes to seat now. Classes already seated are marked, and keep their seats unless you tick them again.</span></p>
                <div class="mb-1 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                    <button v-for="c in classes" :key="c.id" type="button" role="checkbox" :aria-checked="pickClasses.includes(c.id)" :disabled="!count(c.id)" :title="`${c.label}: ${seatNote(c).text}`"
                            class="flex min-w-0 items-center gap-2 rounded-lg border px-3 py-2 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-50" :class="chip(pickClasses.includes(c.id))" @click="toggleClass(c.id)">
                        <span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded border text-[10px] leading-none" :class="pickClasses.includes(c.id) ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-400'">{{ pickClasses.includes(c.id) ? '✓' : '' }}</span>
                        <span class="min-w-0 flex-1"><span class="block truncate">{{ c.label }}</span><span class="block truncate text-[11px] font-medium" :class="seatNote(c).tone">{{ seatNote(c).text }}</span></span>
                        <span class="shrink-0 text-xs text-slate-500">{{ count(c.id) }}</span>
                    </button>
                </div>
                <p class="mb-4 text-xs text-slate-500">
                    <button type="button" class="font-medium text-blue-700 hover:underline dark:text-blue-400" :disabled="!notSeated.length" @click="pickClasses = notSeated.map((c) => c.id)">Select classes not seated yet ({{ notSeated.length }})</button> ·
                    <button type="button" class="font-medium text-blue-700 hover:underline dark:text-blue-400" @click="pickClasses = withStudents.map((c) => c.id)">Select all</button> ·
                    <button type="button" class="font-medium text-blue-700 hover:underline dark:text-blue-400" @click="pickClasses = []">Clear</button>
                    <span v-if="pickClasses.length"> · {{ pickClasses.length }} chosen, {{ total }} students</span>
                </p>

                <p class="field-label">Which rooms? <span class="font-normal text-slate-500">Click in the order you want them filled: ① first, then ②…</span></p>
                <div class="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    <button v-for="r in activeRooms" :key="r.id" type="button" role="checkbox" :aria-checked="pickRooms.includes(r.id)" :title="r.name"
                            class="flex min-w-0 items-center gap-2 rounded-lg border px-3 py-2 text-left transition-colors" :class="chip(pickRooms.includes(r.id))" @click="toggleRoom(r.id)">
                        <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full border text-[11px] leading-none" :class="pickRooms.includes(r.id) ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-400'">{{ pickRooms.includes(r.id) ? pickRooms.indexOf(r.id) + 1 : '' }}</span>
                        <span class="min-w-0 flex-1 truncate">{{ r.name }}</span><span class="shrink-0 text-xs text-slate-500">{{ cap(r) }} seats</span>
                    </button>
                    <p v-if="!activeRooms.length" class="text-slate-500">Add a room first (step 1).</p>
                </div>

                <p class="field-label">How should the classes sit?</p>
                <div class="mb-4 grid gap-2 sm:grid-cols-3">
                    <label class="flex cursor-pointer items-start gap-2 rounded-lg border p-3" :class="chip(mode === 'bench')"><input v-model="mode" type="radio" value="bench" class="mt-1"><span><b>I choose the place on the bench</b><span class="block text-xs font-normal text-slate-500">Say which class sits on the left, in the middle and on the right of every bench.</span></span></label>
                    <label class="flex cursor-pointer items-start gap-2 rounded-lg border p-3" :class="chip(mode === 'together')"><input v-model="mode" type="radio" value="together" class="mt-1"><span><b>Class by class</b><span class="block text-xs font-normal text-slate-500">Class 1 fills the first room, the rest move to the next room, then Class 2 follows. Classmates are kept apart.</span></span></label>
                    <label class="flex cursor-pointer items-start gap-2 rounded-lg border p-3" :class="chip(mode === 'mix')"><input v-model="mode" type="radio" value="mix" class="mt-1"><span><b>Mix every class in every room</b><span class="block text-xs font-normal text-slate-500">A few students of each class in each room. Best against copying.</span></span></label>
                </div>

                <!-- bench mode: the left, middle and right of every bench -->
                <div v-if="mode === 'bench'" class="mb-4 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                    <p v-if="!chosenClasses.length || !chosenRooms.length" class="text-slate-500">Choose the classes and the rooms above, then place each class on the bench here.</p>
                    <template v-else>
                        <div class="mb-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                            <label class="flex items-center gap-2"><span class="font-medium">Students on one bench</span>
                                <select v-model.number="benchSeats" class="field !h-9 !w-20"><option v-for="n in maxPerBench" :key="n" :value="n">{{ n }}</option></select>
                            </label>
                            <button type="button" class="text-xs font-medium text-blue-700 hover:underline dark:text-blue-400" @click="spread">Spread the classes evenly</button>
                        </div>

                        <!-- the bench: one box for each place -->
                        <div class="grid gap-2" :style="{ gridTemplateColumns: `repeat(${benchSeats}, minmax(0, 1fr))` }">
                            <div v-for="s in placeStats" :key="s.p" class="min-w-0 rounded-lg border-2 border-dashed p-2" :class="s.short ? 'border-red-400 bg-red-50 dark:border-red-800 dark:bg-red-950/30' : 'border-slate-300 dark:border-slate-600'">
                                <p class="text-center text-xs font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-300">{{ s.name }}</p>
                                <div class="mt-1.5 space-y-1">
                                    <span v-for="c in s.classes" :key="c.id" class="block truncate rounded px-1.5 py-0.5 text-center text-xs font-medium text-white" :style="{ background: hue(c.id) }" :title="`${c.label}: ${count(c.id)}`">{{ c.label }} · {{ count(c.id) }}</span>
                                    <span v-if="!s.classes.length" class="block text-center text-xs text-slate-400">empty</span>
                                </div>
                                <p class="mt-1.5 text-center text-[11px]" :class="s.short ? 'font-semibold text-red-700 dark:text-red-400' : 'text-slate-500'">{{ s.n }} student{{ s.n === 1 ? '' : 's' }} · {{ s.seats }} bench{{ s.seats === 1 ? '' : 'es' }}<template v-if="s.short"> · {{ s.short }} short</template></p>
                            </div>
                        </div>

                        <!-- the place of each class -->
                        <ul class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                            <li v-for="c in chosenClasses" :key="c.id" class="flex flex-wrap items-center gap-2 py-1.5">
                                <span class="min-w-0 flex-1 truncate font-medium">{{ c.label }} <span class="text-xs font-normal text-slate-500">{{ count(c.id) }} students</span></span>
                                <span class="inline-flex rounded-lg border border-slate-300 p-0.5 dark:border-slate-700" role="radiogroup" :aria-label="`Place of ${c.label} on the bench`">
                                    <button v-for="p in benchSeats" :key="p" type="button" role="radio" :aria-checked="where[c.id] === p"
                                            class="rounded-md px-3 py-1 text-xs font-medium transition-colors"
                                            :class="where[c.id] === p ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'" @click="where[c.id] = p">{{ placeName(p) }}</button>
                                </span>
                            </li>
                        </ul>
                        <p class="mt-2 text-xs text-slate-500">Every bench gets one student of the class on each place, row by row, room after room. A place with no class stays empty.</p>
                    </template>
                </div>

                <!-- the live preview -->
                <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-950/40">
                    <p class="mb-2 flex flex-wrap items-center gap-x-4 gap-y-1">
                        <span>Students: <b>{{ total }}</b></span><span v-if="mode !== 'bench'">Free seats in chosen rooms: <b>{{ capacity }}</b></span>
                        <span v-if="!chosenClasses.length" class="text-slate-500">Choose the classes first.</span>
                        <span v-else-if="!chosenRooms.length" class="text-slate-500">Choose rooms to see who goes where.</span>
                        <span v-else-if="short" class="font-medium text-red-700 dark:text-red-400">{{ short }} student{{ short === 1 ? '' : 's' }} still without a seat: choose another room{{ mode === 'bench' ? ' or move a class to another place' : '' }}.</span>
                        <span v-else-if="total" class="font-medium text-emerald-700 dark:text-emerald-400">✓ Everyone has a seat</span>
                    </p>
                    <ul v-if="mode !== 'bench' && preview.length" class="space-y-2">
                        <li v-for="(p, i) in preview" :key="p.room.id">
                            <div class="mb-1 flex items-center justify-between text-xs"><span class="font-semibold">{{ i + 1 }}. {{ p.room.name }}</span><span class="text-slate-500">{{ p.n }} of {{ free(p.room) }} free seats<template v-if="p.free"> · {{ p.free }} empty</template></span></div>
                            <div class="flex h-7 overflow-hidden rounded-md bg-slate-200 dark:bg-slate-800">
                                <div v-for="b in p.by" :key="b.id" class="flex items-center justify-center overflow-hidden whitespace-nowrap px-1 text-[11px] font-medium text-white" :style="{ width: (b.n / cap(p.room)) * 100 + '%', background: hue(b.id) }" :title="`${b.label}: ${b.n}`">{{ b.label }}: {{ b.n }}</div>
                            </div>
                        </li>
                    </ul>
                </div>

                <div class="mt-3 flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary" :disabled="!canArrange" @click="arrange">{{ busy ? 'Arranging…' : 'Arrange seats' }}</button>
                    <button v-if="plan.length" type="button" class="btn btn-danger" @click="clear">Clear whole plan</button>
                </div>
            </section>

            <!-- 3. the plan -->
            <section v-if="plan.length" class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-3 font-semibold"><span class="mr-2 inline-flex h-6 w-6 items-center justify-center rounded-full bg-blue-600 text-xs text-white">3</span>Seat plan</h2>

                <div class="mb-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    <div v-for="r in plan" :key="r.room_id" class="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                        <div class="flex items-center justify-between"><b>{{ r.room }}</b><span class="text-xs text-slate-500">{{ r.count }} of {{ r.capacity }}</span></div>
                        <div class="my-2 flex h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div v-for="c in r.classes" :key="c.id" :style="{ width: (c.n / r.capacity) * 100 + '%', background: hue(c.id) }" :title="`${c.label}: ${c.n}`"></div></div>
                        <p class="text-xs text-slate-600 dark:text-slate-400"><span v-for="(c, i) in r.classes" :key="c.id"><template v-if="i"> · </template>{{ c.label }}: {{ c.n }}</span></p>
                        <a class="mt-2 inline-block text-xs font-medium text-blue-700 hover:underline dark:text-blue-400" target="_blank" rel="noopener" :href="route('exam.print.seats', { exam: examId, mode: 'door', room: r.room_id })">Print door sheet</a>
                    </div>
                </div>
                <p class="field-label">Show and print these classes</p>
                <div class="mb-1 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                    <button v-for="c in seated" :key="c.id" type="button" role="checkbox" :aria-checked="picked.includes(c.id)" :title="c.label" class="flex min-w-0 items-center gap-2 rounded-lg border px-3 py-2 text-left transition-colors" :class="chip(picked.includes(c.id))" @click="picked = picked.includes(c.id) ? picked.filter((x) => x !== c.id) : [...picked, c.id]">
                        <span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded border text-[10px] leading-none" :class="picked.includes(c.id) ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-400'">{{ picked.includes(c.id) ? '✓' : '' }}</span>
                        <span class="min-w-0 flex-1 truncate">{{ c.label }}</span><span class="shrink-0 text-xs text-slate-500">{{ c.count }}</span>
                    </button>
                </div>
                <p class="mb-3 text-xs text-slate-500">
                    <button type="button" class="font-medium text-blue-700 hover:underline dark:text-blue-400" @click="tickAll">{{ allSeated ? 'Clear' : 'Select all' }}</button><template v-if="picked.length && !allSeated"> · <button type="button" class="font-medium text-blue-700 hover:underline dark:text-blue-400" @click="picked = []">Clear</button></template>
                    · Nothing ticked means all classes. The list and the print buttons below use {{ printScope }}.
                </p>

                <div class="mb-4 flex flex-wrap gap-2">
                    <a class="btn shrink-0" target="_blank" rel="noopener" :href="printUrl('door')" title="One page for each room, to stick on the room's door">Room door sheets</a>
                    <a class="btn shrink-0" target="_blank" rel="noopener" :href="printUrl('class')" title="One page for each class: roll, name, room and seat">Class-wise lists</a>
                    <a class="btn shrink-0" target="_blank" rel="noopener" :href="printUrl('map')" title="The benches of each room">Bench maps</a>
                    <a class="btn shrink-0" target="_blank" rel="noopener" :href="tokenUrl" title="One cut-out slip for each student">Seat tokens</a>
                </div>

                <div class="mb-3"><input v-model="q" type="search" class="field max-w-xs" placeholder="Find a name, roll or room" aria-label="Find a name, roll or room"></div>
                <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-800">
                    <table class="data-table w-full min-w-[640px]">
                        <thead><tr><th>Class</th><th>Roll</th><th>Name</th><th>Room</th><th>Seat</th><th>Row</th><th>Bench</th></tr></thead>
                        <tbody>
                            <tr v-for="(s, i) in rows.data" :key="i"><td>{{ s.class }}</td><td>{{ s.roll }}</td><td class="font-medium">{{ s.name }}</td><td>{{ s.room }}</td><td class="font-semibold">{{ s.seat }}</td><td>{{ s.row }}</td><td>{{ s.bench }}</td></tr>
                            <tr v-if="!rows.data.length"><td colspan="7" class="py-10 text-center text-slate-500">No student found for this choice.</td></tr>
                        </tbody>
                    </table>
                    <Pager :page="rows" />
                </div>
            </section>
        </template>
    </Shell>
</template>
