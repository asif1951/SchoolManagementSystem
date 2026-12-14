<script setup>
import Card from '@/Components/Homework/Card.vue'
import Frame from '@/Components/Homework/Frame.vue'
import { button, empty, field, label, panel } from '@/Components/Homework/ui'
import Pager from '@/Components/Pager.vue'
import { router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({
    date: String, today: String, closed: String, manages: Boolean, hasRecord: Boolean,
    teachers: Array, classOptions: Array, subjectOptions: Array, filters: Object, cards: Array, summary: Object, pager: Object,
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
    const q = { date: props.date, ...props.filters, ...change }
    router.get(route('homework'), Object.fromEntries(Object.entries(q).filter(([, v]) => v)), { preserveState: true, preserveScroll: true, replace: true })
}
const pick = (date) => go({ date, class: null, subject: null })
const shift = (days) => {
    const d = new Date(`${props.date}T12:00:00Z`)
    d.setUTCDate(d.getUTCDate() + days)
    pick(d.toISOString().slice(0, 10))
}
const title = computed(() => new Date(`${props.date}T00:00:00`).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }))
const percent = computed(() => (props.summary.total ? Math.min(100, Math.round((given.value / props.summary.total) * 100)) : 0))
const tabs = computed(() => [['', 'All', props.summary.total], ['pending', 'Pending', Math.max(0, props.summary.total - given.value)], ['given', 'Given', given.value]])
</script>

<template>
    <Frame tab="day">
        <div :class="['mb-4', panel]">
            <div :class="['grid gap-3 sm:grid-cols-2', manages ? 'xl:grid-cols-[minmax(21rem,1.4fr)_1fr_1fr_1fr]' : 'xl:grid-cols-[minmax(21rem,1.4fr)_1fr_1fr]']">
                <div :class="manages ? '' : 'sm:col-span-2 xl:col-span-1'">
                    <span :class="label">Date</span>
                    <div class="flex gap-2">
                        <button type="button" :class="button" aria-label="Previous day" @click="shift(-1)">‹</button>
                        <input type="date" :value="date" aria-label="Date" :class="[field, 'min-w-0 flex-1']" @change="$event.target.value && pick($event.target.value)" />
                        <button type="button" :class="button" aria-label="Next day" @click="shift(1)">›</button>
                        <button type="button" :class="button" :disabled="date === today" @click="pick(today)">Today</button>
                    </div>
                </div>
                <label v-if="manages">
                    <span :class="label">Teacher</span>
                    <select :value="filters.teacher ?? ''" :class="field" @change="go({ teacher: $event.target.value, class: null, subject: null })">
                        <option value="">All teachers</option>
                        <option v-for="t in teachers" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                </label>
                <label>
                    <span :class="label">Class</span>
                    <select :value="filters.class ?? ''" :class="field" @change="go({ class: $event.target.value })">
                        <option value="">All classes</option>
                        <option v-for="c in classOptions" :key="c.id" :value="c.id">{{ c.label }}</option>
                    </select>
                </label>
                <label>
                    <span :class="label">Subject</span>
                    <select :value="filters.subject ?? ''" :class="field" @change="go({ subject: $event.target.value })">
                        <option value="">All subjects</option>
                        <option v-for="s in subjectOptions" :key="s.id" :value="s.id">{{ s.name }}</option>
                    </select>
                </label>
            </div>

            <div class="mt-3 flex flex-col gap-3 border-t border-slate-100 pt-3 md:flex-row md:items-center md:justify-between dark:border-slate-800">
                <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ title }}</p>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <div v-if="summary.total" class="flex items-center gap-2 text-sm">
                        <span class="whitespace-nowrap text-slate-500 dark:text-slate-400">{{ given }} of {{ summary.total }} given</span>
                        <span class="h-2 flex-1 overflow-hidden rounded-full bg-slate-200 sm:w-32 sm:flex-none dark:bg-slate-800"><span class="block h-full bg-green-600 transition-all" :style="{ width: `${percent}%` }" /></span>
                    </div>
                    <div class="grid grid-cols-3 gap-1 rounded-lg bg-slate-100 p-1 text-sm font-semibold dark:bg-slate-950" role="group" aria-label="Status">
                        <button v-for="[value, name, count] in tabs" :key="value" type="button" :aria-pressed="filters.status === value"
                                :class="['whitespace-nowrap rounded-md px-3 py-1.5', filters.status === value ? 'bg-white text-brand-800 shadow-sm dark:bg-slate-800 dark:text-brand-200' : 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white']"
                                @click="go({ status: value })">{{ name }} <span class="text-xs font-medium opacity-70">{{ count }}</span></button>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="cards.length" class="grid gap-4 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
            <Card v-for="c in cards" :key="`${date}-${c.key}`" :card="c" :date="date" @saved="saved" @deleted="deleted" />
        </div>
        <div v-else :class="empty">
            <template v-if="!manages && !hasRecord">Your login is not linked to a teacher record. Ask the office to link it in HR.</template>
            <template v-else-if="closed">No class on this day: {{ closed }}.</template>
            <template v-else-if="summary.total">Nothing matches these filters.</template>
            <template v-else>The routine has no class for this day. Homework appears here for the subjects placed in the class routine.</template>
        </div>

        <Pager :page="pager" />
    </Frame>
</template>
