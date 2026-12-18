<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'

const props = defineProps({ filters: Object, categories: Array, classes: Array, rows: Object })

const { t, num } = usePublicLang()
const filters = useFilters('library', props.filters)

const control = 'h-10 rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950'
const filtered = () => !!(filters.search || filters.category || filters.class)
</script>

<template>
    <Frame :title="t('Library')" :heading="t('Library')" href="/library">
        <section class="mb-5 grid gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 md:grid-cols-[auto_1fr_auto_auto] md:items-center dark:border-slate-800 dark:bg-slate-900">
            <p class="whitespace-nowrap text-sm text-slate-500 dark:text-slate-400">{{ t('Showing') }} <b class="text-slate-900 dark:text-white">{{ num(rows.data.length) }}</b> {{ t('of') }} <b class="text-slate-900 dark:text-white">{{ num(rows.total) }}</b></p>
            <input v-model="filters.search" type="search" maxlength="100" :placeholder="t('Search by title, author or publisher...')" :aria-label="t('Search by title, author or publisher...')" :class="[control, 'w-full']">
            <select v-if="categories.length" v-model="filters.category" :aria-label="t('Category')" :class="[control, 'w-full md:w-48']">
                <option value="">{{ t('All categories') }}</option>
                <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
            <select v-if="classes.length" v-model="filters.class" :aria-label="t('Class')" :class="[control, 'w-full md:w-44']">
                <option value="">{{ t('All classes') }}</option>
                <option v-for="c in classes" :key="c" :value="c">{{ c }}</option>
            </select>
        </section>

        <ul v-if="rows.data.length" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="b in rows.data" :key="b.id" class="flex gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-[#e8b949] hover:shadow-md dark:border-slate-800 dark:bg-slate-900">
                <span class="flex h-14 w-11 shrink-0 items-center justify-center rounded-md bg-gradient-to-br from-[#0b1f48] to-[#1d448f] text-lg text-white shadow-sm" aria-hidden="true">📘</span>
                <span class="min-w-0 flex-1">
                    <span class="block break-words text-[15px] font-bold leading-snug text-slate-900 dark:text-white">{{ b.title }}</span>
                    <span v-if="b.author" class="mt-0.5 block break-words text-sm text-slate-600 dark:text-slate-300">{{ b.author }}</span>
                    <span v-if="b.publisher || b.edition" class="block break-words text-xs text-slate-500 dark:text-slate-400">{{ [b.publisher, b.edition].filter(Boolean).join(' · ') }}</span>
                    <span class="mt-2 flex flex-wrap items-center gap-1.5">
                        <span v-if="b.category" class="rounded-full bg-[#12306b]/10 px-2 py-0.5 text-[10px] font-bold text-[#12306b] dark:bg-[#9dbbf5]/15 dark:text-[#9dbbf5]">{{ b.category }}</span>
                        <span v-if="b.class" class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ b.class }}</span>
                        <span v-if="b.subject" class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ b.subject }}</span>
                        <span v-if="b.available === true" class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">● {{ t('Available') }}</span>
                        <span v-else-if="b.available === false" class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">{{ t('Not available now') }}</span>
                    </span>
                </span>
            </li>
        </ul>
        <p v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900">
            {{ filtered() ? t('No book found.') : t('No book has been listed yet.') }}
        </p>

        <Pager :page="rows" />
    </Frame>
</template>
