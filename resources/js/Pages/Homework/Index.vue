<script setup>
import Card from '@/Components/Homework/Card.vue'
import Frame from '@/Components/Homework/Frame.vue'
import { router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({
    date: String, today: String, closed: String, manages: Boolean, hasRecord: Boolean,
    teachers: Array, classOptions: Array, filters: Object, cards: Array, summary: Object, pages: Object,
})

// a saved card changes on the screen at once, without loading the page again
const cards = ref([])
const given = ref(0)
watch(() => [props.cards, props.summary], () => {
    cards.value = props.cards.map((c) => ({ ...c }))
    given.value = props.summary.given
}, { immediate: true })

const saved = (items) => {
    for (const [key, homework] of Object.entries(items)) {
        const [classId, subjectId] = key.split('-').map(Number)
        const card = cards.value.find((c) => c.key === key)
        // a section not on this page was still waiting, so it counts too
        if (!card || !card.homework) given.value++
        if (card) card.homework = homework
        cards.value.filter((c) => c.subject_id === subjectId).forEach((c) => { c.sections = c.sections.filter((s) => s.id !== classId) })
    }
}
const deleted = (key) => {
    const card = cards.value.find((c) => c.key === key)
    if (card?.homework) { card.homework = null; given.value-- }
}

const go = (change) => {
    const q = { date: props.date, teacher: props.filters.teacher, class: props.filters.class, status: props.filters.status, ...change }
    router.get(route('homework'), Object.fromEntries(Object.entries(q).filter(([, v]) => v)), { preserveState: true, preserveScroll: true, replace: true })
}
const pick = (date) => go({ date, class: null, page: null })
const shift = (days) => {
    const d = new Date(`${props.date}T12:00:00Z`)
    d.setUTCDate(d.getUTCDate() + days)
    pick(d.toISOString().slice(0, 10))
}
const title = computed(() => new Date(`${props.date}T00:00:00`).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }))
const percent = computed(() => (props.summary.total ? Math.min(100, Math.round((given.value / props.summary.total) * 100)) : 0))

const field = 'rounded-lg border-slate-300 bg-white text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'
const button = 'rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium hover:bg-slate-100 disabled:opacity-40 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800'
</script>

<template>
    <Frame tab="day">
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <button type="button" :class="button" aria-label="Previous day" @click="shift(-1)">‹</button>
            <input type="date" :value="date" aria-label="Date" :class="field" @change="$event.target.value && pick($event.target.value)" />
            <button type="button" :class="button" aria-label="Next day" @click="shift(1)">›</button>
            <button v-if="date !== today" type="button" :class="button" @click="pick(today)">Today</button>
            <span class="text-sm font-semibold">{{ title }}</span>
        </div>

        <div class="mb-4 flex flex-wrap items-center gap-2">
            <select v-if="manages" :value="filters.teacher ?? ''" aria-label="Teacher" :class="field" @change="go({ teacher: $event.target.value, class: null, page: null })">
                <option value="">All teachers</option>
                <option v-for="t in teachers" :key="t.id" :value="t.id">{{ t.name }}</option>
            </select>
            <select :value="filters.class ?? ''" aria-label="Class" :class="field" @change="go({ class: $event.target.value, page: null })">
                <option value="">All classes</option>
                <option v-for="c in classOptions" :key="c.id" :value="c.id">{{ c.label }}</option>
            </select>
            <select :value="filters.status" aria-label="Status" :class="field" @change="go({ status: $event.target.value, page: null })">
                <option value="">Given and not given</option>
                <option value="pending">Not given</option>
                <option value="given">Given</option>
            </select>
            <div v-if="summary.total" class="ml-auto flex items-center gap-2 text-sm">
                <span class="font-semibold">{{ given }} of {{ summary.total }} given</span>
                <span class="h-2 w-28 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><span class="block h-full bg-green-600 transition-all" :style="{ width: `${percent}%` }" /></span>
            </div>
        </div>

        <div v-if="cards.length" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <Card v-for="c in cards" :key="`${date}-${c.key}`" :card="c" :date="date" @saved="saved" @deleted="deleted" />
        </div>
        <div v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
            <template v-if="!manages && !hasRecord">Your login is not linked to a teacher record. Ask the office to link it in HR.</template>
            <template v-else-if="closed">No class on this day: {{ closed }}.</template>
            <template v-else-if="summary.total">Nothing matches these filters.</template>
            <template v-else>The routine has no class for this day. Homework appears here for the subjects placed in the class routine.</template>
        </div>

        <nav v-if="pages.last > 1" class="flex items-center justify-between py-3 text-sm" aria-label="Pages">
            <button type="button" :class="button" :disabled="pages.page <= 1" @click="go({ page: pages.page - 1 })">‹ Previous</button>
            <span class="text-slate-500 dark:text-slate-400">Page {{ pages.page }} of {{ pages.last }}</span>
            <button type="button" :class="button" :disabled="pages.page >= pages.last" @click="go({ page: pages.page + 1 })">Next ›</button>
        </nav>
    </Frame>
</template>
