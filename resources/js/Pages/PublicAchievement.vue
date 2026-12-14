<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({ achievement: Object, others: Array })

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
    <Frame :title="achievement.title">
        <div class="grid gap-5 lg:grid-cols-12">
            <article class="min-w-0 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm lg:col-span-8 dark:border-slate-800 dark:bg-slate-900">
                <button v-if="photos.length" type="button" class="block w-full bg-slate-900" @click="open = 0">
                    <img :src="photos[0]" :alt="achievement.title" class="mx-auto max-h-[32rem] w-full object-contain">
                </button>
                <div class="p-4 sm:p-6">
                    <p class="text-sm font-bold text-[#92700f] dark:text-[#e8b949]">📅 {{ day(achievement.date) }}</p>
                    <h2 class="mt-2 break-words text-xl font-extrabold leading-snug text-slate-900 sm:text-2xl dark:text-white">{{ achievement.title }}</h2>
                    <span class="mt-3 block h-0.5 w-12 bg-[#e8b949]" />
                    <p v-if="achievement.body" class="mt-4 whitespace-pre-line break-words text-[15px] leading-8 text-slate-700 dark:text-slate-300">{{ achievement.body }}</p>
                    <div v-if="photos.length > 1" class="mt-6 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <button v-for="(photo, i) in photos" :key="photo" type="button" class="aspect-[4/3] overflow-hidden rounded-lg bg-slate-100 dark:bg-slate-800" @click="open = i">
                            <img :src="photo" :alt="`${achievement.title} ${i + 1}`" loading="lazy" decoding="async" class="h-full w-full object-cover transition hover:scale-105">
                        </button>
                    </div>
                    <Link href="/achievements" class="mt-6 inline-block text-sm font-bold text-[#12306b] hover:underline dark:text-[#9dbbf5]">‹ {{ t('All achievements') }}</Link>
                </div>
            </article>

            <aside v-if="others.length" class="h-fit overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm lg:col-span-4 dark:border-slate-800 dark:bg-slate-900">
                <h2 class="bg-[#12306b] px-4 py-3 text-sm font-bold text-white">{{ t('More achievements') }}</h2>
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    <li v-for="o in others" :key="o.id">
                        <Link :href="route('achievements.show', o.id)" class="flex gap-3 p-3 hover:bg-slate-50 dark:hover:bg-slate-800">
                            <span class="flex h-16 w-24 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-100 text-2xl dark:bg-slate-800">
                                <img v-if="o.cover" :src="`/storage/${o.cover}`" alt="" loading="lazy" class="h-full w-full object-cover">
                                <template v-else>🏆</template>
                            </span>
                            <span class="min-w-0">
                                <span class="line-clamp-2 text-sm font-semibold">{{ o.title }}</span>
                                <span class="mt-1 block text-xs text-slate-500">{{ day(o.date) }}</span>
                            </span>
                        </Link>
                    </li>
                </ul>
            </aside>
        </div>

        <div v-if="open !== null" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/90 p-3" role="dialog" aria-modal="true" @click.self="open = null">
            <button type="button" :class="[round, 'right-3 top-3 h-10 w-10 text-xl']" :aria-label="t('Close')" @click="open = null">✕</button>
            <button v-if="photos.length > 1" type="button" :class="[round, 'left-2 h-11 w-11 text-2xl']" :aria-label="t('Previous')" @click="step(-1)">‹</button>
            <img :src="photos[open]" :alt="achievement.title" class="max-h-[85vh] max-w-full rounded-lg object-contain">
            <button v-if="photos.length > 1" type="button" :class="[round, 'right-2 h-11 w-11 text-2xl']" :aria-label="t('Next')" @click="step(1)">›</button>
            <p v-if="photos.length > 1" class="absolute bottom-3 text-sm font-semibold text-white">{{ num(open + 1) }} / {{ num(photos.length) }}</p>
        </div>
    </Frame>
</template>
