<script setup>
import Frame from '@/Components/Homework/Frame.vue'
import { button, empty, field, label, panel } from '@/Components/Homework/ui'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { Link, router } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({ manages: Boolean, filters: Object, rows: Object, classes: Array, subjects: Array, teachers: Array })
const filters = useFilters('homework.list', props.filters)

const filtered = computed(() => Object.values(filters).some((v) => v !== '' && v !== null))
const clear = () => Object.keys(filters).forEach((k) => { filters[k] = '' })
const day = (d) => new Date(`${d}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
const remove = (r) => window.confirm(`Delete the ${r.subject} homework of ${r.class}?`) && router.delete(route('homework.destroy', r.id), { preserveScroll: true, preserveState: true })
</script>

<template>
    <Frame tab="list">
        <div :class="['mb-4', panel]">
            <div :class="['grid grid-cols-2 gap-3', manages ? 'lg:grid-cols-4 2xl:grid-cols-[1.5fr_1fr_1fr_1fr_1fr_1fr_auto]' : 'lg:grid-cols-3 2xl:grid-cols-[1.5fr_1fr_1fr_1fr_1fr_auto]']">
                <label class="col-span-2 lg:col-span-1">
                    <span :class="label">Search</span>
                    <input v-model="filters.search" type="search" placeholder="Words of the homework…" :class="field" />
                </label>
                <label>
                    <span :class="label">Class</span>
                    <select v-model="filters.class" :class="field">
                        <option value="">All classes</option>
                        <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option>
                    </select>
                </label>
                <label>
                    <span :class="label">Subject</span>
                    <select v-model="filters.subject" :class="field">
                        <option value="">All subjects</option>
                        <option v-for="s in subjects" :key="s.id" :value="s.id">{{ s.name }}</option>
                    </select>
                </label>
                <label v-if="manages">
                    <span :class="label">Teacher</span>
                    <select v-model="filters.teacher" :class="field">
                        <option value="">All teachers</option>
                        <option v-for="t in teachers" :key="t.id" :value="t.id">{{ t.name }}</option>
                    </select>
                </label>
                <label>
                    <span :class="label">From</span>
                    <input v-model="filters.from" type="date" :class="field" />
                </label>
                <label>
                    <span :class="label">To</span>
                    <input v-model="filters.to" type="date" :class="field" />
                </label>
                <div class="flex items-end">
                    <button type="button" :class="[button, 'w-full whitespace-nowrap']" :disabled="!filtered" @click="clear">Clear filters</button>
                </div>
            </div>
        </div>

        <template v-if="rows.data.length">
            <!-- wide screens: a table -->
            <div class="hidden overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm lg:block dark:border-slate-800 dark:bg-slate-900">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                        <tr>
                            <th class="px-4 py-3">Date</th>
                            <th class="px-4 py-3">Class</th>
                            <th class="px-4 py-3">Subject</th>
                            <th class="w-full px-4 py-3">Homework</th>
                            <th v-if="manages" class="px-4 py-3">Teacher</th>
                            <th class="px-4 py-3">Due</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <tr v-for="r in rows.data" :key="r.id" class="align-top hover:bg-slate-50 dark:hover:bg-slate-800/40">
                            <td class="whitespace-nowrap px-4 py-3">{{ day(r.date) }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ r.class }}</td>
                            <td class="whitespace-nowrap px-4 py-3 font-semibold text-slate-900 dark:text-white">{{ r.subject }}</td>
                            <td class="min-w-[14rem] whitespace-pre-line break-words px-4 py-3">{{ r.body }}</td>
                            <td v-if="manages" class="whitespace-nowrap px-4 py-3">{{ r.teacher ?? '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ r.due_on ? day(r.due_on) : '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <Link :href="route('homework', { date: r.date })" class="font-medium text-brand-700 hover:underline dark:text-brand-300">Open day</Link>
                                <button v-if="r.can_delete" type="button" class="ml-3 font-medium text-red-600 hover:underline dark:text-red-400" @click="remove(r)">Delete</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- phones and tablets: cards -->
            <div class="grid gap-3 md:grid-cols-2 lg:hidden">
                <article v-for="r in rows.data" :key="r.id" class="flex min-w-0 flex-col rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h2 class="truncate text-sm font-semibold text-slate-900 dark:text-white">{{ r.subject }}</h2>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ r.class }}<template v-if="manages && r.teacher"> · {{ r.teacher }}</template></p>
                        </div>
                        <span class="shrink-0 text-xs font-semibold text-slate-500 dark:text-slate-400">{{ day(r.date) }}</span>
                    </div>
                    <p class="mt-2 flex-1 whitespace-pre-line break-words text-sm">{{ r.body }}</p>
                    <div class="mt-3 flex items-center justify-between gap-2 border-t border-slate-100 pt-2 text-sm dark:border-slate-800">
                        <span class="text-xs text-slate-500 dark:text-slate-400">{{ r.due_on ? `Due ${day(r.due_on)}` : '' }}</span>
                        <span class="flex gap-4">
                            <Link :href="route('homework', { date: r.date })" class="font-medium text-brand-700 dark:text-brand-300">Open day</Link>
                            <button v-if="r.can_delete" type="button" class="font-medium text-red-600 dark:text-red-400" @click="remove(r)">Delete</button>
                        </span>
                    </div>
                </article>
            </div>
        </template>
        <p v-else :class="empty">No homework found.</p>

        <Pager :page="rows" />
    </Frame>
</template>
