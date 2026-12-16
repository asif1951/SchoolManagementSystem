<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({ filters: Object, rows: Object, other: Object })

const { t, num } = usePublicLang()
const filters = useFilters('photo-gallery', props.filters)
// the photos that are in no album come after the last album
const albums = computed(() => (props.other && props.rows.current_page === props.rows.last_page
    ? [...props.rows.data, { id: 0, title: t('Other photos'), ...props.other }]
    : props.rows.data))
</script>

<template>
    <Frame :title="t('Photo Gallery')" :heading="t('Photo Gallery')" href="/photo-gallery">
        <section class="mb-5 flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 md:flex-row md:items-center md:justify-between dark:border-slate-800 dark:bg-slate-900">
            <p class="whitespace-nowrap text-sm text-slate-500 dark:text-slate-400">{{ t('Albums') }}: <b class="text-slate-900 dark:text-white">{{ num(rows.total + (other ? 1 : 0)) }}</b></p>
            <input v-model="filters.search" type="search" maxlength="100" :placeholder="t('Search albums...')" :aria-label="t('Search albums...')" class="h-10 w-full rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] md:max-w-sm dark:border-slate-700 dark:bg-slate-950">
        </section>

        <ul v-if="albums.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            <li v-for="a in albums" :key="a.id" class="flex">
                <Link :href="`/photo-gallery/${a.id}`" class="group flex w-full flex-col overflow-hidden rounded-xl border border-slate-200 bg-white p-1.5 shadow-sm transition hover:-translate-y-0.5 hover:border-[#e8b949] hover:shadow-lg dark:border-slate-800 dark:bg-slate-900">
                    <span class="relative block aspect-[4/3] overflow-hidden rounded-lg bg-slate-200 dark:bg-slate-800">
                        <img :src="`/storage/${a.image}`" :alt="a.title" loading="lazy" decoding="async" class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105">
                        <span class="absolute right-2 top-2 rounded-full bg-black/70 px-2.5 py-1 text-[11px] font-bold text-white">{{ num(a.count) }} {{ t('Photos') }}</span>
                    </span>
                    <span class="line-clamp-2 break-words px-1.5 pb-1.5 pt-2 text-sm font-semibold leading-snug text-slate-800 group-hover:text-[#12306b] dark:text-slate-100 dark:group-hover:text-[#9dbbf5]">{{ a.title }}</span>
                </Link>
            </li>
        </ul>
        <p v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900">{{ filters.search ? t('No album found.') : t('No photo has been added yet.') }}</p>

        <Pager :page="rows" />
    </Frame>
</template>
