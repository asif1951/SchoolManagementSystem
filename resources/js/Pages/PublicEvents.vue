<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'
import { onBeforeUnmount, onMounted, ref } from 'vue'

const props = defineProps({ filters: Object, rows: Object, upcoming: Boolean })

const { t, num, locale } = usePublicLang()
const filters = useFilters(props.upcoming ? 'upcoming-events' : 'events', props.filters)
const date = (d) => (d ? new Date(d).toLocaleDateString(locale(), { day: '2-digit', month: 'short', year: 'numeric' }) : '')
const image = (e) => `/storage/${e.event_image}`

const open = ref(null)
const onKey = (e) => { if (e.key === 'Escape') open.value = null }
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))

const control = 'h-10 rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950'
</script>

<template>
    <Frame :title="t(upcoming ? 'Upcoming Events' : 'News & Events')" :heading="t(upcoming ? 'Upcoming Events' : 'News & Events')" :href="upcoming ? '/upcoming-events' : '/events-and-programs'">
        <section class="mb-5 flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 md:flex-row md:items-center md:justify-between dark:border-slate-800 dark:bg-slate-900">
            <p class="whitespace-nowrap text-sm text-slate-500 dark:text-slate-400">{{ t('Showing') }} <b class="text-slate-900 dark:text-white">{{ num(rows.data.length) }}</b> {{ t('of') }} <b class="text-slate-900 dark:text-white">{{ num(rows.total) }}</b></p>
            <div class="flex flex-col gap-3 sm:flex-row md:w-full md:max-w-xl md:justify-end">
                <select v-if="!upcoming" v-model="filters.type" :aria-label="t('News & Events')" :class="[control, 'w-full sm:w-48']">
                    <option value="">{{ t('All news & events') }}</option>
                    <option value="news">{{ t('News') }}</option>
                    <option value="event">{{ t('Event') }}</option>
                </select>
                <input v-model="filters.search" type="search" maxlength="100" :placeholder="t(upcoming ? 'Search events...' : 'Search news & events...')" :aria-label="t(upcoming ? 'Search events...' : 'Search news & events...')" :class="[control, 'w-full sm:max-w-sm']">
            </div>
        </section>

        <ul v-if="rows.data.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            <li v-for="e in rows.data" :key="e.id" class="flex">
                <button type="button" class="group flex w-full flex-col overflow-hidden rounded-xl border border-slate-200 bg-white text-left shadow-sm transition hover:border-[#e8b949] hover:shadow-md dark:border-slate-800 dark:bg-slate-900" @click="open = e">
                    <span class="relative block aspect-[4/3] w-full bg-slate-200 dark:bg-slate-800">
                        <img v-if="e.event_image" :src="image(e)" :alt="e.title" loading="lazy" decoding="async" class="h-full w-full object-cover">
                        <span v-else class="flex h-full w-full items-center justify-center text-4xl" aria-hidden="true">{{ e.kind === 'news' ? '📰' : '📅' }}</span>
                        <span v-if="!upcoming" class="absolute right-2 top-2 rounded-full bg-[#e8b949] px-2.5 py-0.5 text-[10px] font-bold text-[#12306b]">{{ t(e.kind === 'news' ? 'News' : 'Event') }}</span>
                        <span class="absolute left-2 top-2 rounded-full bg-[#12306b] px-2.5 py-0.5 text-[10px] font-bold text-white">{{ date(e.event_date) }}</span>
                    </span>
                    <span class="flex flex-1 flex-col p-3">
                        <span class="line-clamp-2 break-words text-sm font-bold leading-snug text-slate-900 group-hover:text-[#12306b] dark:text-white dark:group-hover:text-[#9dbbf5]">{{ e.title }}</span>
                        <span v-if="e.location || e.event_time" class="mt-1 truncate text-xs text-slate-500 dark:text-slate-400">{{ [e.location, e.event_time && num(e.event_time)].filter(Boolean).join(' · ') }}</span>
                        <span class="mt-auto pt-2 text-xs font-bold text-[#12306b] dark:text-[#9dbbf5]">{{ t('Read More') }} →</span>
                    </span>
                </button>
            </li>
        </ul>
        <p v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900">{{ t(upcoming ? 'No upcoming event.' : 'Nothing found.') }}</p>

        <Pager :page="rows" />

        <div v-if="open" class="fixed inset-0 z-[105] flex items-end justify-center bg-black/70 sm:items-center sm:p-4" role="dialog" aria-modal="true" @click.self="open = null">
            <div class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:max-w-2xl sm:rounded-2xl dark:bg-slate-900">
                <header class="flex items-start gap-3 border-b-2 border-[#e8b949] bg-[#12306b] px-4 py-3 text-white sm:px-6 dark:bg-[#0b1f48]">
                    <div class="min-w-0 flex-1">
                        <h3 class="break-words text-base font-bold leading-snug sm:text-lg">{{ open.title }}</h3>
                        <p class="mt-1 text-xs text-white/80">{{ [date(open.event_date), open.event_time && num(open.event_time), open.location].filter(Boolean).join(' · ') }}</p>
                    </div>
                    <button type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/10 text-xl transition hover:bg-white/20" :aria-label="t('Close')" @click="open = null">×</button>
                </header>
                <div class="overflow-y-auto p-4 sm:p-6">
                    <img v-if="open.event_image" :src="image(open)" :alt="open.title" class="mb-4 max-h-[55vh] w-full rounded-lg bg-slate-100 object-contain dark:bg-slate-800">
                    <p v-if="open.description" class="whitespace-pre-line break-words text-sm leading-relaxed text-slate-700 dark:text-slate-200">{{ open.description }}</p>
                    <p v-else class="text-sm italic text-slate-500 dark:text-slate-400">{{ t('No description available.') }}</p>
                </div>
            </div>
        </div>
    </Frame>
</template>
