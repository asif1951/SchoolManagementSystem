<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import AdmissionFields from '@/Components/StudentModule/AdmissionFields.vue'
import { router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref, watchEffect } from 'vue'
import { useT } from '@/composables/useT'

const props = defineProps({
    settings: { type: Object, required: true },
    fields: { type: Array, default: () => [] },
    session: { type: String, default: '' },
    sessions: { type: Array, default: () => [] },
    classes: { type: Array, default: () => [] },
    shifts: { type: Array, default: () => [] },
    mediums: { type: Array, default: () => [] },
    verified: { type: Object, default: null },
    done: { type: Object, default: null },
})

const t = useT()
const page = usePage()
const school = computed(() => page.props.school || {})
const kinds = computed(() => (props.settings.online_enabled ? props.settings.online_kinds : []))
const kind = ref(props.verified ? (sessionStorage.getItem('admission_kind') || 'update') : (kinds.value[0] || 'new'))
if (!kinds.value.includes(kind.value) && kinds.value.length) kind.value = kinds.value[0]

const values = () => Object.fromEntries(props.fields.map((f) => [f.key, props.verified && kind.value !== 'new' ? (props.verified.values?.[f.key] ?? '') : '']))
const form = useForm({
    kind: kind.value, academic_year: props.sessions.includes(props.session) ? props.session : (props.sessions[0] ?? ''),
    medium_id: '', shift_id: '', class_id: '', roll_number: '', change_reason: '', website: '', ...values(),
})

// the class list follows the chosen session, medium and shift, as on the office form
const classList = computed(() => props.classes.filter((c) => c.session === form.academic_year
    && (!form.medium_id || String(c.medium_id) === form.medium_id) && (!form.shift_id || String(c.shift_id) === form.shift_id)))

watchEffect(() => {
    if (!form.medium_id && props.mediums.length === 1) form.medium_id = String(props.mediums[0].id)
    if (!form.shift_id && props.shifts.length === 1) form.shift_id = String(props.shifts[0].id)
    if (form.class_id && !classList.value.some((c) => String(c.id) === form.class_id)) form.class_id = ''
})

const choose = (k) => {
    kind.value = k
    form.kind = k
    form.clearErrors()
    Object.assign(form, values())
}

const verify = useForm({ code: '', mobile: '' })
const sendVerify = () => {
    sessionStorage.setItem('admission_kind', kind.value)
    verify.post(route('admission.verify'), { preserveScroll: true })
}
const notThis = () => router.post(route('admission.forget'), {}, { preserveScroll: true })

const submit = () => form.post(route('admission.store'), {
    preserveScroll: true,
    onSuccess: () => sessionStorage.removeItem('admission_kind'),
    onError: () => document.getElementById('form-errors')?.scrollIntoView({ behavior: 'smooth', block: 'center' }),
})
const needsVerify = computed(() => kind.value !== 'new' && !props.verified)

const title = computed(() => (page.props.locale === 'bn' && props.settings.title_bn) || props.settings.title)
const icons = { new: '🎓', update: '✏️', readmit: '🔁' }

const input = 'h-11 w-full rounded-lg border border-slate-300 bg-slate-50 px-3 text-sm text-slate-900 focus:border-[#12306b] focus:outline-none focus:ring-2 focus:ring-[#12306b]/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100'
const label = 'mb-1 block text-xs font-bold text-slate-700 dark:text-slate-300'
const err = 'mt-1 text-xs text-red-600 dark:text-red-400'
const card = 'overflow-hidden rounded-[14px] border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900'
const bar = 'flex items-center gap-2 border-b-[3px] border-[#e8b949] bg-[#12306b] px-5 py-3 text-sm font-extrabold text-white'
const submitButton = 'inline-flex h-12 w-full items-center justify-center rounded-lg bg-[#12306b] px-8 text-sm font-extrabold text-white shadow transition hover:bg-[#1d448f] disabled:opacity-60 sm:w-auto'
</script>

<template>
    <Frame :title="settings.title" :heading="title" href="/admission">
        <div class="mx-auto max-w-6xl">
            <section class="mb-5 overflow-hidden rounded-[14px] border-b-[3px] border-[#e8b949] bg-gradient-to-br from-[#0b1f48] to-[#1d448f] p-5 text-white sm:p-7">
                <p v-if="school.name" class="text-xs font-bold uppercase tracking-wider text-[#e8b949]">{{ school.name }}</p>
                <div class="mt-1 flex flex-wrap items-end justify-between gap-3">
                    <h2 class="text-2xl font-extrabold sm:text-3xl">{{ title }}<span v-if="settings.title_bn && page.props.locale !== 'bn'" class="ml-2 block text-base font-semibold text-white/75 sm:inline sm:text-lg">{{ settings.title_bn }}</span></h2>
                    <span class="rounded-full bg-white/15 px-4 py-1.5 text-xs font-bold ring-1 ring-white/25">📅 {{ t('form_session_label') }}: {{ session }}</span>
                </div>
                <p v-if="settings.intro" class="mt-3 max-w-3xl whitespace-pre-line text-sm leading-6 text-white/85">{{ settings.intro }}</p>
            </section>

            <section v-if="done" :class="[card, 'mx-auto max-w-xl p-8 text-center']" role="status">
                <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-3xl dark:bg-emerald-500/15">✅</span>
                <h2 class="mt-4 text-xl font-extrabold text-[#12306b] dark:text-white">{{ t('form_done_title') }}</h2>
                <p class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ t('form_done_text', { no: done.no }) }}</p>
                <p class="mx-auto mt-4 w-fit select-all rounded-lg bg-[#eef1f8] px-6 py-2 font-mono text-lg font-bold text-[#12306b] dark:bg-slate-800 dark:text-[#e8b949]">{{ done.no }}</p>
                <a :href="route('admission.show')" class="mt-6 inline-flex h-11 items-center rounded-lg bg-[#12306b] px-6 text-sm font-bold text-white hover:bg-[#1d448f]">{{ t('form_another') }}</a>
            </section>

            <section v-else-if="!kinds.length" :class="[card, 'mx-auto max-w-xl p-8 text-center']" role="status">
                <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-amber-100 text-3xl dark:bg-amber-500/15">🔒</span>
                <p class="mt-4 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ t('form_closed') }}</p>
                <a :href="route('admission.print', { kind: 'new' })" target="_blank" rel="noopener" class="mt-5 inline-flex h-11 items-center rounded-lg bg-[#12306b] px-6 text-sm font-bold text-white hover:bg-[#1d448f]">🖨️ {{ t('form_print_blank') }}</a>
            </section>

            <div v-else class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
                <div class="min-w-0 space-y-4">
                    <div v-if="kinds.length > 1" class="grid grid-cols-1 gap-3 sm:grid-cols-3" role="tablist">
                        <button v-for="k in kinds" :key="k" type="button" role="tab" :aria-selected="kind === k"
                                class="flex items-start gap-3 rounded-[14px] border-2 p-4 text-left transition"
                                :class="kind === k ? 'border-[#e8b949] bg-[#12306b] text-white shadow-lg' : 'border-slate-200 bg-white hover:border-[#e8b949] dark:border-slate-800 dark:bg-slate-900'"
                                @click="choose(k)">
                            <span class="text-2xl" aria-hidden="true">{{ icons[k] }}</span>
                            <span class="min-w-0">
                                <span class="block text-sm font-extrabold">{{ t(`form_kinds.${k}`) }}</span>
                                <span class="mt-0.5 block text-xs leading-5" :class="kind === k ? 'text-white/80' : 'text-slate-500 dark:text-slate-400'">{{ t(`form_kind_${k}_hint`) }}</span>
                            </span>
                        </button>
                    </div>

                    <!-- an existing student: prove who it is first -->
                    <form v-if="needsVerify" :class="card" novalidate @submit.prevent="sendVerify">
                        <h3 :class="bar">🔐 {{ t('form_verify_title') }}</h3>
                        <div class="space-y-4 p-5">
                            <p class="text-sm text-slate-600 dark:text-slate-400">{{ t('form_verify_text') }}</p>
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div><label :class="label" for="v_code">{{ t('code') }}</label><input id="v_code" v-model="verify.code" type="text" maxlength="40" autocomplete="off" required :class="input" /></div>
                                <div><label :class="label" for="v_mobile">{{ t('mobile') }}</label><input id="v_mobile" v-model="verify.mobile" type="tel" inputmode="tel" maxlength="30" placeholder="01XXXXXXXXX" required :class="input" /></div>
                            </div>
                            <p v-if="verify.errors.code || verify.errors.mobile" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300" role="alert">{{ verify.errors.code || verify.errors.mobile }}</p>
                            <button type="submit" :disabled="verify.processing" :class="submitButton">{{ t('form_verify') }} →</button>
                        </div>
                    </form>

                    <form v-else :class="card" novalidate @submit.prevent="submit">
                        <!-- honeypot: invisible to people, tempting to programs -->
                        <div class="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
                            <label for="website">Website</label>
                            <input id="website" v-model="form.website" type="text" tabindex="-1" autocomplete="off" />
                        </div>

                        <div v-if="verified && kind !== 'new'" class="flex flex-wrap items-center gap-2 border-b border-slate-200 bg-[#eef1f8] px-5 py-3 text-sm dark:border-slate-800 dark:bg-slate-800">
                            <span aria-hidden="true">👤</span><span class="font-extrabold text-[#12306b] dark:text-white">{{ verified.name }}</span><span class="text-xs text-slate-500 dark:text-slate-400">{{ verified.code }}</span>
                            <button type="button" class="ml-auto text-xs font-bold text-[#1d448f] hover:underline dark:text-[#9dbbf5]" @click="notThis">{{ t('form_not_you') }}</button>
                        </div>

                        <template v-if="kind !== 'update'">
                            <h3 :class="bar">🏫 {{ t('form_section_class') }}</h3>
                            <div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
                                <div>
                                    <label :class="label" for="academic_year">{{ t('session') }}</label>
                                    <select id="academic_year" v-model="form.academic_year" :class="input">
                                        <option v-for="s in sessions" :key="s" :value="s">{{ s }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label :class="label" for="medium_id">{{ t('medium') }}</label>
                                    <select id="medium_id" v-model="form.medium_id" :class="input">
                                        <option value="">{{ t('select') }}</option>
                                        <option v-for="m in mediums" :key="m.id" :value="String(m.id)">{{ m.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label :class="label" for="shift_id">{{ t('shift') }}</label>
                                    <select id="shift_id" v-model="form.shift_id" :class="input">
                                        <option value="">{{ t('select') }}</option>
                                        <option v-for="s in shifts" :key="s.id" :value="String(s.id)">{{ s.name }}</option>
                                    </select>
                                </div>
                                <div class="lg:col-span-2">
                                    <label :class="label" for="class_id">{{ kind === 'readmit' ? t('form_new_class') : t('class_section') }} <span class="text-red-600">*</span></label>
                                    <select id="class_id" v-model="form.class_id" :class="input" required>
                                        <option value="">{{ t('select') }}</option>
                                        <option v-for="c in classList" :key="c.id" :value="String(c.id)">{{ c.label }}</option>
                                    </select>
                                    <p v-if="form.errors.class_id || form.errors.class_name" :class="err" role="alert">{{ form.errors.class_id || form.errors.class_name }}</p>
                                    <p v-else-if="classes.length && !classList.length" class="mt-1 text-xs text-amber-700 dark:text-amber-400">{{ t('form_no_class_online') }}</p>
                                </div>
                                <div>
                                    <label :class="label" for="roll_number">{{ t('roll') }}</label>
                                    <input id="roll_number" v-model="form.roll_number" type="text" inputmode="numeric" maxlength="50" :class="input" />
                                    <p v-if="form.errors.roll_number" :class="err" role="alert">{{ form.errors.roll_number }}</p>
                                </div>
                            </div>
                        </template>

                        <h3 :class="bar">🧒 {{ t('form_section_student') }}</h3>
                        <div class="space-y-4 p-5">
                            <p v-if="form.hasErrors" id="form-errors" class="rounded-lg bg-red-50 p-3 text-sm font-semibold text-red-700 dark:bg-red-950/40 dark:text-red-300" role="alert">⚠️ {{ t('form_fix_errors') }}</p>
                            <p v-if="kind !== 'new'" class="rounded-lg bg-amber-50 p-3 text-xs leading-5 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">{{ t('form_update_note') }}</p>
                            <AdmissionFields :form="form" :fields="fields" :optional="kind === 'update'" :brn-hint="kind === 'new' ? t('brn_hint') : ''" />

                            <div v-if="kind === 'update'">
                                <label :class="label" for="change_reason">{{ t('change_reason') }}</label>
                                <input id="change_reason" v-model="form.change_reason" type="text" maxlength="500" :class="input" />
                            </div>

                            <p v-if="form.errors.kind || form.errors.code" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300" role="alert">{{ form.errors.kind || form.errors.code }}</p>
                        </div>

                        <footer class="border-t border-slate-200 bg-slate-50 px-5 py-4 dark:border-slate-800 dark:bg-slate-950/40">
                            <button type="submit" :disabled="form.processing" :class="submitButton">{{ form.processing ? '…' : t('form_submit') }}<span v-if="!form.processing" class="ml-2" aria-hidden="true">→</span></button>
                        </footer>
                    </form>
                </div>

                <aside class="space-y-4 lg:sticky lg:top-4">
                    <section :class="card">
                        <h3 :class="bar">💡 {{ t('form_help_title') }}</h3>
                        <ul class="space-y-3 p-5 text-sm text-slate-600 dark:text-slate-300">
                            <li v-for="n in 3" :key="n" class="flex gap-3"><span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-[#e8b949] text-[11px] font-extrabold text-[#0b1f48]">{{ n }}</span><span>{{ t(`form_help_${n}`) }}</span></li>
                        </ul>
                    </section>
                    <section :class="[card, 'p-5']">
                        <p class="text-sm text-slate-600 dark:text-slate-300">{{ t('form_print_hint') }}</p>
                        <a :href="route('admission.print', { kind })" target="_blank" rel="noopener" class="mt-3 inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg border-2 border-[#12306b] text-sm font-bold text-[#12306b] transition hover:bg-[#12306b] hover:text-white dark:border-[#9dbbf5] dark:text-[#9dbbf5] dark:hover:bg-[#9dbbf5] dark:hover:text-slate-900">🖨️ {{ t('form_print_blank') }}</a>
                        <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">{{ t('form_office_note') }}</p>
                    </section>
                </aside>
            </div>
        </div>
    </Frame>
</template>
