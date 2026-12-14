<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { points } from '@/lib/points'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({ content: Object })

const { t, num } = usePublicLang()
const mission = computed(() => points(props.content.mission))
const values = computed(() => points(props.content.core_values))
const nothing = computed(() => !props.content.vision && !mission.value.length && !values.value.length && !props.content.photo)
const related = [
    { label: 'Our Vision & Mission', href: '/vision-mission', here: true },
    { label: 'About Us', href: '/about' },
    { label: 'Achievements', href: '/achievements' },
    { label: 'Campus Tour', href: '/campus-tour' },
    { label: 'Contact', href: '/contact' },
]
const box = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900'
const heading = 'flex items-center gap-3 text-xl font-extrabold text-[#12306b] sm:text-2xl dark:text-white'
const sign = 'flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-[#12306b] text-xl ring-2 ring-[#e8b949]'
</script>

<template>
    <Frame :title="t('Our Vision & Mission')" :heading="t('Our Vision & Mission')" href="/vision-mission">
        <div class="grid items-start gap-4 lg:grid-cols-12">
            <article class="min-w-0 space-y-4 lg:col-span-9">
                <div v-if="content.photo" :class="box" class="overflow-hidden p-2">
                    <img :src="`/storage/${content.photo}`" :alt="t('Our Vision & Mission')" decoding="async" fetchpriority="high" class="aspect-[16/9] w-full rounded-lg object-cover lg:aspect-[21/9]">
                </div>

                <section v-if="content.vision" :class="box" class="p-4 sm:p-7">
                    <h2 :class="heading"><span :class="sign" aria-hidden="true">👁</span>{{ t('Our Vision') }}</h2>
                    <blockquote class="mt-4 whitespace-pre-line break-words border-l-4 border-[#e8b949] bg-[#eef1f8] px-4 py-4 text-[15px] leading-7 text-slate-700 sm:px-6 sm:text-lg sm:leading-8 dark:bg-slate-800/60 dark:text-slate-200">{{ content.vision }}</blockquote>
                </section>

                <section v-if="mission.length" :class="box" class="p-4 sm:p-7">
                    <h2 :class="heading"><span :class="sign" aria-hidden="true">🎯</span>{{ t('Our Mission') }}</h2>
                    <p v-if="mission.length === 1" class="mt-4 break-words text-justify text-[15px] leading-7 text-slate-600 sm:text-base sm:leading-8 dark:text-slate-300">{{ mission[0] }}</p>
                    <ol v-else class="mt-4 space-y-3">
                        <li v-for="(point, i) in mission" :key="i" class="flex gap-3 rounded-lg border border-slate-200 p-3 transition duration-300 hover:translate-x-1 hover:border-[#e8b949] hover:shadow-md sm:p-4 dark:border-slate-800">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#e8b949] text-sm font-extrabold text-[#0b1f48]" aria-hidden="true">{{ num(i + 1) }}</span>
                            <span class="min-w-0 break-words text-sm leading-6 text-slate-700 sm:text-[15px] sm:leading-7 dark:text-slate-300">{{ point }}</span>
                        </li>
                    </ol>
                </section>

                <section v-if="values.length" :class="box" class="p-4 sm:p-7">
                    <h2 :class="heading"><span :class="sign" aria-hidden="true">💎</span>{{ t('Core Values') }}</h2>
                    <ul class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        <li v-for="(value, i) in values" :key="i" class="break-words rounded-lg border-t-[3px] border-[#e8b949] bg-[#12306b] px-4 py-4 text-center text-sm font-semibold leading-6 text-white transition duration-300 hover:-translate-y-1 hover:shadow-lg">{{ value }}</li>
                    </ul>
                </section>

                <p v-if="nothing" :class="box" class="px-4 py-14 text-center text-sm text-slate-500 dark:text-slate-400">{{ t('This page will be written soon.') }}</p>
            </article>

            <aside :class="box" class="overflow-hidden lg:sticky lg:top-4 lg:col-span-3">
                <h2 class="border-b-2 border-[#e8b949] bg-[#12306b] px-4 py-3 text-base font-bold text-white">{{ t('Related pages') }}</h2>
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    <li v-for="page in related" :key="page.href">
                        <Link :href="page.href" class="group flex items-center gap-2 px-4 py-3 text-sm font-semibold transition-colors hover:bg-[#eef1f8] dark:hover:bg-slate-800" :class="page.here ? 'text-[#92700f] dark:text-[#e8b949]' : 'text-slate-700 dark:text-slate-300'" :aria-current="page.here ? 'page' : undefined">
                            <span class="text-[#e8b949] transition-transform duration-200 group-hover:translate-x-1" aria-hidden="true">›</span>
                            <span class="min-w-0 break-words">{{ t(page.label) }}</span>
                        </Link>
                    </li>
                </ul>
            </aside>
        </div>
    </Frame>
</template>
