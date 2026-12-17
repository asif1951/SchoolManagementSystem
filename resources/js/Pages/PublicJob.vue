<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link, useForm } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, ref } from 'vue'

const props = defineProps({ job: Object, done: Object })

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
    ['How to apply', props.job.how_to_apply],
].filter((s) => s[1]))

const form = useForm({ name: '', phone: '', email: '', address: '', education: '', experience: '', message: '', website: '', cv: null, photo: null })
const problems = ref({})
const error = (key) => t(problems.value[key] || form.errors[key] || '')
const failed = ref('')

const preview = ref(null)
const forget = () => { if (preview.value) URL.revokeObjectURL(preview.value); preview.value = null }
onBeforeUnmount(forget)

const pickCv = (event) => {
    const file = event.target.files[0]
    event.target.value = ''
    if (!file) return
    problems.value.cv = !/\.(pdf|docx?|jpe?g|png)$/i.test(file.name) ? 'The CV must be a PDF, Word file or picture.' : file.size > 5 * 1024 * 1024 ? 'The CV may be at most 5 MB.' : ''
    form.clearErrors('cv')
    form.cv = problems.value.cv ? null : file
}
const pickPhoto = (event) => {
    const file = event.target.files[0]
    event.target.value = ''
    if (!file) return
    problems.value.photo = !/^image\/(jpeg|png|webp)$/.test(file.type) ? 'The photo must be a picture.' : file.size > 15 * 1024 * 1024 ? 'The photo may be at most 15 MB.' : ''
    form.clearErrors('photo')
    forget()
    form.photo = problems.value.photo ? null : file
    if (form.photo) preview.value = URL.createObjectURL(file)
}

const send = () => {
    failed.value = ''
    if (!form.cv) { problems.value.cv = 'Attach your CV.'; return }
    form.post(`/jobs/${props.job.id}/apply`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => { form.reset(); forget() },
        onError: () => { failed.value = 'Please check the form.' },
    })
}
const input = 'h-11 w-full rounded-lg border-slate-300 bg-slate-50 text-sm focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950'
const area = 'w-full rounded-lg border-slate-300 bg-slate-50 text-sm focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950'
const caption = 'mb-1 block text-xs font-bold text-slate-700 dark:text-slate-300'
const card = 'rounded-[14px] border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900'
</script>

<template>
    <Frame :title="job.title" :heading="t('Job Circular')" href="/jobs">
        <Link href="/jobs" class="mb-4 inline-flex items-center gap-1 text-sm font-bold text-[#1d448f] hover:underline dark:text-[#9dbbf5]">← {{ t('All jobs') }}</Link>

        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(340px,420px)]">
            <article class="min-w-0 space-y-5">
                <header class="overflow-hidden rounded-[14px] border-b-[3px] border-[#e8b949] bg-gradient-to-br from-[#0b1f48] to-[#1d448f] p-5 text-white sm:p-7">
                    <p v-if="job.department" class="text-xs font-bold uppercase tracking-wider text-[#e8b949]">{{ job.department }}</p>
                    <h2 class="mt-1 break-words text-2xl font-extrabold sm:text-3xl">{{ job.title }}</h2>
                    <div class="mt-4 flex flex-wrap items-center gap-2 text-xs font-bold">
                        <span class="rounded-full bg-white/15 px-3 py-1.5 ring-1 ring-white/20">📅 {{ t('Last date') }}: {{ job.deadline }}</span>
                        <span class="rounded-full px-3 py-1.5" :class="job.days_left <= 3 ? 'bg-red-600' : 'bg-emerald-600'">{{ job.days_left === 0 ? t('Last day today') : `${num(job.days_left)} ${t(job.days_left === 1 ? 'day left' : 'days left')}` }}</span>
                        <a v-if="job.online_apply" href="#apply" class="rounded-full bg-[#e8b949] px-4 py-1.5 text-[#0b1f48] lg:hidden">{{ t('Apply now') }} ↓</a>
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
                <div v-if="done" :class="[card, 'p-7 text-center']" role="status">
                    <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-3xl dark:bg-emerald-500/15">✅</span>
                    <h3 class="mt-4 text-lg font-extrabold text-[#12306b] dark:text-white">{{ t('Your application has been received') }}</h3>
                    <p class="mt-4 text-xs text-slate-500">{{ t('Your application number') }}</p>
                    <p class="mt-1 select-all rounded-lg bg-[#eef1f8] py-2 font-mono text-lg font-bold text-[#12306b] dark:bg-slate-800 dark:text-[#e8b949]">{{ done.no }}</p>
                    <p class="mt-4 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ t('Keep this number. The school will call you if you are shortlisted.') }}</p>
                    <Link href="/jobs" class="mt-5 inline-flex h-11 items-center rounded-lg bg-[#12306b] px-6 text-sm font-bold text-white">{{ t('All jobs') }}</Link>
                </div>

                <form v-else-if="job.online_apply" :class="[card, 'overflow-hidden']" @submit.prevent="send">
                    <header class="border-b-[3px] border-[#e8b949] bg-[#12306b] px-5 py-4 text-white">
                        <h3 class="text-base font-extrabold">{{ t('Apply online') }}</h3>
                        <p class="mt-0.5 text-xs text-white/75">{{ t('Fields marked * are required.') }}</p>
                    </header>
                    <div class="space-y-3 p-5">
                        <p v-if="failed" class="rounded-lg bg-red-50 p-3 text-xs font-semibold text-red-700 dark:bg-red-950/40 dark:text-red-300" role="alert">{{ t(failed) }}</p>
                        <label class="block"><span :class="caption">{{ t('Full name') }} *</span>
                            <input v-model="form.name" type="text" maxlength="255" required autocomplete="name" :class="input">
                            <span v-if="error('name')" class="mt-1 block text-xs text-red-600">{{ error('name') }}</span></label>
                        <label class="block"><span :class="caption">{{ t('Mobile') }} *</span>
                            <input v-model="form.phone" type="tel" maxlength="30" required autocomplete="tel" placeholder="01XXXXXXXXX" :class="input">
                            <span v-if="error('phone')" class="mt-1 block text-xs text-red-600">{{ error('phone') }}</span></label>
                        <label class="block"><span :class="caption">{{ t('Email') }}</span>
                            <input v-model="form.email" type="email" maxlength="255" autocomplete="email" :class="input">
                            <span v-if="error('email')" class="mt-1 block text-xs text-red-600">{{ error('email') }}</span></label>
                        <label class="block"><span :class="caption">{{ t('Address') }}</span>
                            <input v-model="form.address" type="text" maxlength="500" :class="input"></label>
                        <label class="block"><span :class="caption">{{ t('Education') }} *</span>
                            <textarea v-model="form.education" rows="2" maxlength="500" required :placeholder="t('Degree, subject, institution, year')" :class="area" />
                            <span v-if="error('education')" class="mt-1 block text-xs text-red-600">{{ error('education') }}</span></label>
                        <label class="block"><span :class="caption">{{ t('Experience') }}</span>
                            <textarea v-model="form.experience" rows="2" maxlength="500" :placeholder="t('Where you worked, and for how long')" :class="area" /></label>
                        <label class="block"><span :class="caption">{{ t('Message') }}</span>
                            <textarea v-model="form.message" rows="3" maxlength="3000" :placeholder="t('Anything you want to tell us')" :class="area" /></label>

                        <div>
                            <span :class="caption">{{ t('CV') }} *</span>
                            <label class="flex cursor-pointer items-center gap-3 rounded-xl border-2 border-dashed p-3 transition hover:border-[#e8b949]" :class="form.cv ? 'border-emerald-500 bg-emerald-50 dark:bg-emerald-500/10' : 'border-slate-300 dark:border-slate-700'">
                                <span class="text-2xl" aria-hidden="true">📄</span>
                                <span class="min-w-0"><span class="block truncate text-sm font-semibold">{{ form.cv ? form.cv.name : t('Choose your CV') }}</span><span class="block text-[11px] text-slate-500">PDF, DOC, DOCX, JPG, PNG · 5 MB</span></span>
                                <input type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="sr-only" @change="pickCv">
                            </label>
                            <span v-if="error('cv')" class="mt-1 block text-xs text-red-600">{{ error('cv') }}</span>
                        </div>
                        <div>
                            <span :class="caption">{{ t('Your photo (optional)') }}</span>
                            <label class="flex cursor-pointer items-center gap-3 rounded-xl border-2 border-dashed p-3 transition hover:border-[#e8b949]" :class="form.photo ? 'border-emerald-500 bg-emerald-50 dark:bg-emerald-500/10' : 'border-slate-300 dark:border-slate-700'">
                                <img v-if="preview" :src="preview" alt="" class="h-12 w-12 shrink-0 rounded-lg object-cover object-top">
                                <span v-else class="text-2xl" aria-hidden="true">📷</span>
                                <span class="min-w-0 truncate text-sm font-semibold">{{ form.photo ? form.photo.name : t('Choose a photo') }}</span>
                                <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pickPhoto">
                            </label>
                            <span v-if="error('photo')" class="mt-1 block text-xs text-red-600">{{ error('photo') }}</span>
                        </div>

                        <input v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" class="absolute -left-[9999px] h-0 w-0 opacity-0">

                        <button type="submit" :disabled="form.processing" class="flex h-12 w-full items-center justify-center rounded-lg bg-[#12306b] text-sm font-extrabold text-white shadow transition hover:bg-[#1d448f] disabled:opacity-60">
                            {{ form.processing ? (form.progress ? `${t('Sending')}… ${num(form.progress.percentage)}%` : `${t('Sending')}…`) : t('Submit application') }}
                        </button>
                        <p class="text-center text-[11px] text-slate-500">🔒 {{ t('Only the school office can see your CV and details.') }}</p>
                    </div>
                </form>

                <div v-else :class="[card, 'p-6 text-center text-sm text-slate-600 dark:text-slate-300']">
                    <p class="text-3xl" aria-hidden="true">✉️</p>
                    <p class="mt-3">{{ t('Online application is not open for this job. Please follow “How to apply”.') }}</p>
                </div>
            </aside>
        </div>
    </Frame>
</template>
