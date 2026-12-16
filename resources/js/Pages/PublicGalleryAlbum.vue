<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({ album: Object, rows: Object })

const { t, num } = usePublicLang()
const title = computed(() => props.album.title || t('Other photos'))

const open = ref(null)
const step = (by) => { const n = props.rows.data.length; if (open.value !== null && n) open.value = (open.value + by + n) % n }
const onKey = (e) => {
    if (open.value === null) return
    if (e.key === 'Escape') open.value = null
    if (e.key === 'ArrowRight') step(1)
    if (e.key === 'ArrowLeft') step(-1)
}
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
watch(() => props.rows, () => { open.value = null })

const round = 'flex h-11 w-11 items-center justify-center rounded-full bg-white/15 text-2xl text-white transition hover:bg-white/30'
</script>

<template>
    <Frame :title="title" :heading="title" :href="`/photo-gallery/${album.id}`">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <Link href="/photo-gallery" class="text-sm font-bold text-[#12306b] hover:underline dark:text-[#9dbbf5]">‹ {{ t('All albums') }}</Link>
            <p class="text-sm text-slate-500 dark:text-slate-400">📷 {{ num(rows.total) }} {{ t('Photos') }}</p>
        </div>

        <ul v-if="rows.data.length" class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-4">
            <li v-for="(p, i) in rows.data" :key="p.id">
                <button type="button" class="group block aspect-[4/3] w-full overflow-hidden rounded-xl border border-slate-200 bg-slate-200 shadow-sm transition hover:border-[#e8b949] hover:shadow-lg dark:border-slate-800 dark:bg-slate-800" :aria-label="p.title" @click="open = i">
                    <img :src="`/storage/${p.image}`" :alt="p.title" loading="lazy" decoding="async" class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105">
                </button>
            </li>
        </ul>
        <p v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900">{{ t('No photo has been added yet.') }}</p>

        <Pager :page="rows" />

        <div v-if="open !== null && rows.data[open]" class="fixed inset-0 z-[110] flex flex-col items-center justify-center bg-black/95 p-3 sm:p-6" role="dialog" aria-modal="true" @click.self="open = null">
            <button type="button" :class="[round, 'absolute right-3 top-3']" :aria-label="t('Close')" @click="open = null">×</button>
            <img :src="`/storage/${rows.data[open].image}`" :alt="rows.data[open].title" class="max-h-[78vh] max-w-full rounded-lg object-contain">
            <div class="mt-4 flex items-center gap-4 text-white">
                <button type="button" :class="round" :aria-label="t('Previous')" @click="step(-1)">‹</button>
                <span class="min-w-16 text-center text-sm">{{ num(open + 1) }} / {{ num(rows.data.length) }}</span>
                <button type="button" :class="round" :aria-label="t('Next')" @click="step(1)">›</button>
            </div>
        </div>
    </Frame>
</template>
