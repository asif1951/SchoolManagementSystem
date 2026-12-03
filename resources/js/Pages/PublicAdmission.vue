<script setup>
import AdmissionFields from '@/Components/StudentModule/AdmissionFields.vue'
import LanguageSwitch from '@/Components/StudentModule/LanguageSwitch.vue'
import PublicNavbar from '@/Components/PublicNavbar.vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useT } from '@/composables/useT'

const props = defineProps({
    settings: { type: Object, required: true },
    fields: { type: Array, default: () => [] },
    session: { type: String, default: '' },
    classNames: { type: Array, default: () => [] },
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
const form = useForm({ kind: kind.value, class_name: '', website: '', ...values() })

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

        <div class="mx-auto max-w-2xl px-4 py-8 sm:px-6">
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

                    <div v-if="kind !== 'update'">
                        <label :class="label" for="class_name">{{ kind === 'readmit' ? t('form_new_class') : t('apply_class') }} <span class="text-red-600">*</span></label>
                        <select id="class_name" v-model="form.class_name" :class="input" required>
                            <option value="">{{ t('select') }}</option>
                            <option v-for="c in classNames" :key="c" :value="c">{{ c }}</option>
                        </select>
                        <p v-if="form.errors.class_name" :class="err" role="alert">{{ form.errors.class_name }}</p>
                    </div>

                    <p v-if="kind !== 'new'" class="text-xs text-slate-500 dark:text-slate-400">{{ t('form_update_note') }}</p>
                    <AdmissionFields :form="form" :fields="fields" :optional="kind === 'update'" :brn-hint="kind === 'new' ? t('brn_hint') : ''" />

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
