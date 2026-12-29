<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import RichText from '@/Components/Achievements/RichText.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'
import { ref, watch } from 'vue'

const props = defineProps({ kind: String, heading: String, filters: Object, rows: Object, grades: { type: Array, default: () => [] } })

const { t, num } = usePublicLang()
const filters = useFilters('information', props.filters, ['search'], props.kind)

const isPdf = (file) => /\.pdf$/i.test(file)
const url = (file) => `/storage/${file}`

// the letter opened over the page; a PDF is loaded only when asked for
const open = ref(null)
const closer = ref(null)
watch(open, (letter) => { document.body.style.overflow = letter ? 'hidden' : '' })
watch(closer, (el) => el?.focus())
</script>

<template>
    <Frame :title="t(heading)" :heading="t(heading)" :href="`/${kind}`">
        <div v-if="rows.total || filters.search" class="mb-5 flex justify-end">
            <input v-model="filters.search" type="search" maxlength="100" :placeholder="t('Search documents...')" :aria-label="t('Search documents...')" class="h-10 w-full rounded-lg border-slate-300 bg-white py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] sm:w-80 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
        </div>

        <div v-if="rows.data.length" class="grid gap-4 sm:grid-cols-2 sm:gap-5 lg:grid-cols-3">
            <article v-for="letter in rows.data" :key="letter.id" :class="letter.body ? 'sm:col-span-2 lg:col-span-3' : ''" class="flex min-w-0 flex-col overflow-hidden rounded-[14px] border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] transition hover:border-[#e8b949] hover:shadow-[0_14px_34px_rgba(11,31,72,0.18)] dark:border-slate-800 dark:bg-slate-900 dark:hover:border-[#e8b949]">
                <button v-if="letter.file" type="button" :class="letter.body ? 'sm:max-w-sm' : ''" class="block aspect-[4/3] w-full overflow-hidden border-b-[3px] border-[#e8b949] bg-slate-100 dark:bg-slate-800" :aria-label="`${t('View')}: ${letter.title}`" @click="open = letter">
                    <span v-if="isPdf(letter.file)" class="flex h-full flex-col items-center justify-center gap-2 bg-gradient-to-br from-[#0b1f48] to-[#1d448f] text-white">
                        <span class="text-5xl" aria-hidden="true">📄</span>
                        <span class="rounded-full bg-white/15 px-3 py-1 text-xs font-bold ring-1 ring-white/20">PDF</span>
                    </span>
                    <img v-else :src="url(letter.file)" :alt="letter.title" loading="lazy" decoding="async" class="h-full w-full object-cover object-top">
                </button>
                <div class="flex flex-1 flex-col gap-1.5 p-4 text-sm text-slate-600 dark:text-slate-300">
                    <h3 class="break-words text-base font-extrabold leading-snug text-[#0b1f48] dark:text-white">{{ letter.title }}</h3>
                    <RichText v-if="letter.body" :text="letter.body" class="text-[15px] leading-7" />
                    <p v-if="letter.authority" class="break-words">{{ letter.authority }}</p>
                    <p v-if="letter.memo_no" class="break-words text-xs">{{ t('Memo no') }}: <b>{{ letter.memo_no }}</b></p>
                    <p v-if="letter.issued_on" class="text-xs">{{ t('Date of issue') }}: <b>{{ letter.issued_on }}</b></p>
                    <div v-if="letter.file" class="mt-auto grid grid-cols-2 gap-2 pt-3 sm:max-w-xs">
                        <button type="button" class="rounded-lg bg-[#12306b] px-3 py-2 text-xs font-bold text-white hover:bg-[#1d448f]" @click="open = letter">{{ t('View') }}</button>
                        <a :href="url(letter.file)" download class="rounded-lg border border-slate-200 px-3 py-2 text-center text-xs font-bold text-[#1d448f] hover:border-[#e8b949] dark:border-slate-700 dark:text-[#9dbbf5]">{{ t('Download') }}</a>
                    </div>
                </div>
            </article>
        </div>
        <div v-else-if="filters.search || !grades.length" class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <p class="text-4xl" aria-hidden="true">📄</p>
            <p class="mt-3 text-sm text-slate-500">{{ t(filters.search ? 'No document found.' : 'Nothing has been published yet.') }}</p>
        </div>

        <Pager :page="rows" />

        <!-- Exam System: the grading scale the results are made with -->
        <section v-if="grades.length" class="max-w-3xl overflow-hidden rounded-[14px] border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900" :class="(rows.data.length || filters.search) && 'mt-5'">
            <h2 class="bg-[#12306b] px-4 py-3 font-extrabold text-white">{{ t('Grading system') }}</h2>
            <table class="w-full text-center text-sm sm:text-[15px]">
                <thead><tr class="border-b border-slate-200 text-[#0b1f48] dark:border-slate-800 dark:text-white"><th v-for="h in ['Marks (%)', 'Grade', 'Grade point']" :key="h" class="px-3 py-2.5 !text-center">{{ t(h) }}</th></tr></thead>
                <tbody>
                    <tr v-for="g in grades" :key="g.grade" class="border-b border-slate-100 last:border-0 dark:border-slate-800" :class="g.fail ? 'text-red-600 dark:text-red-400' : 'text-slate-700 dark:text-slate-300'">
                        <td class="px-3 py-2.5">{{ num(g.marks) }}</td><td class="px-3 py-2.5 font-extrabold">{{ g.grade }}</td><td class="px-3 py-2.5">{{ num(g.point) }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <div v-if="open" class="fixed inset-0 z-[90] flex flex-col bg-black/85 p-2 sm:p-4" role="dialog" aria-modal="true" :aria-label="open.title" @keydown.esc="open = null" @click.self="open = null">
            <div class="mx-auto mb-2 flex w-full max-w-4xl items-center justify-between gap-3 text-white">
                <p class="min-w-0 truncate text-sm font-semibold">{{ open.title }}</p>
                <div class="flex shrink-0 items-center gap-2">
                    <a :href="url(open.file)" target="_blank" rel="noopener" class="rounded-lg bg-white/10 px-3 py-2 text-xs font-bold hover:bg-white/20">{{ t('Open in new tab') }}</a>
                    <button ref="closer" type="button" class="h-9 w-9 rounded-lg bg-white/10 hover:bg-white/20" :aria-label="t('Close')" @click="open = null">✕</button>
                </div>
            </div>
            <div class="mx-auto min-h-0 w-full max-w-4xl flex-1 overflow-auto">
                <iframe v-if="isPdf(open.file)" :src="url(open.file)" :title="open.title" class="h-full w-full rounded-lg bg-white" />
                <img v-else :src="url(open.file)" :alt="open.title" class="mx-auto w-auto max-w-full rounded-lg bg-white">
            </div>
        </div>
    </Frame>
</template>
