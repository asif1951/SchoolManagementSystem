<script setup>
/** On the dashboard: the teachers and staff whose approved leave includes today. */
import { Link, usePage } from '@inertiajs/vue3'
import { computed, onMounted, ref } from 'vue'

const page = usePage()
const allowed = computed(() => (page.props.auth?.abilities ?? []).some((a) => ['*', 'hr.view', 'hr.leave', 'hr.leave_approve'].includes(a)))
const reports = computed(() => (page.props.auth?.abilities ?? []).some((a) => ['*', 'hr.leave', 'hr.leave_approve'].includes(a)))
const list = ref(null)
onMounted(async () => {
    if (!allowed.value) return
    try { list.value = (await window.axios.get(route('hr.leave.today'))).data } catch { list.value = null }       // the screen works without this box
})
</script>

<template>
    <section v-if="list" class="rounded-lg border border-slate-200 bg-white p-4 text-sm text-slate-800 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200">
        <div class="flex items-center justify-between gap-2">
            <h2 class="font-semibold">On leave today ({{ list.length }})</h2>
            <Link v-if="reports" :href="route('hr.leave.reports', { type: 'today' })" class="text-xs font-medium text-brand-700 hover:underline dark:text-brand-300">Open</Link>
        </div>
        <p v-if="!list.length" class="mt-2 text-slate-500">No teacher or staff member is on leave today.</p>
        <ul v-else class="mt-2 flex max-h-40 flex-wrap gap-1.5 overflow-y-auto">
            <li v-for="p in list" :key="p.id" class="badge bg-orange-100 text-orange-900" :title="`${p.designation} · until ${p.until}${p.substitute ? ' · substitute: ' + p.substitute : ''}`">{{ p.name }} · {{ p.type }}{{ p.half ? ' (half)' : '' }}</li>
        </ul>
    </section>
</template>
