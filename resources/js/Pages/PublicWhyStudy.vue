<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import { usePublicLang } from '@/composables/usePublicLang'

defineProps({ reasons: Array })

const { t, num } = usePublicLang()
</script>

<template>
    <Frame :title="t('Why Study Here')" :heading="t('Why Study Here')" href="/why-study-here">
        <ul v-if="reasons.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="(reason, i) in reasons" :key="i" class="flex items-start gap-3 rounded-[14px] border border-slate-200 bg-white p-5 shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-[#12306b] text-sm font-bold text-white">{{ num(i + 1) }}</span>
                <p class="min-w-0 break-words pt-1.5 text-[15px] font-semibold text-slate-700 dark:text-slate-200">{{ reason }}</p>
            </li>
        </ul>
        <p v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900">{{ t('Nothing has been published yet.') }}</p>
    </Frame>
</template>
