<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({ filters: Object, rows: Object, categories: Object })

const { t, num } = usePublicLang()
const filters = useFilters('campus-tour', props.filters)
const total = computed(() => Object.values(props.categories).reduce((a, b) => a + Number(b), 0))
const chips = computed(() => [['', 'All', total.value], ...Object.entries(props.categories).map(([name, n]) => [name, name, n])])

// ---- the tour: one place at a time, photo after photo, then on to the next place --------------------
const at = ref(null)            // which place is open
const shot = ref(0)             // which of its photos
const playing = ref(false)      // the video is loaded only when asked for
const place = computed(() => (at.value === null ? null : props.rows.data[at.value] ?? null))
const open = (i) => { at.value = i; shot.value = 0; playing.value = false }
const close = () => { at.value = null; playing.value = false }
const move = (by) => {
    const places = props.rows.data
    let i = at.value
    let s = shot.value + by
    if (s >= places[i].photos.length || s < 0) {
        i = (i + by + places.length) % places.length
        s = by > 0 ? 0 : Math.max(0, places[i].photos.length - 1)
    }
    at.value = i
    shot.value = s
    playing.value = false
}
const key = (e) => {
    if (at.value === null) return
    if (e.key === 'Escape') close()
    if (e.key === 'ArrowRight') move(1)
    if (e.key === 'ArrowLeft') move(-1)
}
watch(() => props.rows, close)
watch(at, (v) => { document.body.style.overflow = v === null ? '' : 'hidden' })
onMounted(() => window.addEventListener('keydown', key))
onBeforeUnmount(() => { window.removeEventListener('keydown', key); document.body.style.overflow = '' })

const round = 'flex items-center justify-center rounded-full bg-black/60 text-white hover:bg-[#e8b949] hover:text-[#0b1f48]'
</script>

<template>
    <Frame :title="t('Campus Tour')" :heading="t('Campus Tour')" href="/campus-tour">
        <section class="mb-5 flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 lg:flex-row lg:items-center lg:justify-between dark:border-slate-800 dark:bg-slate-900">
            <div class="flex min-w-0 gap-2 overflow-x-auto pb-1 lg:flex-wrap lg:pb-0" role="group">
                <button v-for="[value, name, n] in chips" :key="value" type="button" :aria-pressed="filters.category === value" class="shrink-0 rounded-full border px-4 py-2 text-sm font-semibold transition" :class="filters.category === value ? 'border-[#12306b] bg-[#12306b] text-white shadow' : 'border-slate-200 text-slate-600 hover:border-[#e8b949] dark:border-slate-700 dark:text-slate-300'" @click="filters.category = value">
                    {{ t(name) }} <span class="ml-1 text-xs opacity-70">{{ num(n) }}</span>
                </button>
            </div>
            <input v-model="filters.search" type="search" maxlength="100" :placeholder="t('Search places...')" :aria-label="t('Search places...')" class="h-10 w-full shrink-0 rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] lg:w-72 dark:border-slate-700 dark:bg-slate-950">
        </section>

        <div v-if="rows.data.length" class="grid gap-4 sm:grid-cols-2 sm:gap-6 xl:grid-cols-3">
            <button v-for="(p, i) in rows.data" :key="p.id" type="button" class="group flex min-w-0 flex-col overflow-hidden rounded-[14px] border border-slate-200 bg-white text-left shadow-[0_3px_14px_rgba(11,31,72,0.07)] transition duration-300 hover:-translate-y-1.5 hover:border-[#e8b949] hover:shadow-[0_14px_34px_rgba(11,31,72,0.18)] dark:border-slate-800 dark:bg-slate-900 dark:hover:border-[#e8b949]" @click="open(i)">
                <span class="relative block aspect-[16/10] w-full overflow-hidden bg-[#12306b]">
                    <img v-if="p.photos.length" :src="`/storage/${p.photos[0]}`" :alt="p.title" loading="lazy" decoding="async" class="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-[1.07]">
                    <span v-else class="absolute inset-0 flex items-center justify-center text-5xl" aria-hidden="true">🏫</span>
                    <span class="absolute left-2 top-2 rounded-full bg-[#12306b]/90 px-2.5 py-1 text-[11px] font-bold text-white ring-1 ring-white/20">{{ t(p.category) }}</span>
                    <span v-if="p.video" class="absolute right-2 top-2 rounded-full bg-red-600 px-2.5 py-1 text-[11px] font-bold text-white">▶ {{ t('Video') }}</span>
                    <span v-if="p.photos.length > 1" class="absolute bottom-2 right-2 rounded-full bg-black/70 px-2.5 py-1 text-[11px] font-bold text-white">{{ num(p.photos.length) }} {{ t('Photos') }}</span>
                    <span class="absolute inset-0 flex items-center justify-center bg-[linear-gradient(160deg,rgba(11,31,72,0.72),rgba(232,185,73,0.5))] opacity-0 transition-opacity duration-300 group-hover:opacity-100" aria-hidden="true">
                        <span class="translate-y-2.5 rounded-full bg-[#e8b949] px-5 py-2 text-sm font-bold text-[#0b1f48] shadow-lg transition duration-300 group-hover:translate-y-0">👁 {{ t('Take a look') }}</span>
                    </span>
                </span>
                <span class="block p-4 sm:p-5">
                    <span class="line-clamp-2 break-words text-base font-bold leading-snug text-slate-900 group-hover:text-[#12306b] dark:text-white dark:group-hover:text-[#9dbbf5]">{{ p.title }}</span>
                    <span class="mt-3 block h-0.5 w-10 bg-[#e8b949]" />
                    <span v-if="p.body" class="mt-3 line-clamp-3 break-words text-sm leading-6 text-slate-600 dark:text-slate-400">{{ p.body }}</span>
                </span>
            </button>
        </div>
        <p v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900">
            {{ filters.search || filters.category ? t('No place found.') : t('This page will be written soon.') }}
        </p>

        <Pager :page="rows" />

        <div v-if="place" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/90 p-2 sm:p-4" role="dialog" aria-modal="true" :aria-label="place.title" @click.self="close">
            <div class="flex max-h-full w-full max-w-5xl flex-col overflow-hidden rounded-xl bg-white dark:bg-slate-900">
                <header class="flex items-center justify-between gap-3 border-b-2 border-[#e8b949] bg-[#12306b] px-4 py-3 text-white">
                    <h2 class="min-w-0 truncate font-bold">{{ place.title }}</h2>
                    <button type="button" class="h-9 w-9 shrink-0 rounded-full bg-white/15 hover:bg-white/30" :aria-label="t('Close')" @click="close">✕</button>
                </header>
                <div class="relative bg-black">
                    <iframe v-if="playing" :src="`https://www.youtube-nocookie.com/embed/${place.video}?autoplay=1`" :title="place.title" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen class="aspect-video max-h-[60dvh] w-full" />
                    <img v-else-if="place.photos.length" :key="place.photos[shot]" :src="`/storage/${place.photos[shot]}`" :alt="place.title" decoding="async" class="mx-auto h-[45dvh] w-full object-contain sm:h-[60dvh]">
                    <div v-else class="flex h-[30dvh] items-center justify-center text-6xl">🏫</div>
                    <button type="button" :class="[round, 'absolute left-2 top-1/2 h-11 w-11 -translate-y-1/2 text-2xl']" :aria-label="t('Previous')" @click="move(-1)">‹</button>
                    <button type="button" :class="[round, 'absolute right-2 top-1/2 h-11 w-11 -translate-y-1/2 text-2xl']" :aria-label="t('Next')" @click="move(1)">›</button>
                </div>
                <div class="min-h-0 overflow-y-auto p-4">
                    <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
                        <span class="rounded-full bg-[#eef1f8] px-3 py-1 text-[#12306b] dark:bg-slate-800 dark:text-[#9dbbf5]">{{ t(place.category) }}</span>
                        <span v-if="place.photos.length > 1 && !playing" class="text-slate-500 dark:text-slate-400">{{ num(shot + 1) }} / {{ num(place.photos.length) }}</span>
                        <button v-if="place.video" type="button" class="rounded-full bg-red-600 px-3 py-1 text-white hover:bg-red-700" @click="playing = !playing">{{ playing ? t('Show photos') : `▶ ${t('Watch video')}` }}</button>
                    </div>
                    <p v-if="place.body" class="mt-3 whitespace-pre-line break-words text-sm leading-7 text-slate-700 dark:text-slate-300">{{ place.body }}</p>
                </div>
            </div>
        </div>
    </Frame>
</template>
