<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'
import { routinePdf } from '@/lib/routinePdf'
import { computed, onMounted } from 'vue'

const props = defineProps({ filters: Object, rows: Object, exams: Array, school: Object })

const { t, num } = usePublicLang()
const filters = useFilters('exam-routine', props.filters)
const chips = computed(() => [{ id: '', name: 'All', total: props.exams.reduce((a, e) => a + e.total, 0) }, ...props.exams])

// fetched ahead of the click: the PDF is made inside the click, or the browser would block the new tab
let logo = null
onMounted(() => {
    document.fonts?.load('400 20px "Noto Sans Bengali"')
    if (!props.school.logo) return
    const img = new Image()
    img.onload = () => { logo = img }
    img.src = props.school.logo
})

const urls = new Map()
const open = (card) => {
    const url = URL.createObjectURL(routinePdf(card, props.school, logo, t))
    urls.set(url, setTimeout(() => { URL.revokeObjectURL(url); urls.delete(url) }, 120000))
    if (window.open(url, '_blank')) return
    // no new tab allowed (some in-app browsers): hand over the file instead
    const a = document.createElement('a')
    a.href = url
    a.download = `exam-routine-${card.key}.pdf`
    a.click()
}
</script>

<template>
    <Frame :title="t('Exam Routine')" :heading="t('Exam Routine')" href="/exam-routine">
        <section v-if="exams.length" class="mb-5 flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 lg:flex-row lg:items-center lg:justify-between dark:border-slate-800 dark:bg-slate-900">
            <div class="flex min-w-0 gap-2 overflow-x-auto pb-1 lg:flex-wrap lg:pb-0" role="group">
                <button v-for="e in chips" :key="e.id" type="button" :aria-pressed="filters.exam === e.id" class="shrink-0 rounded-full border px-4 py-2 text-sm font-semibold transition" :class="filters.exam === e.id ? 'border-[#12306b] bg-[#12306b] text-white shadow' : 'border-slate-200 text-slate-600 hover:border-[#e8b949] dark:border-slate-700 dark:text-slate-300'" @click="filters.exam = e.id">
                    {{ t(e.name) }} <span class="ml-1 text-xs opacity-70">{{ num(e.total) }}</span>
                </button>
            </div>
            <input v-model="filters.search" type="search" maxlength="100" :placeholder="t('Search by class...')" :aria-label="t('Search by class...')" class="h-10 w-full shrink-0 rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] lg:w-72 dark:border-slate-700 dark:bg-slate-950">
        </section>

        <div v-if="rows.data.length" class="grid gap-3 sm:grid-cols-2 sm:gap-5 lg:grid-cols-3">
            <button v-for="c in rows.data" :key="c.key" type="button" class="group flex min-w-0 flex-col overflow-hidden rounded-[14px] border border-slate-200 bg-white text-left shadow-[0_3px_14px_rgba(11,31,72,0.07)] transition duration-300 hover:-translate-y-1 hover:border-[#e8b949] hover:shadow-[0_14px_34px_rgba(11,31,72,0.18)] dark:border-slate-800 dark:bg-slate-900 dark:hover:border-[#e8b949]" @click="open(c)">
                <span class="flex items-start justify-between gap-3 border-b-[3px] border-[#e8b949] bg-[#12306b] p-4 text-white">
                    <span class="min-w-0">
                        <span class="block break-words text-lg font-extrabold leading-snug">{{ t(c.class) }}</span>
                        <span class="mt-1 block break-words text-xs font-semibold text-[#e8b949]">{{ t(c.exam) }} {{ num(c.year) }}</span>
                    </span>
                    <span class="shrink-0 rounded-lg bg-red-600 px-2 py-1 text-[11px] font-extrabold tracking-wider">PDF</span>
                </span>
                <span class="flex flex-1 flex-col gap-2 p-4 text-sm text-slate-600 dark:text-slate-300">
                    <span class="break-words"><span aria-hidden="true">📅</span> {{ c.from }}<template v-if="c.to !== c.from"> – {{ c.to }}</template></span>
                    <span><span aria-hidden="true">📝</span> {{ num(c.papers.length) }} {{ t(c.papers.length === 1 ? 'Subject' : 'Subjects') }}</span>
                    <span class="mt-1 flex items-center justify-between gap-2">
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="c.running ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'">{{ t(c.running ? 'Exam running' : 'Upcoming') }}</span>
                        <span class="text-xs font-bold text-[#1d448f] group-hover:underline dark:text-[#9dbbf5]">{{ t('View routine') }} ›</span>
                    </span>
                </span>
            </button>
        </div>
        <div v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <p class="text-4xl" aria-hidden="true">🗓️</p>
            <p class="mt-3 text-sm text-slate-500">{{ t(filters.search || filters.exam ? 'No routine found.' : 'There is no exam routine right now.') }}</p>
        </div>

        <Pager :page="rows" />
    </Frame>
</template>
