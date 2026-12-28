<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { toast } from '@/toast'
import { router, usePage } from '@inertiajs/vue3'
import { ref } from 'vue'

const props = defineProps({ filters: Object, years: Array, classes: Array, routine: Object })

const { t, num } = usePublicLang()
// the server answers with what it could show, so the controls always follow its answer
const go = (change) => router.get(route('class-schedule'), { ...props.filters, ...change }, { preserveState: true, preserveScroll: true, replace: true })
const control = 'h-10 w-full rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950'
const cell = (day, period) => props.routine.cells[`${day.id}-${period.id}`]

// the sheet is made in the browser; its code is fetched only when a button is pressed
const page = usePage()
const busy = ref(false)
const paper = async (action) => {
    if (busy.value) return
    busy.value = true
    try {
        const make = await import('@/lib/schedulePdf')
        await make[action](props.routine, props.filters.year, page.props.school, t, num)
    } catch {
        toast(t('Could not make the file. Please try again.'), 'error')
    } finally {
        busy.value = false
    }
}
const act = 'inline-flex h-10 flex-1 items-center justify-center gap-2 whitespace-nowrap rounded-lg px-4 text-sm font-bold transition disabled:opacity-60 sm:flex-none'
</script>

<template>
    <Frame :title="t('Class Schedule')" :heading="t('Class Schedule')" href="/class-schedule">
        <template v-if="routine">
            <section class="mb-5 grid gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:grid-cols-[minmax(0,1fr)_10rem] sm:p-4 md:max-w-2xl dark:border-slate-800 dark:bg-slate-900">
                <select :value="filters.class" :aria-label="t('Class')" :class="control" @change="go({ class: $event.target.value })">
                    <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
                <select :value="filters.year" :aria-label="t('Session')" :class="control" @change="go({ year: $event.target.value })">
                    <option v-for="y in years" :key="y" :value="y">{{ num(y) }}</option>
                </select>
            </section>

            <section class="overflow-hidden rounded-[14px] border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900">
                <header class="flex flex-col gap-3 border-b-[3px] border-[#e8b949] bg-[#12306b] px-4 py-3 text-white sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <h2 class="break-words text-lg font-extrabold">{{ routine.name }}</h2>
                        <p v-if="routine.shift_name || routine.medium_name" class="text-xs font-semibold text-[#e8b949]">{{ [routine.shift_name, routine.medium_name].filter(Boolean).join(' · ') }}</p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <button type="button" :disabled="busy" :class="[act, 'bg-[#e8b949] text-[#0b1f48] hover:bg-[#f2cb68]']" @click="paper('downloadSchedule')"><span aria-hidden="true">⬇️</span> {{ t('Download PDF') }}</button>
                        <button type="button" :disabled="busy" :class="[act, 'bg-white/15 ring-1 ring-inset ring-white/30 hover:bg-white/25']" @click="paper('printSchedule')"><span aria-hidden="true">🖨️</span> {{ t('Print') }}</button>
                    </div>
                </header>

                <!-- a wide screen: the week as a table -->
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full min-w-[60rem] border-collapse text-center text-sm">
                        <thead>
                            <tr class="bg-slate-50 dark:bg-slate-800/60">
                                <th class="sticky left-0 z-[1] border-b border-r border-slate-200 bg-slate-50 px-3 py-2 text-left dark:border-slate-700 dark:bg-slate-800">{{ t('Day') }}</th>
                                <th v-for="p in routine.periods" :key="p.id" class="border-b border-r border-slate-200 px-1.5 py-2 !text-center last:border-r-0 dark:border-slate-700">
                                    <span class="block font-bold text-[#12306b] dark:text-[#9dbbf5]">{{ t(p.name) }}</span>
                                    <span class="mx-auto block max-w-[5rem] text-[11px] font-medium leading-snug text-slate-500 dark:text-slate-400">{{ num(p.time) }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="d in routine.days" :key="d.id" class="border-b border-slate-200 last:border-b-0 dark:border-slate-700">
                                <th class="sticky left-0 z-[1] whitespace-nowrap border-r border-slate-200 bg-white px-3 py-3 text-left font-bold dark:border-slate-700 dark:bg-slate-900">{{ t(d.name) }}</th>
                                <td v-for="p in routine.periods" :key="p.id" :class="p.is_break ? 'bg-amber-50 dark:bg-amber-500/10' : ''" class="max-w-[11rem] border-r border-slate-200 px-2 py-3 last:border-r-0 dark:border-slate-700">
                                    <span v-if="p.is_break" class="text-xs text-amber-800 dark:text-amber-300">{{ t('Break') }}</span>
                                    <template v-else-if="cell(d, p)">
                                        <span class="block break-words font-bold text-slate-900 dark:text-white">{{ cell(d, p).subject }}</span>
                                        <span v-if="cell(d, p).teacher" class="block break-words text-xs text-slate-500 dark:text-slate-400">{{ cell(d, p).teacher }}</span>
                                    </template>
                                    <span v-else class="text-slate-400">—</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- a phone: one day under another -->
                <div class="divide-y divide-slate-200 md:hidden dark:divide-slate-700">
                    <section v-for="d in routine.days" :key="d.id" class="p-3">
                        <h3 class="mb-2 border-l-4 border-[#e8b949] pl-2 font-extrabold text-[#12306b] dark:text-[#9dbbf5]">{{ t(d.name) }}</h3>
                        <ul class="space-y-1.5">
                            <li v-for="p in routine.periods" :key="p.id" :class="p.is_break ? 'bg-amber-50 dark:bg-amber-500/10' : 'bg-slate-50 dark:bg-slate-800/60'" class="grid grid-cols-[8.5rem_minmax(0,1fr)] items-center gap-2 rounded-lg px-3 py-2 text-sm">
                                <span><b class="block text-xs">{{ t(p.name) }}</b><span class="block text-[11px] text-slate-500 dark:text-slate-400">{{ num(p.time) }}</span></span>
                                <span v-if="p.is_break" class="text-xs text-amber-800 dark:text-amber-300">{{ t('Break') }}</span>
                                <span v-else-if="cell(d, p)" class="min-w-0"><b class="block break-words text-slate-900 dark:text-white">{{ cell(d, p).subject }}</b><span v-if="cell(d, p).teacher" class="block break-words text-xs text-slate-500 dark:text-slate-400">{{ cell(d, p).teacher }}</span></span>
                                <span v-else class="text-slate-400">—</span>
                            </li>
                        </ul>
                    </section>
                </div>
            </section>
        </template>
        <div v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <p class="text-4xl" aria-hidden="true">🗓️</p>
            <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">{{ t('No class routine has been published yet.') }}</p>
        </div>
    </Frame>
</template>
