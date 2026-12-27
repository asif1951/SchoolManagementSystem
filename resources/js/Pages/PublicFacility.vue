<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import RichText from '@/Components/Achievements/RichText.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'
import { onBeforeUnmount, onMounted, ref } from 'vue'

const props = defineProps({ kind: String, heading: String, filters: Object, rows: Object })

const { t, num } = usePublicLang()
const filters = useFilters('facility', props.filters, ['search'], props.kind)

// the pictures of one entry, opened large
const album = ref(null)
const at = ref(0)
const view = (item, i) => { album.value = item; at.value = i }
const step = (by) => { at.value = (at.value + by + album.value.photos.length) % album.value.photos.length }
const key = (e) => {
    if (!album.value) return
    if (e.key === 'Escape') album.value = null
    if (e.key === 'ArrowRight') step(1)
    if (e.key === 'ArrowLeft') step(-1)
}
onMounted(() => window.addEventListener('keydown', key))
onBeforeUnmount(() => window.removeEventListener('keydown', key))
const round = 'absolute rounded-full bg-white/15 text-white hover:bg-white/30'
</script>

<template>
    <Frame :title="t(heading)" :heading="t(heading)" :href="`/facilities/${kind}`">
        <div v-if="rows.total > 1 || filters.search" class="mb-5 flex justify-end">
            <input v-model="filters.search" type="search" maxlength="100" :placeholder="t('Search...')" :aria-label="t('Search...')" class="h-10 w-full rounded-lg border-slate-300 bg-white py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] sm:w-80 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
        </div>

        <div v-if="rows.data.length" class="space-y-5">
            <article v-for="item in rows.data" :key="item.id" class="rounded-[14px] border border-slate-200 bg-white p-4 shadow-[0_3px_14px_rgba(11,31,72,0.07)] sm:p-6 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="break-words text-lg font-extrabold text-[#0b1f48] sm:text-xl dark:text-white">{{ item.title }}</h2>
                <span class="mt-2 block h-0.5 w-8 bg-[#e8b949]" />
                <RichText v-if="item.body" :text="item.body" class="mt-3 text-[15px] leading-7 text-slate-600 dark:text-slate-300" />
                <div v-if="item.photos.length" class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    <button v-for="(photo, i) in item.photos" :key="photo" type="button" class="group aspect-[4/3] overflow-hidden rounded-lg border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800" :aria-label="`${item.title} ${i + 1}`" @click="view(item, i)">
                        <img :src="`/storage/${photo}`" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover transition duration-300 group-hover:scale-105">
                    </button>
                </div>
            </article>
        </div>
        <div v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <p class="text-4xl" aria-hidden="true">🏫</p>
            <p class="mt-3 text-sm text-slate-500">{{ t(filters.search ? 'Nothing found.' : 'Nothing has been published yet.') }}</p>
        </div>

        <Pager :page="rows" />

        <div v-if="album" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/90 p-3" role="dialog" aria-modal="true" @click.self="album = null">
            <button type="button" :class="[round, 'right-3 top-3 h-10 w-10 text-xl']" :aria-label="t('Close')" @click="album = null">✕</button>
            <button v-if="album.photos.length > 1" type="button" :class="[round, 'left-2 h-11 w-11 text-2xl']" :aria-label="t('Previous')" @click="step(-1)">‹</button>
            <img :src="`/storage/${album.photos[at]}`" :alt="album.title" class="max-h-[85vh] max-w-full rounded-lg object-contain">
            <button v-if="album.photos.length > 1" type="button" :class="[round, 'right-2 h-11 w-11 text-2xl']" :aria-label="t('Next')" @click="step(1)">›</button>
            <p v-if="album.photos.length > 1" class="absolute bottom-3 text-sm font-semibold text-white">{{ num(at + 1) }} / {{ num(album.photos.length) }}</p>
        </div>
    </Frame>
</template>
