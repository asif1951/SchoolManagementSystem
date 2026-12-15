<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import RichText from '@/Components/Achievements/RichText.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'

const props = defineProps({ leader: Object, kind: Object })

const { t } = usePublicLang()
const related = [
    { label: 'Honorable Chairman', href: '/honorable-chairman', here: props.kind.person === 'Chairman' },
    { label: 'Our Principal', href: '/our-principal', here: props.kind.person === 'Principal' },
    { label: 'Our Vision & Mission', href: '/vision-mission' },
    { label: 'Campus Tour', href: '/campus-tour' },
    { label: 'Achievements', href: '/achievements' },
    { label: 'About Us', href: '/about' },
]
const box = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900'
</script>

<template>
    <Frame :title="t(kind.title)" :heading="t(kind.title)" :href="kind.url">
        <div class="grid items-start gap-4 lg:grid-cols-12">
            <article class="min-w-0 lg:col-span-9">
                <div v-if="leader" :class="box" class="overflow-hidden md:grid md:grid-cols-[18rem_1fr]">
                    <div class="bg-gradient-to-b from-[#0b1f48] to-[#1d448f] p-6 text-center text-white">
                        <span class="mx-auto flex aspect-[4/5] w-48 items-center justify-center overflow-hidden rounded-xl border-[3px] border-[#e8b949] bg-white/10 shadow-xl sm:w-56">
                            <img v-if="leader.photo" :src="`/storage/${leader.photo}`" :alt="leader.name" decoding="async" fetchpriority="high" class="h-full w-full object-cover">
                            <svg v-else class="h-20 w-20 text-white/50" fill="none" stroke="currentColor" stroke-width="1.4" viewBox="0 0 24 24" aria-hidden="true"><path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                        </span>
                        <h2 class="mt-4 break-words text-lg font-extrabold">{{ leader.name }}</h2>
                        <span class="mx-auto mt-2 block h-0.5 w-10 bg-[#e8b949]" />
                        <p class="mt-2 break-words text-sm font-semibold text-[#e8b949]">{{ leader.designation || t(kind.person) }}</p>
                    </div>

                    <div class="min-w-0 p-5 sm:p-8">
                        <h3 class="text-xl font-extrabold text-[#12306b] sm:text-2xl dark:text-white">{{ t(`${kind.person}'s Message`) }}</h3>
                        <span class="block font-serif text-6xl leading-none text-[#e8b949]" aria-hidden="true">“</span>
                        <RichText v-if="leader.message" :text="leader.message" class="-mt-3 text-[15px] leading-8 text-slate-600 sm:text-base dark:text-slate-300" />
                        <p v-else class="text-sm italic text-slate-500">{{ t(`The ${kind.person.toLowerCase()}'s message will be added here.`) }}</p>
                        <p class="mt-6 border-t border-slate-200 pt-4 text-right text-sm font-bold text-slate-900 dark:border-slate-800 dark:text-white">— {{ leader.name }}</p>
                    </div>
                </div>
                <p v-else :class="box" class="px-4 py-14 text-center text-sm text-slate-500 dark:text-slate-400">{{ t('This page will be written soon.') }}</p>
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
