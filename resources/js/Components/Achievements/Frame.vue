<script setup>
import PublicFooter from '@/Components/PublicFooter.vue'
import PublicNavbar from '@/Components/PublicNavbar.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { useTheme } from '@/composables/useTheme'
import { Head, Link } from '@inertiajs/vue3'
import { onMounted } from 'vue'

// also the frame of other simple public pages: they give their own heading and address
defineProps({ title: String, banner: { type: Boolean, default: true }, heading: String, href: { type: String, default: '/achievements' } })

const { t } = usePublicLang()
const { initTheme } = useTheme()
onMounted(initTheme)
</script>

<template>
    <Head :title="title" />
    <div class="school-page min-h-screen overflow-x-clip bg-[#eef1f8] text-slate-800 dark:bg-slate-950 dark:text-slate-100">
        <PublicNavbar :ticker="false" class="print:hidden" />

        <div v-if="banner" class="print:hiddenborder-b-[3px] border-[#e8b949] bg-gradient-to-r from-[#0b1f48] to-[#1d448f] text-white">
            <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-4 sm:px-6 sm:py-6 lg:px-[50px]">
                <h1 class="text-xl font-extrabold sm:text-2xl">{{ heading ?? t('Achievements') }}</h1>
                <nav class="flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1.5 text-xs font-semibold" aria-label="Breadcrumb">
                    <Link href="/" class="hover:text-[#e8b949]">{{ t('Home') }}</Link>
                    <span aria-hidden="true">›</span>
                    <Link :href="href" class="text-[#e8b949]">{{ heading ?? t('Achievements') }}</Link>
                </nav>
            </div>
        </div>

        <main class="px-3 py-5 sm:px-6 lg:px-[50px] lg:py-7">
            <slot />
        </main>

        <PublicFooter class="print:hidden" />
    </div>
</template>
