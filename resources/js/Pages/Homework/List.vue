<script setup>
import Frame from '@/Components/Homework/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { Link, router } from '@inertiajs/vue3'

const props = defineProps({ manages: Boolean, filters: Object, rows: Object, classes: Array, subjects: Array, teachers: Array })
const filters = useFilters('homework.list', props.filters)

const day = (d) => new Date(`${d}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
const remove = (r) => window.confirm(`Delete the ${r.subject} homework of ${r.class}?`) && router.delete(route('homework.destroy', r.id), { preserveScroll: true, preserveState: true })
const field = 'rounded-lg border-slate-300 bg-white text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'
</script>

<template>
    <Frame tab="list">
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <input v-model="filters.search" type="search" placeholder="Search homework…" aria-label="Search" :class="['w-full sm:w-56', field]" />
            <select v-model="filters.class" aria-label="Class" :class="field">
                <option value="">All classes</option>
                <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option>
            </select>
            <select v-model="filters.subject" aria-label="Subject" :class="field">
                <option value="">All subjects</option>
                <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option>
            </select>
            <select v-if="manages" v-model="filters.teacher" aria-label="Teacher" :class="field">
                <option value="">All teachers</option>
                <option v-for="t in teachers" :key="t.id" :value="t.id">{{ t.name }}</option>
            </select>
            <label class="flex items-center gap-1 text-sm">From <input v-model="filters.from" type="date" :class="field" /></label>
            <label class="flex items-center gap-1 text-sm">To <input v-model="filters.to" type="date" :class="field" /></label>
        </div>

        <div v-if="rows.data.length" class="space-y-2">
            <article v-for="r in rows.data" :key="r.id" class="rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <span class="font-semibold text-slate-900 dark:text-white">{{ r.subject }}</span>
                    <span class="text-sm">{{ r.class }}</span>
                    <span class="text-xs text-slate-500 dark:text-slate-400">{{ day(r.date) }}<template v-if="r.due_on"> · due {{ day(r.due_on) }}</template><template v-if="r.teacher"> · {{ r.teacher }}</template></span>
                    <span class="ml-auto flex gap-3 text-sm">
                        <Link :href="route('homework', { date: r.date })" class="font-medium text-brand-700 hover:underline dark:text-brand-300">Open day</Link>
                        <button v-if="r.can_delete" type="button" class="font-medium text-red-600 hover:underline" @click="remove(r)">Delete</button>
                    </span>
                </div>
                <p class="mt-1 whitespace-pre-line break-words text-sm">{{ r.body }}</p>
            </article>
        </div>
        <p v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900">No homework found.</p>

        <Pager :page="rows" />
    </Frame>
</template>
