<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import PaperButtons from '@/Components/Website/PaperButtons.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { router, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({ filters: Object, years: Array, classes: Array, subjects: Array, chapters: Array })

const { t, num } = usePublicLang()
// the server answers with what it could show, so the controls always follow its answer
const go = (change) => router.get(route('syllabus'), { ...props.filters, ...change }, { preserveState: true, preserveScroll: true, replace: true })
const control = 'h-10 w-full rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950'

const page = usePage()
const subject = computed(() => props.subjects.find((s) => s.id === props.filters.subject)?.name ?? '')
const make = (paper) => paper.tableSheet({
    school: page.props.school, title: `${t('Syllabus')} ${num(props.filters.year)}`, sub: [props.classes.find((c) => c.key === props.filters.class)?.name, subject.value].filter(Boolean).join(' · '),
    columns: [{ title: '#', width: 1, center: true }, { title: t('Chapter'), width: 14, bold: true }],
    rows: props.chapters.map((c, i) => [num(i + 1), [c.name, ...c.topics.map((topic) => `•  ${topic}`)]]),
})
</script>

<template>
    <Frame :title="t('Syllabus')" :heading="t('Syllabus')" href="/syllabus">
        <template v-if="chapters.length">
            <section class="mb-5 space-y-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 dark:border-slate-800 dark:bg-slate-900">
                <div class="grid grid-cols-2 gap-3 md:max-w-xl">
                    <select :value="filters.class" :aria-label="t('Class')" :class="control" @change="go({ class: $event.target.value })"><option v-for="c in classes" :key="c.key" :value="c.key">{{ c.name }}</option></select>
                    <select :value="filters.year" :aria-label="t('Session')" :class="control" @change="go({ year: $event.target.value })"><option v-for="y in years" :key="y" :value="y">{{ num(y) }}</option></select>
                </div>
                <div class="flex gap-2 overflow-x-auto pb-1 lg:flex-wrap lg:pb-0" role="group" :aria-label="t('Subject')">
                    <button v-for="s in subjects" :key="s.id" type="button" :aria-pressed="filters.subject === s.id" class="shrink-0 rounded-full border px-4 py-2 text-sm font-semibold transition" :class="filters.subject === s.id ? 'border-[#12306b] bg-[#12306b] text-white shadow' : 'border-slate-200 text-slate-600 hover:border-[#e8b949] dark:border-slate-700 dark:text-slate-300'" @click="go({ subject: s.id })">
                        {{ s.name }} <span class="ml-1 text-xs opacity-70">{{ num(s.total) }}</span>
                    </button>
                </div>
            </section>

            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600 dark:text-slate-300">{{ num(chapters.length) }} {{ t(chapters.length === 1 ? 'chapter' : 'chapters') }}</p>
                <PaperButtons :make="make" :name="`syllabus-${filters.class}-${subject}-${filters.year}`" class="w-full sm:w-auto" />
            </div>
            <ol class="grid items-start gap-3 lg:grid-cols-2">
                <li v-for="(c, i) in chapters" :key="c.id" class="flex gap-3 rounded-[14px] border border-slate-200 bg-white p-4 shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-[#12306b] text-sm font-bold text-white">{{ num(i + 1) }}</span>
                    <div class="min-w-0 flex-1 pt-1.5">
                        <h2 class="break-words font-bold leading-snug text-slate-900 dark:text-white">{{ c.name }}</h2>
                        <ul v-if="c.topics.length" class="mt-2 list-disc space-y-1 pl-5 text-sm text-slate-600 marker:text-[#e8b949] dark:text-slate-300"><li v-for="(topic, n) in c.topics" :key="n" class="break-words">{{ topic }}</li></ul>
                    </div>
                </li>
            </ol>
        </template>
        <div v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <p class="text-4xl" aria-hidden="true">📚</p>
            <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">{{ t('No syllabus has been added yet.') }}</p>
        </div>
    </Frame>
</template>
