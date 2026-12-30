<script setup>
import Pager from '@/Components/Pager.vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { useFilters } from '@/composables/useFilters'
import PublishButton from '@/Components/ClassTest/PublishButton.vue'
import { button, empty, field, panel, primary } from '@/lib/ui'
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref, watch } from 'vue'

const props = defineProps({ test: Object, search: String, stats: Object, students: Object })

const term = ref(props.search)
let timer
watch(term, (v) => {
    clearTimeout(timer)
    timer = setTimeout(() => router.get(route('class-tests.result', props.test.id), v.trim() ? { search: v.trim() } : {}, { preserveState: true, preserveScroll: true, replace: true }), 350)
})
onBeforeUnmount(() => clearTimeout(timer))

const day = (d) => new Date(`${d}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
const left = computed(() => Math.max(0, props.stats.students - props.stats.entered))
const cards = computed(() => [
    ['Students', props.stats.students],
    ['Absent', props.stats.absent],
    ['Average', props.stats.average ?? '—'],
    ['Highest', props.stats.highest ?? '—'],
])
const medal = (p) => ({
    1: 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200',
    2: 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-100',
    3: 'bg-orange-100 text-orange-800 dark:bg-orange-950 dark:text-orange-300',
})[p] ?? 'text-slate-600 dark:text-slate-300'
</script>

<template>
    <Head :title="`Result: ${test.title}`" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <section :class="[panel, 'flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between']">
                    <div class="min-w-0">
                        <Link :href="route('class-tests')" class="text-xs font-semibold text-brand-700 hover:underline dark:text-brand-300">‹ All class tests</Link>
                        <h2 class="truncate text-lg font-semibold text-slate-900 dark:text-white">Result: {{ test.title }}</h2>
                        <p class="text-sm text-slate-500 dark:text-slate-400">{{ test.subject }} · {{ test.class }} · {{ day(test.date) }} · full marks {{ test.full }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-2 sm:flex">
                        <PublishButton :test="test" :entered="stats.entered" class="col-span-2" />
                        <Link :href="route('class-tests.show', test.id)" :class="[button, 'flex items-center justify-center']">Edit marks</Link>
                        <a :href="route('class-tests.result.print', test.id)" target="_blank" rel="noopener" :class="[primary, 'flex items-center justify-center']">Print</a>
                    </div>
                </section>

                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <div v-for="[name, figure] in cards" :key="name" :class="panel">
                        <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ name }}</p>
                        <p class="text-xl font-semibold tabular-nums text-slate-900 dark:text-white">{{ figure }}</p>
                    </div>
                </div>

                <p v-if="left" class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-300">{{ left }} {{ left === 1 ? 'student has' : 'students have' }} no mark yet and {{ left === 1 ? 'is' : 'are' }} not in the result.</p>

                <input v-model="term" type="search" maxlength="60" placeholder="Find a student: name, ID or roll" aria-label="Find a student" :class="[field, 'sm:!max-w-xs']" />

                <div v-if="students.data.length" class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                            <tr>
                                <th class="px-3 py-3 text-center sm:px-4">Position</th>
                                <th class="px-3 py-3 text-center sm:px-4">Roll</th>
                                <th class="w-full px-3 py-3 sm:px-4">Student</th>
                                <th class="px-3 py-3 text-right sm:px-4">Marks</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <tr v-for="s in students.data" :key="s.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                <td class="px-3 py-2.5 text-center sm:px-4"><span :class="['inline-flex h-8 min-w-8 items-center justify-center rounded-full px-2 font-semibold tabular-nums', medal(s.position)]">{{ s.position ?? '—' }}</span></td>
                                <td class="px-3 py-2.5 text-center tabular-nums sm:px-4">{{ s.roll || '—' }}</td>
                                <td class="min-w-[9rem] px-3 py-2.5 sm:px-4">
                                    <span class="block font-medium text-slate-900 dark:text-white">{{ s.name }}</span>
                                    <span class="block text-xs text-slate-400">{{ s.code }}</span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums sm:px-4">
                                    <span v-if="s.absent" class="text-xs font-semibold text-red-600 dark:text-red-400">Absent</span>
                                    <template v-else><b class="text-slate-900 dark:text-white">{{ s.mark }}</b> <span class="text-slate-400">/ {{ test.full }}</span></template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else :class="empty">{{ search ? 'No student matches.' : 'No marks have been entered for this test yet.' }}</p>

                <Pager :page="students" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
