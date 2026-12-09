<script setup>
/**
 * The days the routine does not run: the weekly off days, and dated off days (holiday, vacation, closure)
 * or extra school days (make-up days). Every change here changes the daily routine, attendance and the
 * teaching plan at once. Filtering and paging are done by the server.
 */
import OffDayDialog from '@/Components/Routine/OffDayDialog.vue'
import Pager from '@/Components/Routine/Pager.vue'
import Toast from '@/Components/Routine/Toast.vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'

const props = defineProps({
    rows: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    types: { type: Object, default: () => ({}) },
    classes: { type: Array, default: () => [] },
    days: { type: Array, default: () => [] },
    workingDays: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
})

const toast = ref(null)

// ---- weekly off days --------------------------------------------------------------------------------------------
const weeklyOff = ref(props.days.filter((d) => !props.workingDays.includes(d.id)).map((d) => d.id))
watch(() => props.workingDays, (w) => { weeklyOff.value = props.days.filter((d) => !w.includes(d.id)).map((d) => d.id) })
const weeklyDirty = computed(() => [...weeklyOff.value].sort().join() !== props.days.filter((d) => !props.workingDays.includes(d.id)).map((d) => d.id).sort().join())
const savingWeekly = ref(false)
const saveWeekly = () => {
    if (weeklyOff.value.length >= 7) return toast.value?.show('error', 'At least one day must be a school day.')
    savingWeekly.value = true
    router.put(route('routine.off-days.weekly'), { off: weeklyOff.value }, {
        preserveScroll: true,
        onError: (e) => toast.value?.show('error', Object.values(e)[0]),
        onFinish: () => { savingWeekly.value = false },
    })
}

// ---- filters (the server filters) -------------------------------------------------------------------------------
const f = reactive({ ...props.filters })
const thisYear = new Date().getFullYear()
const yearOptions = computed(() => [...new Set([thisYear - 1, thisYear, thisYear + 1, Number(f.year)])].sort())

const load = () => {
    const query = Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '' && v != null))
    router.get(route('routine.off-days'), query, { preserveState: true, preserveScroll: true, replace: true })
}
let timer = null
watch(() => f.q, () => { clearTimeout(timer); timer = setTimeout(load, 350) })
onBeforeUnmount(() => clearTimeout(timer))

const clear = () => { Object.assign(f, { type: '', class_id: '', q: '' }); load() }

// ---- add, change, delete ----------------------------------------------------------------------------------------
const dialog = ref(null)            // { entry } or { preset }
const confirming = ref(null)        // the row about to be deleted
const deleting = ref(false)

const remove = () => {
    deleting.value = true
    router.delete(route('routine.off-days.destroy', confirming.value.id), {
        preserveScroll: true,
        onSuccess: () => { confirming.value = null },
        onError: (e) => toast.value?.show('error', Object.values(e)[0] || 'It could not be deleted.'),
        onFinish: () => { deleting.value = false },
    })
}

const kindBadge = (type) => ({
    holiday: 'border-red-300 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-300',
    vacation: 'border-orange-300 bg-orange-50 text-orange-800 dark:border-orange-800 dark:bg-orange-950/40 dark:text-orange-300',
    closure: 'border-slate-800 bg-slate-800 text-white',
    makeup: 'border-teal-300 bg-teal-50 text-teal-800 dark:border-teal-800 dark:bg-teal-950/40 dark:text-teal-300',
}[type] ?? 'border-slate-300 bg-slate-100 text-slate-700')
</script>

<template>
    <Head title="Off days" />

    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="mx-auto max-w-[1500px] px-3 py-5 sm:px-6 lg:px-8 lg:py-7">
                <nav class="mb-2 text-xs text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">Routine / <span class="font-medium text-slate-700 dark:text-slate-200">Off days</span></nav>

                <header class="mb-5 flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                    <div>
                        <h1 class="text-xl font-semibold text-slate-900 dark:text-white">Off days</h1>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">The routine does not run on these days. They also appear in the Academic Calendar, attendance and the teaching plan.</p>
                    </div>
                    <div class="flex gap-2">
                        <Link :href="route('routine.daily')" class="btn">Daily routine</Link>
                        <button v-if="can.manage" type="button" class="btn btn-primary" @click="dialog = { preset: {} }">+ Add off day</button>
                    </div>
                </header>

                <!-- weekly off days -->
                <section class="panel mb-4 p-4">
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Weekly off days</h2>
                    <p class="mb-3 mt-0.5 text-xs text-slate-500 dark:text-slate-400">Ticked days are off every week. The routine and attendance skip them.</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <label v-for="d in days" :key="d.id" class="inline-flex h-9 cursor-pointer items-center gap-2 rounded-md border px-3 text-sm"
                               :class="weeklyOff.includes(d.id) ? 'border-red-300 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/40 dark:text-red-300' : 'border-slate-300 bg-white dark:border-slate-700 dark:bg-slate-900'">
                            <input v-model="weeklyOff" type="checkbox" :value="d.id" :disabled="!can.manage" /> {{ d.en }}
                        </label>
                        <button v-if="can.manage" type="button" class="btn btn-primary ml-auto" :disabled="!weeklyDirty || savingWeekly" @click="saveWeekly">{{ savingWeekly ? 'Saving…' : 'Save weekly off days' }}</button>
                    </div>
                </section>

                <!-- filters -->
                <section class="panel mb-4 p-4">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
                        <div class="lg:col-span-4">
                            <label class="field-label" for="o-q">Search</label>
                            <input id="o-q" v-model="f.q" type="search" class="field" placeholder="Title" autocomplete="off" />
                        </div>
                        <div class="lg:col-span-2">
                            <label class="field-label" for="o-year">Year</label>
                            <select id="o-year" v-model="f.year" class="field" @change="load()">
                                <option v-for="y in yearOptions" :key="y" :value="String(y)">{{ y }}</option>
                            </select>
                        </div>
                        <div class="lg:col-span-2">
                            <label class="field-label" for="o-type">Kind</label>
                            <select id="o-type" v-model="f.type" class="field" @change="load()">
                                <option value="">All kinds</option>
                                <option v-for="(label, key) in types" :key="key" :value="key">{{ label }}</option>
                            </select>
                        </div>
                        <div class="lg:col-span-4">
                            <label class="field-label" for="o-class">Class</label>
                            <select id="o-class" v-model="f.class_id" class="field" @change="load()">
                                <option value="">All classes</option>
                                <option v-for="c in classes" :key="c.id" :value="String(c.id)">{{ c.label }}</option>
                            </select>
                        </div>
                    </div>
                    <div v-if="f.q || f.type || f.class_id" class="mt-3 text-right">
                        <button type="button" class="text-sm font-medium text-blue-700 hover:underline dark:text-blue-400" @click="clear">Clear filters</button>
                    </div>
                </section>

                <!-- list -->
                <section class="panel overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="data-table w-full min-w-[860px]">
                            <thead>
                                <tr>
                                    <th scope="col">Dates</th>
                                    <th scope="col">Title</th>
                                    <th scope="col">Kind</th>
                                    <th scope="col">For</th>
                                    <th scope="col">Routine</th>
                                    <th v-if="can.manage" scope="col" class="text-right"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in rows.data" :key="r.id">
                                    <td class="whitespace-nowrap">
                                        <span class="font-medium">{{ r.range }}</span>
                                        <span class="block text-xs text-slate-500">{{ r.days }} day{{ r.days > 1 ? 's' : '' }}<template v-if="r.repeat !== 'none'"> · every year</template></span>
                                    </td>
                                    <td>
                                        <span class="font-medium text-slate-900 dark:text-white">{{ r.title }}</span>
                                        <span v-if="r.title_bn" class="block text-xs text-slate-500" lang="bn">{{ r.title_bn }}</span>
                                        <span v-if="r.note" class="block text-xs text-slate-500">{{ r.note }}</span>
                                    </td>
                                    <td><span class="badge border" :class="kindBadge(r.type)">{{ r.type_label }}</span></td>
                                    <td class="max-w-[16rem]">
                                        <template v-if="r.audience === 'all'">Whole school</template>
                                        <template v-else>
                                            <span :title="r.classes.join(', ')">{{ r.classes.slice(0, 3).join(', ') }}<template v-if="r.classes.length > 3"> +{{ r.classes.length - 3 }} more</template></span>
                                        </template>
                                    </td>
                                    <td class="text-sm">
                                        <template v-if="r.type === 'makeup'">Runs {{ r.follows ? `${r.follows}’s` : 'that weekday’s' }} routine</template>
                                        <template v-else>No classes</template>
                                    </td>
                                    <td v-if="can.manage" class="whitespace-nowrap text-right">
                                        <template v-if="!r.exam">
                                            <button type="button" class="btn !h-8" @click="dialog = { entry: r }">Edit</button>
                                            <button type="button" class="btn btn-danger !h-8 ml-1" @click="confirming = r">Delete</button>
                                        </template>
                                        <span v-else class="text-xs text-slate-500">Set in the Exam module</span>
                                    </td>
                                </tr>
                                <tr v-if="!rows.data.length">
                                    <td :colspan="can.manage ? 6 : 5" class="py-14 text-center text-sm text-slate-500 dark:text-slate-400">No off days for these filters.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <Pager :page="rows" />
                </section>
            </div>
        </div>

        <OffDayDialog v-if="dialog" :entry="dialog.entry ?? null" :preset="dialog.preset ?? {}" :types="types" :classes="classes" :days="days"
                      @close="dialog = null" @saved="dialog = null" @failed="(m) => toast?.show('error', m)" />

        <!-- delete -->
        <div v-if="confirming" class="fixed inset-0 z-50 flex items-start justify-center bg-slate-900/50 p-4 sm:p-8" @mousedown.self="confirming = null">
            <div class="w-full max-w-md rounded-lg bg-white shadow-xl dark:bg-slate-900" role="alertdialog" aria-modal="true" aria-labelledby="del-title">
                <div class="border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                    <h2 id="del-title" class="text-base font-semibold text-slate-900 dark:text-white">Delete “{{ confirming.title }}”?</h2>
                </div>
                <p class="px-5 py-4 text-sm text-slate-700 dark:text-slate-300">
                    {{ confirming.type === 'makeup' ? 'These days will be off again.' : 'The routine will run on these days again.' }}
                    <template v-if="confirming.repeat !== 'none'"> It is removed for every year.</template>
                </p>
                <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                    <button type="button" class="btn" @click="confirming = null">Cancel</button>
                    <button type="button" class="btn btn-danger" :disabled="deleting" @click="remove">{{ deleting ? 'Deleting…' : 'Delete' }}</button>
                </div>
            </div>
        </div>

        <Toast ref="toast" />
    </AuthenticatedLayout>
</template>
