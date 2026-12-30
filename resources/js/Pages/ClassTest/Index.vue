<script setup>
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import PublishButton from '@/Components/ClassTest/PublishButton.vue'
import { button, empty, field, label, panel, primary } from '@/lib/ui'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({ manages: Boolean, today: String, options: Array, filters: Object, rows: Object, classes: Array, subjects: Array, teachers: Array })

// ---- a new test -------------------------------------------------------
const form = useForm({ class_id: null, subject_id: null, title: '', date: props.today, full_marks: 20 })
const chips = computed(() => props.options.length <= 12)
const pairClasses = computed(() => [...new Map(props.options.map((o) => [o.class_id, o.class])).entries()])
const pairSubjects = computed(() => props.options.filter((o) => o.class_id === form.class_id))
const chosen = computed(() => props.options.find((o) => o.class_id === form.class_id && o.subject_id === form.subject_id))

// the usual name follows the chosen class and subject, until the teacher writes their own
const suggested = ref('')
watch(chosen, (o) => {
    if (!o || (form.title && form.title !== suggested.value)) return
    suggested.value = `Class Test ${o.next}`
    form.title = suggested.value
})
const pick = (o) => { form.class_id = o.class_id; form.subject_id = o.subject_id }
const pickClass = (id) => {
    form.class_id = id ? Number(id) : null
    form.subject_id = pairSubjects.value.length === 1 ? pairSubjects.value[0].subject_id : null
}
if (props.options.length === 1) pick(props.options[0])
const create = () => form.post(route('class-tests.store'))

// ---- the list ---------------------------------------------------------
const filters = useFilters('class-tests', props.filters)
const filtered = computed(() => Object.values(filters).some((v) => v !== '' && v !== null))
const clear = () => Object.keys(filters).forEach((k) => { filters[k] = '' })
const day = (d) => new Date(`${d}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
const done = (r) => r.students > 0 && r.entered >= r.students
const badge = (r) => (done(r) ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300')
</script>

<template>
    <Head title="Class Test" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="max-w-[1500px] space-y-4 px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <!-- new test -->
                <section :class="panel">
                    <h2 class="mb-3 text-sm font-semibold text-slate-900 dark:text-white">New class test</h2>
                    <p v-if="!options.length" class="text-sm text-slate-500 dark:text-slate-400">You have no subject to test yet. Ask the office to assign your classes under Subject Teachers or in the class routine.</p>
                    <form v-else class="space-y-3" @submit.prevent="create">
                        <div v-if="chips">
                            <span :class="label">1. Class and subject</span>
                            <div class="grid grid-cols-2 gap-2 lg:grid-cols-3 xl:grid-cols-4">
                                <button v-for="o in options" :key="`${o.class_id}-${o.subject_id}`" type="button" :aria-pressed="chosen === o"
                                        :class="['min-w-0 rounded-lg border px-3 py-2 text-left', chosen === o ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-300 hover:border-brand-600 hover:bg-brand-50 dark:border-slate-700 dark:hover:bg-slate-800']"
                                        @click="pick(o)">
                                    <span class="line-clamp-2 text-sm font-semibold leading-tight">{{ o.subject }}</span>
                                    <span class="block truncate text-xs opacity-80">{{ o.class }}</span>
                                </button>
                            </div>
                        </div>
                        <div v-else class="grid gap-3 sm:grid-cols-2">
                            <label>
                                <span :class="label">1. Class</span>
                                <select :value="form.class_id ?? ''" :class="field" @change="pickClass($event.target.value)">
                                    <option value="">Choose a class</option>
                                    <option v-for="[id, name] in pairClasses" :key="id" :value="id">{{ name }}</option>
                                </select>
                            </label>
                            <label>
                                <span :class="label">Subject</span>
                                <select :value="form.subject_id ?? ''" :class="field" @change="form.subject_id = Number($event.target.value) || null">
                                    <option value="">{{ form.class_id ? 'Choose a subject' : 'Choose a class first' }}</option>
                                    <option v-for="o in pairSubjects" :key="o.subject_id" :value="o.subject_id">{{ o.subject }}</option>
                                </select>
                            </label>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1.5fr_1fr_1.4fr_auto]">
                            <label>
                                <span :class="label">2. Name of the test</span>
                                <input v-model="form.title" type="text" maxlength="150" placeholder="Class Test 1" :class="field" />
                            </label>
                            <label>
                                <span :class="label">Date</span>
                                <input v-model="form.date" type="date" :class="field" />
                            </label>
                            <div>
                                <span :class="label">Full marks</span>
                                <div class="flex gap-1">
                                    <button v-for="n in [10, 20, 25, 50]" :key="n" type="button" :class="['h-10 w-11 shrink-0 rounded-lg border text-sm font-semibold', Number(form.full_marks) === n ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-300 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800']" @click="form.full_marks = n">{{ n }}</button>
                                    <input v-model="form.full_marks" type="number" min="1" max="1000" step="any" aria-label="Full marks" :class="[field, 'min-w-0']" />
                                </div>
                            </div>
                            <div class="flex items-end">
                                <button type="submit" :class="[primary, 'w-full whitespace-nowrap']" :disabled="!chosen || !form.title.trim() || !form.date || !form.full_marks || form.processing">
                                    {{ form.processing ? 'Creating…' : 'Create and enter marks' }}
                                </button>
                            </div>
                        </div>
                    </form>
                </section>

                <!-- filters -->
                <section :class="panel">
                    <div :class="['grid grid-cols-2 gap-3', manages ? 'lg:grid-cols-5 2xl:grid-cols-[1.4fr_1fr_1fr_1fr_1fr_1fr_1fr_1fr_auto]' : 'lg:grid-cols-4 2xl:grid-cols-[1.4fr_1fr_1fr_1fr_1fr_1fr_1fr_auto]']">
                        <label :class="['col-span-2', manages ? '2xl:col-span-1' : 'lg:col-span-1']">
                            <span :class="label">Search</span>
                            <input v-model="filters.search" type="search" placeholder="Name of the test…" :class="field" />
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
                            <span :class="label">Marks</span>
                            <select v-model="filters.state" :class="field">
                                <option value="">Any</option>
                                <option value="pending">Not finished</option>
                                <option value="done">Finished</option>
                            </select>
                        </label>
                        <label>
                            <span :class="label">Website</span>
                            <select v-model="filters.website" :class="field">
                                <option value="">Any</option>
                                <option value="yes">Published</option>
                                <option value="no">Not published</option>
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
                </section>

                <div v-if="rows.data.length">
                    <div class="hidden overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm xl:block dark:border-slate-800 dark:bg-slate-900">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                                <tr>
                                    <th class="px-3 py-3">Date</th>
                                    <th class="w-full px-3 py-3">Test</th>
                                    <th class="px-3 py-3">Class</th>
                                    <th class="px-3 py-3 text-right">Full</th>
                                    <th class="px-3 py-3 text-center">Marks</th>
                                    <th class="whitespace-nowrap px-3 py-3 text-right">Avg / High</th>
                                    <th class="px-3 py-3 text-center">Website</th>
                                    <th class="px-3 py-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                <tr v-for="r in rows.data" :key="r.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                    <td class="whitespace-nowrap px-3 py-3">{{ day(r.date) }}</td>
                                    <td class="px-3 py-3">
                                        <span class="font-semibold text-slate-900 dark:text-white">{{ r.title }}</span>
                                        <span class="block text-xs text-slate-500 dark:text-slate-400">{{ r.subject }}<template v-if="manages && r.teacher"> · {{ r.teacher }}</template></span>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3">{{ r.class }}</td>
                                    <td class="px-3 py-3 text-right tabular-nums">{{ r.full }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-center"><span :class="['rounded-full px-2.5 py-1 text-xs font-semibold tabular-nums', badge(r)]">{{ r.entered }} / {{ r.students }}</span></td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ r.average ?? '—' }} / {{ r.highest ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-center"><PublishButton :test="r" :entered="r.entered" class="!h-9" /></td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right"><Link v-if="r.entered" :href="route('class-tests.result', r.id)" class="mr-4 font-semibold text-brand-700 hover:underline dark:text-brand-300">Result</Link><Link :href="route('class-tests.show', r.id)" class="font-semibold text-brand-700 hover:underline dark:text-brand-300">{{ done(r) ? 'Open' : 'Enter marks' }}</Link></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="grid gap-3 md:grid-cols-2 xl:hidden">
                        <div v-for="r in rows.data" :key="r.id" class="flex min-w-0 flex-col rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 class="truncate text-sm font-semibold text-slate-900 dark:text-white">{{ r.title }}</h3>
                                    <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ r.subject }} · {{ r.class }}</p>
                                </div>
                                <span :class="['shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold tabular-nums', badge(r)]">{{ r.entered }} / {{ r.students }}</span>
                            </div>
                            <p class="mt-3 flex justify-between gap-2 border-t border-slate-100 pt-2 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400">
                                <span>{{ day(r.date) }} · full {{ r.full }}</span>
                                <span>avg {{ r.average ?? '—' }} · high {{ r.highest ?? '—' }}</span>
                            </p>
                            <div class="mt-auto flex flex-wrap gap-2 pt-3">
                                <PublishButton :test="r" :entered="r.entered" class="flex-1" />
                                <Link :href="route('class-tests.show', r.id)" :class="[button, 'flex flex-1 items-center justify-center']">{{ done(r) ? 'Open' : 'Enter marks' }}</Link>
                                <Link v-if="r.entered" :href="route('class-tests.result', r.id)" :class="[primary, 'flex flex-1 items-center justify-center']">Result</Link>
                            </div>
                        </div>
                    </div>
                </div>
                <p v-else :class="empty">{{ filtered ? 'No class test matches these filters.' : 'No class test yet. Make the first one above.' }}</p>

                <Pager :page="rows" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
