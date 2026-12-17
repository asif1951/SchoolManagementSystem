<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref } from 'vue'

const props = defineProps({ job: Object })

const { t, num } = usePublicLang()

const facts = computed(() => [
    ['👥', 'Vacancy', props.job.vacancy ? num(props.job.vacancy) : null],
    ['🕒', 'Job type', t(props.job.job_type)],
    ['💰', 'Salary', props.job.salary],
    ['📍', 'Location', props.job.location],
    ['🧑', 'Gender', t(props.job.gender)],
    ['🎂', 'Age limit', props.job.age_limit],
    ['📈', 'Experience', props.job.experience],
    ['💳', 'Application fee', props.job.fee],
    ['🗣️', 'Interview', props.job.interview],
].filter((f) => f[2]))
const sections = computed(() => [
    ['Education', props.job.education],
    ['Responsibilities', props.job.responsibilities],
    ['Requirements & documents', props.job.requirements],
    ['More about how to apply', props.job.how_to_apply],
].filter((s) => s[1]))

// the subject is in English on purpose: the office reads it in a mail list, whatever language the visitor chose
const subject = computed(() => `Application for ${props.job.title}`)
const mailto = computed(() => `mailto:${props.job.email}?subject=${encodeURIComponent(subject.value)}`)

const copied = ref(false)
let timer = null
const copy = async () => {
    try {
        await navigator.clipboard.writeText(props.job.email)
    } catch {
        const box = document.createElement('textarea')
        box.value = props.job.email
        document.body.appendChild(box)
        box.select()
        document.execCommand('copy')
        box.remove()
    }
    copied.value = true
    clearTimeout(timer)
    timer = setTimeout(() => { copied.value = false }, 2000)
}
onBeforeUnmount(() => clearTimeout(timer))

const card = 'rounded-[14px] border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900'
</script>

<template>
    <Frame :title="job.title" :heading="t('Job Circular')" href="/jobs">
        <Link href="/jobs" class="mb-4 inline-flex items-center gap-1 text-sm font-bold text-[#1d448f] hover:underline dark:text-[#9dbbf5]">← {{ t('All jobs') }}</Link>

        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(320px,400px)]">
            <article class="min-w-0 space-y-5">
                <header class="overflow-hidden rounded-[14px] border-b-[3px] border-[#e8b949] bg-gradient-to-br from-[#0b1f48] to-[#1d448f] p-5 text-white sm:p-7">
                    <p v-if="job.department" class="text-xs font-bold uppercase tracking-wider text-[#e8b949]">{{ job.department }}</p>
                    <h2 class="mt-1 break-words text-2xl font-extrabold sm:text-3xl">{{ job.title }}</h2>
                    <div class="mt-4 flex flex-wrap items-center gap-2 text-xs font-bold">
                        <span class="rounded-full bg-white/15 px-3 py-1.5 ring-1 ring-white/20">📅 {{ t('Last date') }}: {{ job.deadline }}</span>
                        <span class="rounded-full px-3 py-1.5" :class="job.days_left <= 3 ? 'bg-red-600' : 'bg-emerald-600'">{{ job.days_left === 0 ? t('Last day today') : `${num(job.days_left)} ${t(job.days_left === 1 ? 'day left' : 'days left')}` }}</span>
                        <a v-if="job.email" href="#apply" class="rounded-full bg-[#e8b949] px-4 py-1.5 text-[#0b1f48] lg:hidden">{{ t('How to apply') }} ↓</a>
                    </div>
                </header>

                <dl class="grid grid-cols-2 gap-3 md:grid-cols-3">
                    <div v-for="[icon, name, value] in facts" :key="name" :class="[card, 'min-w-0 p-3 sm:p-4']">
                        <dt class="text-[11px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400"><span aria-hidden="true">{{ icon }}</span> {{ t(name) }}</dt>
                        <dd class="mt-1 break-words text-sm font-bold text-[#12306b] dark:text-white">{{ value }}</dd>
                    </div>
                </dl>

                <section v-for="[name, body] in sections" :key="name" :class="[card, 'p-5']">
                    <h3 class="border-l-4 border-[#e8b949] pl-3 text-base font-extrabold text-[#12306b] dark:text-white">{{ t(name) }}</h3>
                    <p class="mt-3 whitespace-pre-line break-words text-sm leading-7 text-slate-600 dark:text-slate-300">{{ body }}</p>
                </section>

                <a v-if="job.file" :href="`/storage/${job.file}`" target="_blank" rel="noopener" :class="[card, 'flex items-center gap-3 p-4 transition hover:border-[#e8b949]']">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-red-600 text-[11px] font-extrabold text-white">{{ /\.pdf$/i.test(job.file) ? 'PDF' : 'IMG' }}</span>
                    <span class="min-w-0"><span class="block text-sm font-bold text-[#12306b] dark:text-white">{{ t('Official circular') }}</span><span class="block text-xs text-slate-500">{{ t('Open the signed circular') }}</span></span>
                    <span class="ml-auto text-[#1d448f] dark:text-[#9dbbf5]" aria-hidden="true">↗</span>
                </a>
            </article>

            <aside id="apply" class="min-w-0 scroll-mt-4 lg:sticky lg:top-4">
                <div :class="[card, 'overflow-hidden']">
                    <header class="border-b-[3px] border-[#e8b949] bg-[#12306b] px-5 py-4 text-white">
                        <h3 class="text-base font-extrabold">✉️ {{ t('How to apply') }}</h3>
                        <p class="mt-0.5 text-xs text-white/75">{{ t('Send your CV by email') }}</p>
                    </header>

                    <div v-if="job.email" class="space-y-4 p-5">
                        <ol class="space-y-3 text-sm text-slate-700 dark:text-slate-300">
                            <li class="flex gap-3"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#e8b949] text-xs font-extrabold text-[#0b1f48]">1</span><span>{{ t('Make your CV as a PDF or Word file. Add your photo and the papers asked for above.') }}</span></li>
                            <li class="flex gap-3"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#e8b949] text-xs font-extrabold text-[#0b1f48]">2</span><span>{{ t('Email it to this address:') }}</span></li>
                        </ol>

                        <div class="rounded-xl bg-[#eef1f8] p-3 dark:bg-slate-800">
                            <p class="select-all break-all text-center text-base font-extrabold text-[#12306b] dark:text-[#e8b949]">{{ job.email }}</p>
                            <button type="button" class="mt-2 flex h-9 w-full items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white text-xs font-bold text-slate-700 transition hover:border-[#e8b949] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200" @click="copy">
                                {{ copied ? `✓ ${t('Copied')}` : `📋 ${t('Copy email address')}` }}
                            </button>
                        </div>

                        <ol start="3" class="text-sm text-slate-700 dark:text-slate-300">
                            <li class="flex gap-3"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#e8b949] text-xs font-extrabold text-[#0b1f48]">3</span><span>{{ t('Write this in the subject:') }} <b class="break-words text-[#12306b] dark:text-white">{{ subject }}</b></span></li>
                        </ol>

                        <a :href="mailto" class="flex h-12 w-full items-center justify-center gap-2 rounded-lg bg-[#12306b] text-sm font-extrabold text-white shadow transition hover:bg-[#1d448f]">✉️ {{ t('Open my email app') }}</a>

                        <p class="rounded-lg bg-amber-50 p-3 text-center text-xs font-semibold text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">📅 {{ t('Send it before') }} {{ job.deadline }}</p>
                    </div>
                    <p v-else class="p-5 text-sm text-slate-600 dark:text-slate-300">{{ t('Please follow “More about how to apply” on this page.') }}</p>
                </div>
            </aside>
        </div>
    </Frame>
</template>
