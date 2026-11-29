<script setup>
/** Committees whose term ends soon. Loads itself unless it is given the list. */
import { Link, usePage } from '@inertiajs/vue3'
import { computed, onMounted, ref } from 'vue'

const props = defineProps({ items: { type: Array, default: null } })
const page = usePage()
const allowed = computed(() => (page.props.auth?.abilities ?? []).some((a) => ['*', 'hr.view', 'hr.committees'].includes(a)))
const loaded = ref([])
const list = computed(() => props.items ?? loaded.value)
onMounted(async () => {
    if (props.items || !allowed.value) return
    try { loaded.value = (await window.axios.get(route('hr.reminders'))).data } catch { loaded.value = [] }       // the screen works without this box
})
const when = (d) => (d < 0 ? `ended ${-d} day(s) ago` : d === 0 ? 'ends today' : `ends in ${d} day(s)`)
</script>

<template>
    <section v-if="list.length" class="rounded-lg border border-orange-300 bg-orange-50 p-4 text-sm text-orange-950 dark:border-orange-800 dark:bg-orange-950/40 dark:text-orange-100" role="status">
        <h2 class="font-semibold">Committee term reminder</h2>
        <ul class="mt-1 space-y-1"><li v-for="c in list" :key="c.id"><Link :href="route('hr.committees.show', c.id)" class="font-medium underline">{{ c.type }}</Link> {{ when(c.days_left) }} ({{ c.ends_on }}). Form the next committee.</li></ul>
    </section>
</template>
