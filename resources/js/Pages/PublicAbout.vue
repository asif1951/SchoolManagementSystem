<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { points } from '@/lib/points'
import { Link, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({
    about: { type: Object, default: null },
    sections: { type: Object, default: () => ({ data: [], from: 1 }) },
    teachers: { type: Array, default: () => [] },
    stats: { type: Object, default: () => ({}) },
})

const page = usePage()
const school = computed(() => page.props.school ?? {})
const { t, num } = usePublicLang()

const title = computed(() => props.about?.title || school.value.name || t('Our Story'))
const description = computed(() => props.about?.description || school.value.short_description || t('Our school is committed to providing a safe, supportive and inspiring learning environment where every student can grow, learn and achieve their dreams.'))
const mission = computed(() => points(props.about?.mission))
const values = computed(() => points(props.about?.core_values))

const figures = computed(() => [
    { icon: '🎓', label: 'Total Students', value: props.stats.students ?? 0, suffix: '+' },
    { icon: '👩‍🏫', label: 'Total Teachers', value: props.stats.teachers ?? 0, suffix: '+' },
    { icon: '🏫', label: 'Classes', value: props.stats.classes ?? 0, suffix: '' },
    { icon: '🏆', label: 'Years of Excellence', value: props.stats.yearsOfExcellence ?? 0, suffix: '+' },
])

// the photo changes side from one section to the next, also across pages
const flipped = (i) => ((props.sections.from ?? 1) - 1 + i) % 2 === 1

const box = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900'
const heading = 'flex items-center gap-3 text-xl font-extrabold text-[#12306b] sm:text-2xl dark:text-white'
const sign = 'flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-[#12306b] text-xl ring-2 ring-[#e8b949]'
const text = 'whitespace-pre-line break-words text-[15px] leading-7 text-slate-600 sm:text-base sm:leading-8 dark:text-slate-300'
const gold = 'inline-flex h-11 items-center justify-center rounded-full bg-[#e8b949] px-6 text-sm font-bold text-[#0b1f48] shadow transition hover:brightness-105 active:scale-95'
</script>

<template>
    <Frame :title="t('About Us')" :heading="t('About Us')" href="/about">
        <div class="space-y-5 sm:space-y-7">
            <section :class="box" class="p-4 sm:p-7">
                <div class="grid items-center gap-6 lg:gap-10" :class="about?.image ? 'lg:grid-cols-2' : ''">
                    <div v-if="about?.image" class="relative">
                        <img :src="`/storage/${about.image}`" :alt="title" decoding="async" fetchpriority="high" class="aspect-[4/3] w-full rounded-xl object-cover shadow-md ring-1 ring-[#e8b949]">
                        <div v-if="stats.yearsOfExcellence" class="absolute bottom-3 right-3 rounded-xl border-t-[3px] border-[#e8b949] bg-[#12306b] px-4 py-3 text-center text-white shadow-lg">
                            <p class="text-2xl font-extrabold leading-none text-[#e8b949] sm:text-3xl">{{ num(stats.yearsOfExcellence) }}+</p>
                            <p class="mt-1 text-[11px] font-semibold text-white/85">{{ t('Years of Excellence') }}</p>
                        </div>
                    </div>

                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#92700f] dark:text-[#e8b949]">{{ t('About Our School') }}</p>
                        <h2 class="mt-2 break-words text-2xl font-extrabold leading-tight text-[#12306b] sm:text-3xl lg:text-4xl dark:text-white">{{ title }}</h2>
                        <p v-if="about?.subtitle" class="mt-2 break-words text-base font-semibold text-[#1d448f] sm:text-lg dark:text-[#9dbbf5]">{{ about.subtitle }}</p>
                        <span class="mt-4 block h-1 w-14 rounded-full bg-[#e8b949]" aria-hidden="true" />
                        <p class="mt-4" :class="text">{{ description }}</p>
                        <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                            <Link href="/contact" :class="gold">{{ t('Contact Us') }}</Link>
                            <Link href="/teachers" class="inline-flex h-11 items-center justify-center rounded-full border border-[#12306b] px-6 text-sm font-bold text-[#12306b] transition hover:bg-[#12306b] hover:text-white dark:border-slate-600 dark:text-slate-200">{{ t('Meet Our Teachers') }}</Link>
                        </div>
                    </div>
                </div>
            </section>

            <section class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                <div v-for="f in figures" :key="f.label" class="rounded-xl border-t-[3px] border-[#e8b949] bg-gradient-to-br from-[#0b1f48] to-[#1d448f] px-3 py-5 text-center text-white shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-lg">
                    <span class="text-2xl" aria-hidden="true">{{ f.icon }}</span>
                    <p class="mt-2 text-2xl font-extrabold leading-none tabular-nums text-[#e8b949] sm:text-3xl">{{ num(f.value) }}{{ f.suffix }}</p>
                    <p class="mt-2 text-xs font-semibold text-white/85 sm:text-sm">{{ t(f.label) }}</p>
                </div>
            </section>

            <section v-if="about?.history" :class="box" class="p-4 sm:p-7">
                <h2 :class="heading"><span :class="sign" aria-hidden="true">📜</span>{{ t('School History') }}</h2>
                <p class="mt-4" :class="text">{{ about.history }}</p>
            </section>

            <div v-if="mission.length || about?.vision || values.length" class="grid gap-4 sm:gap-5 lg:auto-cols-fr lg:grid-flow-col">
                <section v-if="mission.length" :class="box" class="min-w-0 p-4 sm:p-6">
                    <h2 :class="heading"><span :class="sign" aria-hidden="true">🎯</span>{{ t('Our Mission') }}</h2>
                    <p v-if="mission.length === 1" class="mt-4" :class="text">{{ mission[0] }}</p>
                    <ul v-else class="mt-4 space-y-2.5">
                        <li v-for="(point, i) in mission" :key="i" class="flex gap-3 text-sm leading-6 text-slate-700 sm:text-[15px] dark:text-slate-300">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#e8b949] text-xs font-extrabold text-[#0b1f48]" aria-hidden="true">{{ num(i + 1) }}</span>
                            <span class="min-w-0 break-words">{{ point }}</span>
                        </li>
                    </ul>
                </section>

                <section v-if="about?.vision" :class="box" class="min-w-0 p-4 sm:p-6">
                    <h2 :class="heading"><span :class="sign" aria-hidden="true">👁</span>{{ t('Our Vision') }}</h2>
                    <p class="mt-4" :class="text">{{ about.vision }}</p>
                </section>

                <section v-if="values.length" :class="box" class="min-w-0 p-4 sm:p-6">
                    <h2 :class="heading"><span :class="sign" aria-hidden="true">💎</span>{{ t('Our Values') }}</h2>
                    <p v-if="values.length === 1" class="mt-4" :class="text">{{ values[0] }}</p>
                    <ul v-else class="mt-4 space-y-2.5">
                        <li v-for="(value, i) in values" :key="i" class="break-words rounded-lg border-l-4 border-[#e8b949] bg-[#eef1f8] px-3 py-2 text-sm font-semibold text-[#12306b] dark:bg-slate-800/60 dark:text-slate-200">{{ value }}</li>
                    </ul>
                </section>
            </div>

            <template v-if="sections.data.length">
                <div class="pt-2 text-center">
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#92700f] dark:text-[#e8b949]">{{ t('Get to know our school') }}</p>
                    <h2 class="mt-2 text-2xl font-extrabold text-[#12306b] sm:text-3xl dark:text-white">{{ t('More About Us') }}</h2>
                    <span class="mx-auto mt-3 block h-1 w-14 rounded-full bg-[#e8b949]" aria-hidden="true" />
                </div>

                <article v-for="(s, i) in sections.data" :key="s.id" :class="[box, s.photo ? 'lg:grid-cols-2' : '']" class="grid items-center gap-5 p-4 sm:p-6 lg:gap-9">
                    <img v-if="s.photo" :src="`/storage/${s.photo}`" :alt="s.title" loading="lazy" decoding="async" class="aspect-[16/10] w-full rounded-xl object-cover shadow-md" :class="flipped(i) ? 'lg:order-2' : ''">
                    <div class="min-w-0">
                        <h3 class="break-words text-xl font-extrabold text-[#12306b] sm:text-2xl dark:text-white">{{ s.title }}</h3>
                        <span class="mt-3 block h-1 w-12 rounded-full bg-[#e8b949]" aria-hidden="true" />
                        <p v-if="s.body" class="mt-4" :class="text">{{ s.body }}</p>
                    </div>
                </article>

                <Pager v-if="sections.last_page > 1" :page="sections" />
            </template>

            <section v-if="teachers.length" :class="box" class="p-4 sm:p-7">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 :class="heading"><span :class="sign" aria-hidden="true">👩‍🏫</span>{{ t('Our Teachers') }}</h2>
                    <Link href="/teachers" :class="gold">{{ t('View All Teachers') }}</Link>
                </div>
                <div class="mt-5 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    <Link v-for="person in teachers" :key="person.id" :href="`/teachers/${person.id}`" class="group flex min-w-0 flex-col overflow-hidden rounded-xl border border-slate-200 bg-white text-center transition duration-300 hover:-translate-y-1 hover:border-[#e8b949] hover:shadow-lg dark:border-slate-800 dark:bg-slate-900">
                        <span class="block aspect-square w-full overflow-hidden bg-[#12306b]">
                            <img v-if="person.photo" :src="`/storage/${person.photo}`" :alt="person.name" loading="lazy" decoding="async" class="h-full w-full object-cover object-top transition duration-500 group-hover:scale-105">
                            <span v-else class="flex h-full w-full items-center justify-center text-5xl font-extrabold text-[#e8b949]" aria-hidden="true">{{ person.name?.charAt(0) }}</span>
                        </span>
                        <span class="block p-3">
                            <span class="block truncate text-sm font-bold text-[#12306b] dark:text-white">{{ person.name }}</span>
                            <span class="mt-0.5 block truncate text-xs font-semibold text-[#92700f] dark:text-[#e8b949]">{{ person.designation || t('Teacher') }}</span>
                        </span>
                    </Link>
                </div>
            </section>

            <section class="rounded-xl border-t-[3px] border-[#e8b949] bg-gradient-to-r from-[#0b1f48] to-[#1d448f] px-5 py-9 text-center text-white sm:py-12">
                <h2 class="text-xl font-extrabold sm:text-3xl">{{ t('Want your child to learn with us?') }}</h2>
                <p class="mx-auto mt-3 max-w-xl text-sm text-white/80 sm:text-base">{{ t('Visit our campus, meet our teachers and see how we help every child grow.') }}</p>
                <Link href="/contact" class="mt-6" :class="gold">{{ t('Contact Us') }}</Link>
            </section>
        </div>
    </Frame>
</template>
