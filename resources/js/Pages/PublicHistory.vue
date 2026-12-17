<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'

defineProps({ content: Object })

const { t } = usePublicLang()
const related = [
    { label: 'History', href: '/history', here: true },
    { label: 'About Us', href: '/about' },
    { label: 'Our Vision & Mission', href: '/vision-mission' },
    { label: 'Achievements', href: '/achievements' },
    { label: 'Campus Tour', href: '/campus-tour' },
    { label: 'Contact', href: '/contact' },
]
const box = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900'
</script>

<template>
    <Frame :title="t('History')" :heading="t('History')" href="/history">
        <div class="grid items-start gap-4 lg:grid-cols-12">
            <article class="min-w-0 space-y-4 lg:col-span-9">
                <div v-if="content.photo" :class="box" class="overflow-hidden p-2">
                    <img :src="`/storage/${content.photo}`" :alt="t('School History')" decoding="async" fetchpriority="high" class="aspect-[16/9] w-full rounded-lg object-cover lg:aspect-[21/9]">
                </div>

                <section v-if="content.history" :class="box" class="p-4 sm:p-7">
                    <h2 class="flex items-center gap-3 text-xl font-extrabold text-[#12306b] sm:text-2xl dark:text-white">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-[#12306b] text-xl ring-2 ring-[#e8b949]" aria-hidden="true">📜</span>{{ t('School History') }}
                    </h2>
                    <p class="mt-4 whitespace-pre-line break-words border-l-4 border-[#e8b949] pl-4 text-[15px] leading-7 text-slate-600 sm:pl-6 sm:text-base sm:leading-8 dark:text-slate-300">{{ content.history }}</p>
                </section>

                <p v-if="!content.history && !content.photo" :class="box" class="px-4 py-14 text-center text-sm text-slate-500 dark:text-slate-400">{{ t('This page will be written soon.') }}</p>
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
