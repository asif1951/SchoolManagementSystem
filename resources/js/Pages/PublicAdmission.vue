<script setup>
import AdmissionFields from '@/Components/StudentModule/AdmissionFields.vue'
import LanguageSwitch from '@/Components/StudentModule/LanguageSwitch.vue'
import PublicNavbar from '@/Components/PublicNavbar.vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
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

const submit = () => form.post(route('admission.store'), { preserveScroll: true, onSuccess: () => sessionStorage.removeItem('admission_kind') })
const needsVerify = computed(() => kind.value !== 'new' && !props.verified)

const input = 'h-10 w-full rounded-md border border-slate-300 bg-white px-3 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'
const label = 'mb-1 block text-sm font-medium text-slate-700 dark:text-slate-300'
const err = 'mt-1 text-xs text-red-600 dark:text-red-400'
</script>

<template>
    <Head :title="settings.title" />

    <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
        <PublicNavbar />

        <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6">
            <header class="mb-5 flex items-start justify-between gap-3">
                <div>
                    <p v-if="school.name" class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ school.name }}</p>
                    <h1 class="text-2xl font-semibold text-slate-900 dark:text-white">{{ settings.title }}<span v-if="settings.title_bn" class="ml-2 text-lg font-normal text-slate-500">{{ settings.title_bn }}</span></h1>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ t('session') }}: {{ session }}</p>
                    <p v-if="settings.intro" class="mt-2 whitespace-pre-line text-sm text-slate-600 dark:text-slate-400">{{ settings.intro }}</p>
                </div>
                <LanguageSwitch />
            </header>

            <section v-if="done" class="rounded-md border border-l-4 border-slate-200 border-l-green-600 bg-white p-5 dark:border-slate-700 dark:bg-slate-900" role="status">
                <h2 class="text-lg font-semibold">{{ t('form_done_title') }}</h2>
                <p class="mt-1 text-sm">{{ t('form_done_text', { no: done.no }) }}</p>
                <a :href="route('admission.show')" class="mt-3 inline-block text-sm font-medium text-blue-700 hover:underline dark:text-blue-400">{{ t('form_another') }}</a>
            </section>

            <section v-else-if="!kinds.length" class="rounded-md border border-l-4 border-slate-200 border-l-amber-500 bg-white p-5 text-sm dark:border-slate-700 dark:bg-slate-900" role="status">
                {{ t('form_closed') }}
                <a :href="route('admission.print', { kind: 'new' })" target="_blank" rel="noopener" class="mt-3 block font-medium text-blue-700 hover:underline dark:text-blue-400">{{ t('form_print_blank') }}</a>
            </section>

            <template v-else>
                <div v-if="kinds.length > 1" class="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-3" role="tablist">
                    <button v-for="k in kinds" :key="k" type="button" role="tab" :aria-selected="kind === k"
                            class="rounded-md border px-3 py-2 text-left"
                            :class="kind === k ? 'border-blue-600 bg-blue-50 ring-1 ring-blue-600 dark:bg-blue-950/40' : 'border-slate-200 bg-white hover:border-slate-300 dark:border-slate-800 dark:bg-slate-900'"
                            @click="choose(k)">
                        <span class="block text-sm font-semibold">{{ t(`form_kinds.${k}`) }}</span>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">{{ t(`form_kind_${k}_hint`) }}</span>
                    </button>
                </div>

                <!-- an existing student: prove who it is first -->
                <form v-if="needsVerify" class="space-y-4 rounded-md border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900" novalidate @submit.prevent="sendVerify">
                    <div>
                        <h2 class="text-base font-semibold">{{ t('form_verify_title') }}</h2>
                        <p class="text-sm text-slate-500 dark:text-slate-400">{{ t('form_verify_text') }}</p>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div><label :class="label" for="v_code">{{ t('code') }}</label><input id="v_code" v-model="verify.code" type="text" maxlength="40" autocomplete="off" required :class="input" /></div>
                        <div><label :class="label" for="v_mobile">{{ t('mobile') }}</label><input id="v_mobile" v-model="verify.mobile" type="tel" inputmode="tel" maxlength="30" placeholder="01XXXXXXXXX" required :class="input" /></div>
                    </div>
                    <p v-if="verify.errors.code || verify.errors.mobile" :class="err" role="alert">{{ verify.errors.code || verify.errors.mobile }}</p>
                    <button type="submit" :disabled="verify.processing" class="h-10 rounded-md bg-blue-700 px-5 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-50">{{ t('form_verify') }}</button>
                </form>

                <form v-else class="space-y-4 rounded-md border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900" novalidate @submit.prevent="submit">
                    <!-- honeypot: invisible to people, tempting to programs -->
                    <div class="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
                        <label for="website">Website</label>
                        <input id="website" v-model="form.website" type="text" tabindex="-1" autocomplete="off" />
                    </div>

                    <div v-if="verified && kind !== 'new'" class="flex flex-wrap items-center gap-2 rounded-md bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800">
                        <span class="font-semibold">{{ verified.name }}</span><span class="text-xs text-slate-500">{{ verified.code }}</span>
                        <button type="button" class="ml-auto text-xs font-medium text-slate-600 hover:underline dark:text-slate-300" @click="notThis">{{ t('form_not_you') }}</button>
                    </div>

                    <div v-if="kind !== 'update'" class="grid grid-cols-1 gap-3 border-b border-slate-200 pb-4 sm:grid-cols-2 lg:grid-cols-5 dark:border-slate-800">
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
                        <div>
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

                    <p v-if="kind !== 'new'" class="text-xs text-slate-500 dark:text-slate-400">{{ t('form_update_note') }}</p>
                    <AdmissionFields :form="form" :fields="fields" :optional="kind === 'update'" :brn-hint="kind === 'new' ? t('brn_hint') : ''" />

                    <div v-if="kind === 'update'">
                        <label :class="label" for="change_reason">{{ t('change_reason') }}</label>
                        <input id="change_reason" v-model="form.change_reason" type="text" maxlength="500" :class="input" />
                    </div>

                    <p v-if="form.errors.kind || form.errors.code" :class="err" role="alert">{{ form.errors.kind || form.errors.code }}</p>

                    <button type="submit" :disabled="form.processing" class="h-10 rounded-md bg-blue-700 px-5 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-50">{{ t('form_submit') }}</button>
                </form>

                <p class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500 dark:text-slate-400">
                    <span>{{ t('form_office_note') }}</span>
                    <a :href="route('admission.print', { kind })" target="_blank" rel="noopener" class="font-medium text-blue-700 hover:underline dark:text-blue-400">{{ t('form_print_blank') }}</a>
                </p>
            </template>
        </div>
    </div>
</template>
