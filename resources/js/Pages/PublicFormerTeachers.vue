<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'

const props = defineProps({ filters: Object, rows: Object })

const { t, num } = usePublicLang()
const filters = useFilters('former-teachers', props.filters)
const years = (p) => [p.from_year, p.to_year].filter(Boolean).map(num).join(' – ')
</script>

<template>
    <Frame :title="t('Our Former Teachers')" :heading="t('Our Former Teachers')" href="/former-teachers">
        <section v-if="rows.total || filters.search" class="mb-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 md:grid-cols-[auto_minmax(0,1fr)] md:items-center dark:border-slate-800 dark:bg-slate-900">
            <p class="whitespace-nowrap text-sm text-slate-500 md:pr-3 dark:text-slate-400">{{ t('Total') }}: <b class="text-slate-900 dark:text-white">{{ num(rows.total) }}</b></p>
            <input v-model="filters.search" type="search" maxlength="80" :placeholder="t('Search by name...')" :aria-label="t('Search by name...')" class="h-10 w-full rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950">
        </section>

        <ul v-if="rows.data.length" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            <li v-for="p in rows.data" :key="p.id" class="flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white text-center shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900">
                <span class="relative block h-24 bg-gradient-to-br from-[#0b1f48] to-[#1d448f]"><span class="absolute inset-x-0 bottom-0 h-[3px] bg-[#e8b949]" /></span>
                <span class="relative z-[1] mx-auto -mt-16 block h-32 w-32 overflow-hidden rounded-full border-4 border-white bg-[#e8edf8] shadow-lg ring-2 ring-[#e8b949] dark:border-slate-900 dark:bg-slate-800">
                    <img v-if="p.photo" :src="`/storage/${p.photo}`" :alt="p.name" loading="lazy" decoding="async" class="h-full w-full object-cover object-top">
                    <span v-else class="flex h-full items-center justify-center text-4xl font-bold text-[#12306b]/40 dark:text-[#9dbbf5]/40">{{ p.name?.charAt(0) }}</span>
                </span>
                <div class="flex flex-1 flex-col px-4 pb-5 pt-3">
                    <h2 class="break-words text-base font-bold text-slate-900 dark:text-white">{{ p.name }}</h2>
                    <p class="mt-1 text-xs font-bold uppercase tracking-wide text-[#92700f] dark:text-[#e8b949]">{{ p.designation || t('Teacher') }}</p>
                    <p v-if="p.department" class="mt-2 text-sm text-slate-600 dark:text-slate-400">{{ p.department }}</p>
                    <p v-if="years(p)" class="mt-auto pt-3 text-sm font-semibold text-slate-600 dark:text-slate-300"><span aria-hidden="true">📅</span> {{ years(p) }}</p>
                </div>
            </li>
        </ul>
        <p v-else class="rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">{{ t('No one found.') }}</p>

        <Pager :page="rows" />
    </Frame>
</template>
