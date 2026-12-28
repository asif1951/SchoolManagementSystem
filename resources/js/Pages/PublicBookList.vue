<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import PaperButtons from '@/Components/Website/PaperButtons.vue'
import { allRows } from '@/composables/useAllRows'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'
import { usePage } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({ filters: Object, years: Array, classes: Array, rows: Object })

const { t, num } = usePublicLang()
const filters = useFilters('book-list', props.filters)
const control = 'h-10 w-full rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950'
// the books of this page under their class
const byClass = (books) => {
    const out = []
    for (const b of books) {
        if (out.at(-1)?.name !== b.class) out.push({ name: b.class, books: [] })
        out.at(-1).books.push(b)
    }
    return out
}
const groups = computed(() => byClass(props.rows.data))

const page = usePage()
const make = async (paper) => paper.tableSheet({
    school: page.props.school, title: `${t('Book List')} ${num(props.filters.year)}`, sub: props.classes.find((c) => c.key === props.filters.class)?.name ?? '',
    columns: [{ title: '#', width: 1, center: true }, { title: t('Book'), width: 6, bold: true }, { title: t('Subject'), width: 4 }, { title: t('Author'), width: 5 }, { title: t('Publisher'), width: 3 }],
    rows: byClass(await allRows(props.rows)).flatMap((g) => [{ group: g.name }, ...g.books.map((b, i) => [num(i + 1), b.title, b.subject, b.author, b.publisher])]),
})
</script>

<template>
    <Frame :title="t('Book List')" :heading="t('Book List')" href="/book-list">
        <section v-if="years.length" class="mb-5 grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 md:grid-cols-[minmax(0,1fr)_13rem_9rem] dark:border-slate-800 dark:bg-slate-900">
            <input v-model="filters.search" type="search" maxlength="100" :placeholder="t('Search by book, subject or author...')" :aria-label="t('Search by book, subject or author...')" :class="control" class="col-span-2 md:col-span-1">
            <select v-model="filters.class" :aria-label="t('Class')" :class="control"><option value="">{{ t('All classes') }}</option><option v-for="c in classes" :key="c.key" :value="c.key">{{ c.name }}</option></select>
            <select v-model="filters.year" :aria-label="t('Session')" :class="control" @change="filters.class = ''"><option v-for="y in years" :key="y" :value="y">{{ num(y) }}</option></select>
        </section>

        <div v-if="groups.length" class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ t('Total') }}: <b class="text-slate-900 dark:text-white">{{ num(rows.total) }}</b></p>
            <PaperButtons :make="make" :name="['book-list', filters.class, filters.year].filter(Boolean).join('-')" class="w-full sm:w-auto" />
        </div>
        <div v-if="groups.length" class="grid items-start gap-5 lg:grid-cols-2">
            <section v-for="g in groups" :key="g.name" :class="groups.length === 1 ? 'lg:col-span-2' : ''" class="overflow-hidden rounded-[14px] border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900">
                <h2 class="border-b-[3px] border-[#e8b949] bg-[#12306b] px-4 py-3 text-lg font-extrabold text-white">{{ g.name }}</h2>
                <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                    <li v-for="b in g.books" :key="b.id" class="flex items-start gap-3 px-4 py-3">
                        <span class="flex h-11 w-9 shrink-0 items-center justify-center rounded-md bg-gradient-to-br from-[#0b1f48] to-[#1d448f] text-white" aria-hidden="true">📘</span>
                        <div class="min-w-0 flex-1">
                            <h3 class="break-words font-bold leading-snug text-slate-900 dark:text-white">{{ b.title }}</h3>
                            <p v-if="b.author || b.publisher" class="break-words text-sm text-slate-600 dark:text-slate-300">{{ [b.author, b.publisher].filter(Boolean).join(' · ') }}</p>
                        </div>
                        <span v-if="b.subject" class="max-w-[40%] shrink-0 break-words rounded-full bg-[#12306b]/10 px-2.5 py-1 text-xs font-bold text-[#12306b] dark:bg-[#9dbbf5]/15 dark:text-[#9dbbf5]">{{ b.subject }}</span>
                    </li>
                </ul>
            </section>
        </div>
        <div v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <p class="text-4xl" aria-hidden="true">📘</p>
            <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">{{ t(filters.search || filters.class ? 'No book found.' : 'The book list has not been published yet.') }}</p>
        </div>

        <Pager :page="rows" />
    </Frame>
</template>
