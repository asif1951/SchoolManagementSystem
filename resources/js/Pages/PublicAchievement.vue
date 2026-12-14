<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import RichText from '@/Components/Achievements/RichText.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({ achievement: Object })

const { t, num, locale } = usePublicLang()
const day = (d) => new Date(`${d}T00:00:00`).toLocaleDateString(locale(), { day: 'numeric', month: 'long', year: 'numeric' })
const photos = computed(() => props.achievement.photos.map((p) => `/storage/${p}`))

const open = ref(null)
const step = (by) => { open.value = (open.value + by + photos.value.length) % photos.value.length }
const key = (e) => {
    if (open.value === null) return
    if (e.key === 'Escape') open.value = null
    if (e.key === 'ArrowRight') step(1)
    if (e.key === 'ArrowLeft') step(-1)
}
watch(() => props.achievement.id, () => { open.value = null })
onMounted(() => window.addEventListener('keydown', key))
onBeforeUnmount(() => window.removeEventListener('keydown', key))
const round = 'absolute rounded-full bg-white/15 text-white hover:bg-white/30'
</script>

<template>
    <Frame :title="achievement.title" :banner="false">
        <header class="mx-auto max-w-6xl pb-6 pt-3 text-center sm:pb-9 sm:pt-8">
            <h1 class="break-words text-xl font-extrabold leading-snug text-slate-900 sm:text-3xl sm:leading-snug dark:text-white">{{ achievement.title }}</h1>
            <span class="mx-auto mt-3 block h-0.5 w-8 bg-[#e8b949]" />
            <p class="mt-2 text-sm font-semibold text-[#92700f] dark:text-[#e8b949]">{{ day(achievement.date) }}</p>
        </header>

        <article class="rounded-lg border border-slate-300 bg-white p-4 sm:p-6 dark:border-slate-800 dark:bg-slate-900">
            <div v-if="photos.length" class="mb-6 grid grid-cols-2 gap-4 sm:gap-8 md:grid-cols-4">
                <button v-for="(photo, i) in photos" :key="photo" type="button" class="group rounded-md border border-slate-200 bg-white p-1.5 shadow-sm transition hover:-translate-y-1 hover:border-[#e8b949] hover:shadow-lg dark:border-slate-700 dark:bg-slate-800" :aria-label="`${achievement.title} ${i + 1}`" @click="open = i">
                    <span class="block aspect-[4/3] overflow-hidden rounded-sm">
                        <img :src="photo" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover transition duration-500 group-hover:scale-110">
                    </span>
                </button>
            </div>
            <RichText v-if="achievement.body" :text="achievement.body" class="text-[15px] leading-7 text-slate-600 sm:text-base sm:leading-8 dark:text-slate-300" />
        </article>

        <p class="mt-5 text-center">
            <Link href="/achievements" class="inline-block rounded-full bg-[#12306b] px-5 py-2 text-sm font-bold text-white transition hover:bg-[#1d448f]">‹ {{ t('All achievements') }}</Link>
        </p>

        <div v-if="open !== null" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/90 p-3" role="dialog" aria-modal="true" @click.self="open = null">
            <button type="button" :class="[round, 'right-3 top-3 h-10 w-10 text-xl']" :aria-label="t('Close')" @click="open = null">✕</button>
            <button v-if="photos.length > 1" type="button" :class="[round, 'left-2 h-11 w-11 text-2xl']" :aria-label="t('Previous')" @click="step(-1)">‹</button>
            <img :src="photos[open]" :alt="achievement.title" class="max-h-[85vh] max-w-full rounded-lg object-contain">
            <button v-if="photos.length > 1" type="button" :class="[round, 'right-2 h-11 w-11 text-2xl']" :aria-label="t('Next')" @click="step(1)">›</button>
            <p v-if="photos.length > 1" class="absolute bottom-3 text-sm font-semibold text-white">{{ num(open + 1) }} / {{ num(photos.length) }}</p>
        </div>
    </Frame>
</template>
