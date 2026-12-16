<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({ kind: String, filters: Object, rows: Object, designations: Array })

const { t, num } = usePublicLang()
const staff = props.kind === 'staff'
const base = staff ? '/staff' : '/teachers'
const heading = computed(() => t(staff ? 'Our Staff' : 'Our Teachers'))
const filters = useFilters(staff ? 'staff' : 'teachers', props.filters)
const input = 'h-10 w-full rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950'
</script>

<template>
    <Frame :title="heading" :heading="heading" :href="base">
        <section class="mb-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 md:grid-cols-[auto_minmax(0,1fr)_14rem] md:items-center dark:border-slate-800 dark:bg-slate-900">
            <p class="whitespace-nowrap text-sm text-slate-500 md:pr-3 dark:text-slate-400">{{ t('Total') }}: <b class="text-slate-900 dark:text-white">{{ num(rows.total) }}</b></p>
            <input v-model="filters.search" type="search" maxlength="80" :placeholder="t('Search by name...')" :aria-label="t('Search by name...')" :class="input">
            <select v-model="filters.designation" :aria-label="t('Designation')" :class="input">
                <option value="">{{ t('All designations') }}</option>
                <option v-for="d in designations" :key="d.id" :value="d.id">{{ d.name }}</option>
            </select>
        </section>

        <ul v-if="rows.data.length" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            <li v-for="p in rows.data" :key="p.id" class="flex">
                <Link :href="`${base}/${p.id}`" class="group flex w-full flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white text-center shadow-[0_3px_14px_rgba(11,31,72,0.07)] transition duration-300 hover:-translate-y-1.5 hover:border-[#e8b949] hover:shadow-[0_16px_36px_rgba(11,31,72,0.18)] dark:border-slate-800 dark:bg-slate-900 dark:hover:border-[#e8b949]">
                    <span class="relative block h-24 bg-gradient-to-br from-[#0b1f48] to-[#1d448f]">
                        <span class="absolute inset-x-0 bottom-0 h-[3px] bg-[#e8b949]" />
                    </span>
                    <span class="relative z-[1] mx-auto -mt-16 block h-32 w-32 overflow-hidden rounded-full border-4 border-white bg-[#e8edf8] shadow-lg ring-2 ring-[#e8b949] dark:border-slate-900 dark:bg-slate-800">
                        <img v-if="p.photo" :src="`/storage/${p.photo}`" :alt="p.name" loading="lazy" decoding="async" class="h-full w-full object-cover object-top transition duration-500 group-hover:scale-110">
                        <span v-else class="flex h-full items-center justify-center text-4xl font-bold text-[#12306b]/40 dark:text-[#9dbbf5]/40">{{ p.name?.charAt(0) }}</span>
                    </span>
                    <span class="flex flex-1 flex-col px-4 pb-4 pt-3">
                        <span class="break-words text-base font-bold text-slate-900 group-hover:text-[#12306b] dark:text-white dark:group-hover:text-[#9dbbf5]">{{ p.name }}</span>
                        <span class="mt-1 text-xs font-bold uppercase tracking-wide text-[#92700f] dark:text-[#e8b949]">{{ p.designation || t(staff ? 'Staff Member' : 'Teacher') }}</span>
                        <span v-if="p.department" class="mt-2 text-sm text-slate-600 dark:text-slate-400">{{ p.department }}</span>
                        <span v-if="p.qualification" class="mt-1 line-clamp-2 text-xs text-slate-500 dark:text-slate-400">🎓 {{ p.qualification }}</span>
                        <span class="mt-auto block pt-4">
                            <span class="block rounded-full bg-[#12306b] py-2 text-xs font-bold text-white transition-colors group-hover:bg-[#e8b949] group-hover:text-[#0b1f48]">{{ t('View Profile') }} →</span>
                        </span>
                    </span>
                </Link>
            </li>
        </ul>
        <p v-else class="rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900">{{ t('No one found.') }}</p>

        <Pager :page="rows" />
    </Frame>
</template>
