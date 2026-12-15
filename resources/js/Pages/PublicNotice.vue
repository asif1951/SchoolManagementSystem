<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'

defineProps({ notice: Object, latest: Array })

const { t, locale } = usePublicLang()
const long = (d) => (d ? new Date(d).toLocaleDateString(locale(), { day: 'numeric', month: 'long', year: 'numeric' }) : '')
const box = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900'
</script>

<template>
    <Frame :title="notice.title" :heading="t('Notices')" href="/notices">
        <div class="grid items-start gap-4 lg:grid-cols-12">
            <article :class="box" class="min-w-0 overflow-hidden lg:col-span-9">
                <header class="border-b-[3px] border-[#e8b949] bg-gradient-to-r from-[#0b1f48] to-[#1d448f] px-4 py-5 text-white sm:px-8 sm:py-7">
                    <span class="inline-block rounded-full bg-white/15 px-3 py-1 text-xs font-bold uppercase tracking-wide ring-1 ring-white/20">{{ t('Notice') }}</span>
                    <h2 class="mt-3 break-words text-xl font-extrabold leading-snug sm:text-2xl">{{ notice.title }}</h2>
                    <p v-if="notice.date" class="mt-2 text-sm text-white/80">📅 {{ long(notice.date) }}</p>
                </header>

                <div class="space-y-5 p-4 sm:p-8">
                    <p v-if="notice.description" class="whitespace-pre-line break-words text-[15px] leading-8 text-slate-700 sm:text-base dark:text-slate-200">{{ notice.description }}</p>
                    <p v-else-if="!notice.attachment" class="text-sm italic text-slate-500">{{ t('No description available for this notice.') }}</p>

                    <template v-if="notice.attachment">
                        <img v-if="notice.image" :src="`/storage/${notice.attachment}`" :alt="notice.title" loading="lazy" decoding="async" class="mx-auto max-h-[80vh] w-auto max-w-full rounded-lg border border-slate-200 dark:border-slate-700">
                        <a :href="`/storage/${notice.attachment}`" target="_blank" rel="noopener" download class="inline-flex h-11 items-center gap-2 rounded-lg bg-[#12306b] px-5 text-sm font-bold text-white shadow hover:brightness-110">⬇ {{ t('Download') }}</a>
                    </template>
                </div>

                <footer class="border-t border-slate-100 px-4 py-3 sm:px-8 dark:border-slate-800">
                    <Link href="/notices" class="text-sm font-bold text-[#12306b] dark:text-[#9dbbf5]">← {{ t('All notices') }}</Link>
                </footer>
            </article>

            <aside v-if="latest.length" :class="box" class="overflow-hidden lg:sticky lg:top-4 lg:col-span-3">
                <h2 class="border-b-2 border-[#e8b949] bg-[#12306b] px-4 py-3 text-base font-bold text-white">{{ t('Latest notices') }}</h2>
                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    <li v-for="n in latest" :key="n.id">
                        <Link :href="`/notices/${n.id}`" class="group flex gap-2 px-4 py-3 text-sm font-semibold text-slate-700 transition-colors hover:bg-[#eef1f8] dark:text-slate-300 dark:hover:bg-slate-800">
                            <span class="text-[#e8b949] transition-transform duration-200 group-hover:translate-x-1" aria-hidden="true">›</span>
                            <span class="min-w-0 break-words">{{ n.title }}</span>
                        </Link>
                    </li>
                </ul>
            </aside>
        </div>
    </Frame>
</template>
