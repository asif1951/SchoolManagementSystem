<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({ filters: Object, rows: Object, types: Object })

const { t, num } = usePublicLang()
const filters = useFilters('jobs', props.filters)
const total = computed(() => Object.values(props.types).reduce((a, b) => a + Number(b), 0))
const chips = computed(() => [['', 'All', total.value], ...Object.entries(props.types).map(([name, n]) => [name, name, n])])
</script>

<template>
    <Frame :title="t('Job Circular')" :heading="t('Job Circular')" href="/jobs">
        <section v-if="total" class="mb-5 flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 lg:flex-row lg:items-center lg:justify-between dark:border-slate-800 dark:bg-slate-900">
            <div class="flex min-w-0 gap-2 overflow-x-auto pb-1 lg:flex-wrap lg:pb-0" role="group">
                <button v-for="[value, name, n] in chips" :key="value" type="button" :aria-pressed="filters.type === value" class="shrink-0 rounded-full border px-4 py-2 text-sm font-semibold transition" :class="filters.type === value ? 'border-[#12306b] bg-[#12306b] text-white shadow' : 'border-slate-200 text-slate-600 hover:border-[#e8b949] dark:border-slate-700 dark:text-slate-300'" @click="filters.type = value">
                    {{ t(name) }} <span class="ml-1 text-xs opacity-70">{{ num(n) }}</span>
                </button>
            </div>
            <input v-model="filters.search" type="search" maxlength="100" :placeholder="t('Search by post...')" :aria-label="t('Search by post...')" class="h-10 w-full shrink-0 rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] lg:w-72 dark:border-slate-700 dark:bg-slate-950">
        </section>

        <div v-if="rows.data.length" class="grid gap-3 sm:grid-cols-2 sm:gap-5 lg:grid-cols-3">
            <Link v-for="job in rows.data" :key="job.id" :href="`/jobs/${job.id}`" class="group flex min-w-0 flex-col overflow-hidden rounded-[14px] border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] transition duration-300 hover:-translate-y-1 hover:border-[#e8b949] hover:shadow-[0_14px_34px_rgba(11,31,72,0.18)] dark:border-slate-800 dark:bg-slate-900 dark:hover:border-[#e8b949]">
                <span class="block border-b-[3px] border-[#e8b949] bg-gradient-to-br from-[#0b1f48] to-[#1d448f] p-4 text-white">
                    <span class="flex items-center justify-between gap-2">
                        <span class="rounded-full bg-white/15 px-2.5 py-1 text-[11px] font-bold ring-1 ring-white/20">{{ t(job.job_type) }}</span>
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="job.days_left <= 3 ? 'bg-red-600' : 'bg-emerald-600'">{{ job.days_left === 0 ? t('Last day today') : `${num(job.days_left)} ${t(job.days_left === 1 ? 'day left' : 'days left')}` }}</span>
                    </span>
                    <span class="mt-3 line-clamp-2 break-words text-lg font-extrabold leading-snug">{{ job.title }}</span>
                    <span v-if="job.department" class="mt-1 block truncate text-xs font-semibold text-[#e8b949]">{{ job.department }}</span>
                </span>
                <span class="flex flex-1 flex-col gap-2 p-4 text-sm text-slate-600 dark:text-slate-300">
                    <span v-if="job.vacancy"><span aria-hidden="true">👥</span> {{ t('Vacancy') }}: <b>{{ num(job.vacancy) }}</b></span>
                    <span v-if="job.salary" class="break-words"><span aria-hidden="true">💰</span> {{ t('Salary') }}: <b>{{ job.salary }}</b></span>
                    <span><span aria-hidden="true">📅</span> {{ t('Last date') }}: <b>{{ job.deadline }}</b></span>
                    <span class="mt-auto flex items-center justify-between gap-2 border-t border-slate-100 pt-3 text-xs font-bold text-[#1d448f] dark:border-slate-800 dark:text-[#9dbbf5]">
                        {{ t(job.online_apply ? 'View & apply online' : 'View details') }}
                        <span class="transition group-hover:translate-x-1" aria-hidden="true">→</span>
                    </span>
                </span>
            </Link>
        </div>
        <div v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <p class="text-4xl" aria-hidden="true">💼</p>
            <p class="mt-3 text-sm text-slate-500">{{ t(filters.search || filters.type ? 'No job found.' : 'There is no open job right now.') }}</p>
        </div>

        <Pager :page="rows" />
    </Frame>
</template>
