<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'

const props = defineProps({ filters: Object, years: Array, rows: Object, weekly: Array })

const { t, num, lang, locale } = usePublicLang()
const filters = useFilters('holiday-list', props.filters)
const control = 'h-10 w-full rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950'
const title = (e) => (lang.value === 'bn' && e.title_bn) || e.title
const show = (date, options) => new Date(`${date}T00:00:00Z`).toLocaleDateString(locale(), { timeZone: 'UTC', ...options })
const both = (e, options) => (e.start_date === e.end_date ? show(e.start_date, options) : `${show(e.start_date, options)} – ${show(e.end_date, options)}`)
const DATE = { day: 'numeric', month: 'short', year: 'numeric' }
</script>

<template>
    <Frame :title="t('Holiday List')" :heading="t('Holiday List')" href="/holiday-list">
        <section class="mb-5 grid gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:grid-cols-[minmax(0,1fr)_9rem] sm:p-4 lg:grid-cols-[auto_minmax(0,1fr)_9rem] lg:items-center dark:border-slate-800 dark:bg-slate-900">
            <p v-if="weekly.length" class="text-sm text-slate-600 sm:col-span-2 lg:col-span-1 lg:pr-3 dark:text-slate-300">{{ t('Weekly holiday') }}: <b class="text-slate-900 dark:text-white">{{ weekly.map(t).join(', ') }}</b></p>
            <input v-model="filters.search" type="search" maxlength="100" :placeholder="t('Search holidays...')" :aria-label="t('Search holidays...')" :class="control">
            <select v-model="filters.year" :aria-label="t('Year')" :class="control"><option v-for="y in years" :key="y" :value="y">{{ num(y) }}</option></select>
        </section>

        <div v-if="rows.data.length" class="overflow-hidden rounded-[14px] border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900">
            <div class="hidden grid-cols-[3.5rem_minmax(0,1.4fr)_minmax(0,1.2fr)_minmax(0,1fr)_6rem] gap-3 border-b-[3px] border-[#e8b949] bg-[#12306b] px-4 py-3 text-sm font-bold text-white md:grid">
                <span>#</span><span>{{ t('Occasion') }}</span><span>{{ t('Date') }}</span><span>{{ t('Day') }}</span><span class="text-right">{{ t('Total') }}</span>
            </div>
            <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                <li v-for="(e, i) in rows.data" :key="e.key" class="grid grid-cols-[2.25rem_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 px-4 py-3 text-sm md:grid-cols-[3.5rem_minmax(0,1.4fr)_minmax(0,1.2fr)_minmax(0,1fr)_6rem]">
                    <span class="text-slate-500 dark:text-slate-400">{{ num(rows.from + i) }}</span>
                    <span class="min-w-0 break-words font-bold text-slate-900 dark:text-white">{{ title(e) }}
                        <span v-if="e.tentative" class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">{{ t('Tentative') }}</span>
                        <span v-if="e.for" class="block text-xs font-normal text-slate-500 dark:text-slate-400">{{ t('For') }}: {{ e.for }}</span>
                    </span>
                    <span class="order-last col-span-2 col-start-2 text-slate-600 md:order-none md:col-span-1 md:col-start-auto dark:text-slate-300">{{ both(e, DATE) }}</span>
                    <span class="order-last col-span-2 col-start-2 text-xs text-slate-500 md:order-none md:col-span-1 md:col-start-auto md:text-sm dark:text-slate-400">{{ both(e, { weekday: 'long' }) }}</span>
                    <span class="whitespace-nowrap text-right font-bold text-red-700 dark:text-red-300">{{ num(e.days) }} {{ t(e.days === 1 ? 'day' : 'days') }}</span>
                </li>
            </ul>
        </div>
        <div v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <p class="text-4xl" aria-hidden="true">🏖️</p>
            <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">{{ t(filters.search ? 'No holiday found.' : 'No holiday has been added for this year yet.') }}</p>
        </div>

        <Pager :page="rows" />
    </Frame>
</template>
