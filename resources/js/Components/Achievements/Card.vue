<script setup>
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'

defineProps({ item: { type: Object, required: true }, list: Boolean, compact: Boolean })

const { t, num, locale } = usePublicLang()
const day = (d) => new Date(`${d}T00:00:00`).toLocaleDateString(locale(), { day: 'numeric', month: 'short', year: 'numeric' })
</script>

<template>
    <Link :href="route('achievements.show', item.id)" class="group flex min-w-0 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-lg dark:border-slate-800 dark:bg-slate-900" :class="list ? 'flex-col sm:flex-row' : 'flex-col'">
        <span class="relative block shrink-0 overflow-hidden bg-[#12306b]" :class="list ? 'aspect-[16/9] sm:aspect-auto sm:min-h-[11rem] sm:w-72' : 'aspect-[16/9]'">
            <img v-if="item.cover" :src="`/storage/${item.cover}`" :alt="item.title" loading="lazy" decoding="async" class="absolute inset-0 h-full w-full object-cover transition duration-500 group-hover:scale-105">
            <span v-else class="absolute inset-0 flex items-center justify-center text-5xl" aria-hidden="true">🏆</span>
            <span class="absolute left-2 top-2 rounded-full bg-[#12306b]/90 px-2.5 py-1 text-[11px] font-bold text-white ring-1 ring-white/20">🏅 {{ t('Achievement') }}</span>
            <span v-if="item.count > 1" class="absolute right-2 top-2 rounded-full bg-black/70 px-2.5 py-1 text-[11px] font-bold text-white">{{ num(item.count) }} {{ t('Photos') }}</span>
        </span>
        <span class="flex min-w-0 flex-1 flex-col" :class="compact ? 'p-3' : 'p-4 sm:p-5'">
            <span class="text-xs font-bold text-[#92700f] dark:text-[#e8b949]">📅 {{ day(item.date) }}</span>
            <span class="mt-2 line-clamp-2 break-words font-bold leading-snug text-slate-900 group-hover:text-[#12306b] dark:text-white dark:group-hover:text-[#9dbbf5]" :class="compact ? 'text-sm' : 'text-base'">{{ item.title }}</span>
            <template v-if="!compact">
                <span class="mt-3 block h-0.5 w-10 bg-[#e8b949]" />
                <span class="mt-3 line-clamp-3 break-words text-sm leading-6 text-slate-600 dark:text-slate-400">{{ item.excerpt }}</span>
            </template>
            <span class="mt-auto block pt-3">
                <span class="block text-xs font-bold text-[#12306b] dark:text-[#9dbbf5]" :class="compact ? '' : 'border-t border-slate-100 pt-3 dark:border-slate-800'">{{ t('Read More') }} <span class="text-[#92700f] dark:text-[#e8b949]">→</span></span>
            </span>
        </span>
    </Link>
</template>
