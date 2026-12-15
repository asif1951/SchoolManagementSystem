<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'

const props = defineProps({ filters: Object, rows: Object })

const { t, num, locale } = usePublicLang()
const filters = useFilters('notices', props.filters)
const day = (d) => (d ? num(String(new Date(d).getDate()).padStart(2, '0')) : '--')
const month = (d) => (d ? new Date(d).toLocaleDateString(locale(), { month: 'short' }).toUpperCase() : '')
const year = (d) => (d ? num(new Date(d).getFullYear()) : '')

const tabs = [['', 'All'], ['main', 'Notices'], ['other', 'Others Notice']]
const control = 'h-10 rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950'
</script>

<template>
    <Frame :title="t('Notices')" :heading="t('Notices')" href="/notices">
        <section class="mb-5 flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 md:flex-row md:items-center md:justify-between dark:border-slate-800 dark:bg-slate-900">
            <div class="inline-flex w-full rounded-lg bg-slate-100 p-1 md:w-auto dark:bg-slate-800" role="group">
                <button v-for="[key, label] in tabs" :key="key" type="button" :aria-pressed="filters.section === key" class="flex-1 whitespace-nowrap rounded-md px-3 py-1.5 text-sm font-semibold md:flex-none" :class="filters.section === key ? 'bg-[#12306b] text-white shadow' : 'text-slate-500 dark:text-slate-400'" @click="filters.section = key">{{ t(label) }}</button>
            </div>
            <input v-model="filters.search" type="search" maxlength="100" :placeholder="t('Search notices...')" :aria-label="t('Search notices...')" :class="[control, 'w-full md:max-w-sm']">
        </section>

        <ul v-if="rows.data.length" class="space-y-3">
            <li v-for="n in rows.data" :key="n.id">
                <Link :href="`/notices/${n.id}`" class="group flex gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm transition hover:border-[#e8b949] hover:shadow-md sm:gap-4 sm:p-4 dark:border-slate-800 dark:bg-slate-900">
                    <span class="w-14 shrink-0 self-start overflow-hidden rounded-lg text-center shadow-sm ring-1 ring-slate-200 sm:w-16 dark:ring-slate-700">
                        <span class="block bg-[#12306b] py-1 text-lg font-bold leading-none text-white sm:text-xl">{{ day(n.date) }}</span>
                        <span class="block bg-white pt-1 text-[10px] font-bold text-[#92700f] dark:bg-slate-800">{{ month(n.date) }}</span>
                        <span class="block bg-white pb-1 text-[10px] text-slate-500 dark:bg-slate-800 dark:text-slate-400">{{ year(n.date) }}</span>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-2">
                            <span class="break-words text-[15px] font-bold leading-snug text-slate-900 group-hover:text-[#12306b] sm:text-base dark:text-white dark:group-hover:text-[#9dbbf5]">{{ n.title }}</span>
                            <span v-if="n.featured" class="rounded-full bg-[#e8b949]/20 px-2 py-0.5 text-[10px] font-bold uppercase text-[#92700f] dark:text-[#e8b949]">★ {{ t('Important') }}</span>
                            <span v-if="n.has_file" class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold uppercase text-slate-600 dark:bg-slate-800 dark:text-slate-300">📎 {{ t('File') }}</span>
                        </span>
                        <span v-if="n.excerpt" class="mt-1 line-clamp-2 block break-words text-sm text-slate-600 dark:text-slate-300">{{ n.excerpt }}</span>
                        <span class="mt-1.5 inline-block text-xs font-bold text-[#12306b] dark:text-[#9dbbf5]">{{ t('Read More') }} →</span>
                    </span>
                </Link>
            </li>
        </ul>
        <p v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900">
            {{ filters.search || filters.section ? t('No notice found.') : t('No notice has been published yet.') }}
        </p>

        <Pager :page="rows" />
    </Frame>
</template>
