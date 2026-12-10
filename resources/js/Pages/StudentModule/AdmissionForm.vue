<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import AdmissionFields from '@/Components/StudentModule/AdmissionFields.vue'
import DuplicatePanel from '@/Components/StudentModule/DuplicatePanel.vue'
import LanguageSwitch from '@/Components/StudentModule/LanguageSwitch.vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref, watch, watchEffect } from 'vue'
import { useT } from '@/composables/useT'

const props = defineProps({
    kind: { type: String, default: 'new' },
    settings: { type: Object, required: true },
    fields: { type: Array, default: () => [] },
    sessions: { type: Array, default: () => [] },
    session: { type: String, default: '' },
    classes: { type: Array, default: () => [] },
    shifts: { type: Array, default: () => [] },
    mediums: { type: Array, default: () => [] },
    student: { type: Object, default: null },
    saved: { type: Object, default: null },
    duplicate: { type: Object, default: null },
    landing: { type: String, default: '' },
    can: { type: Object, default: () => ({}) },
})

const t = useT()
const page = usePage()
const flash = computed(() => page.props.flash || {})
const kinds = ['new', 'update', 'readmit']

const blank = () => Object.fromEntries(props.fields.map((f) => [f.key, '']))
const startValues = () => {
    const v = blank()
    if (props.student) {
        for (const k of Object.keys(v)) v[k] = props.student.values?.[k] ?? ''
    }
    return v
}

const form = useForm({
    kind: props.kind, ...startValues(), profile_id: props.student?.id ?? '',
    medium_id: '', shift_id: '', class_id: '', roll_number: '', change_reason: '', override_reason: '',
})

// the class list follows the chosen medium and shift
const classList = computed(() => props.classes.filter((c) =>
    (!form.medium_id || String(c.medium_id) === form.medium_id) && (!form.shift_id || String(c.shift_id) === form.shift_id)))

watchEffect(() => {
    // with only one to choose from, it is already chosen
    if (!form.medium_id && props.mediums.length === 1) form.medium_id = String(props.mediums[0].id)
    if (!form.shift_id && props.shifts.length === 1) form.shift_id = String(props.shifts[0].id)
    if (form.class_id && !classList.value.some((c) => String(c.id) === form.class_id)) form.class_id = ''
})

const go = (params) => router.get(route('sm.admission-form.show'), params, { preserveScroll: true })
const setKind = (k) => k !== props.kind && go({ kind: k })
const changeSession = (e) => router.get(route('sm.admission-form.show'), { kind: props.kind, session: e.target.value, profile: props.student?.id }, { preserveState: true, preserveScroll: true, replace: true, only: ['classes', 'session'] })

const send = () => form.post(route('sm.admission-form.store'), {
    preserveScroll: true,
    onSuccess: () => { if (props.kind === 'new') form.reset() },
})

// the "which student?" search: a few indexed lookups as the user types
const q = ref('')
const found = ref([])
const searching = ref(false)
let timer = null
watch(q, (v) => {
    clearTimeout(timer)
    if (v.trim().length < 2) { found.value = []; return }
    timer = setTimeout(async () => {
        searching.value = true
        try {
            const { data } = await window.axios.get(route('sm.admission-form.find'), { params: { q: v.trim() } })
            found.value = data
        } finally {
            searching.value = false
        }
    }, 300)
})
const pick = (s) => go({ kind: props.kind, profile: s.id })

const needsStudent = computed(() => props.kind !== 'new' && !props.student)
const allowed = computed(() => props.can[props.kind])
const printBlank = computed(() => route('sm.admission-form.print', { kind: props.kind }))
const printFilled = computed(() => {
    const id = props.student?.id ?? props.saved?.profile_id
    return id ? route('sm.admission-form.print', { kind: props.saved?.kind ?? props.kind, profile: id }) : null
})

const copied = ref(false)
const copy = async () => {
    try { await navigator.clipboard.writeText(props.landing); copied.value = true; setTimeout(() => (copied.value = false), 2000) } catch { /* the link is shown anyway */ }
}

// settings
const showSettings = ref(false)
const sf = useForm({
    title: props.settings.title, title_bn: props.settings.title_bn ?? '', intro: props.settings.intro ?? '',
    fields: JSON.parse(JSON.stringify(Object.fromEntries(Object.entries(props.settings.fields).map(([k, f]) => [k, { show: f.show, required: f.required }])))),
    online_enabled: props.settings.online_enabled, online_kinds: [...props.settings.online_kinds],
})
const saveSettings = () => sf.put(route('sm.admission-form.settings'), { preserveScroll: true, onSuccess: () => (showSettings.value = false) })

const input = 'h-10 w-full rounded-md border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'
const label = 'mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400'
const btn = 'inline-flex h-9 items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800'
</script>

<template>
    <Head :title="t('form_title')" />

    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="mx-auto max-w-[1500px] px-3 py-5 sm:px-6 lg:px-8 lg:py-7">
                <nav class="mb-2 text-xs text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
                    {{ t('module') }} / <span class="font-medium text-slate-700 dark:text-slate-200">{{ t('form_title') }}</span>
                </nav>

                <header class="mb-4 flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                    <div>
                        <h1 class="text-xl font-semibold text-slate-900 dark:text-white">{{ settings.title }}<span v-if="settings.title_bn" class="ml-2 font-normal text-slate-500">{{ settings.title_bn }}</span></h1>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a :href="printBlank" target="_blank" rel="noopener" :class="btn">{{ t('form_print_blank') }}</a>
                        <button v-if="can.settings" type="button" :class="btn" :aria-expanded="showSettings" @click="showSettings = !showSettings">{{ t('form_settings') }}</button>
                        <LanguageSwitch />
                    </div>
                </header>

                <!-- the landing page link, for the notice board or an SMS -->
                <div class="mb-4 flex flex-wrap items-center gap-2 rounded-md border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-800 dark:bg-slate-900">
                    <span class="font-medium">{{ t('form_landing') }}:</span>
                    <a :href="landing" target="_blank" rel="noopener" class="truncate text-blue-700 hover:underline dark:text-blue-400">{{ landing }}</a>
                    <button type="button" class="ml-auto text-xs font-medium text-slate-600 hover:underline dark:text-slate-300" @click="copy">{{ copied ? t('form_copied') : t('form_copy_link') }}</button>
                    <span v-if="!settings.online_enabled" class="w-full text-xs text-amber-700 dark:text-amber-400">{{ t('form_closed') }}</span>
                </div>

                <!-- settings: which fields, the online switch -->
                <form v-if="showSettings && can.settings" class="mb-5 rounded-md border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900" @submit.prevent="saveSettings">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div><label :class="label" for="s_title">{{ t('form_heading') }}</label><input id="s_title" v-model="sf.title" maxlength="150" required :class="input" /><p v-if="sf.errors.title" class="mt-1 text-xs text-red-600">{{ sf.errors.title }}</p></div>
                        <div><label :class="label" for="s_title_bn">{{ t('form_heading_bn') }}</label><input id="s_title_bn" v-model="sf.title_bn" maxlength="150" :class="input" /></div>
                        <div class="sm:col-span-2"><label :class="label" for="s_intro">{{ t('form_intro') }}</label><textarea id="s_intro" v-model="sf.intro" rows="3" maxlength="2000" :class="[input, 'h-auto py-2']"></textarea></div>
                    </div>

                    <table class="mt-4 block w-full overflow-x-auto text-sm sm:table">
                        <thead><tr class="border-b border-slate-200 text-left text-xs text-slate-500 dark:border-slate-700"><th class="py-1.5">{{ t('form_field') }}</th><th class="w-24 text-center">{{ t('form_show') }}</th><th class="w-24 text-center">{{ t('form_required') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="(f, key) in settings.fields" :key="key" class="border-b border-slate-100 dark:border-slate-800">
                                <td class="py-1.5">{{ t(`fields.${key}`) }}</td>
                                <template v-if="f.locked"><td colspan="2" class="text-center text-xs text-slate-500">{{ t('form_always') }}</td></template>
                                <template v-else>
                                    <td class="text-center"><input v-model="sf.fields[key].show" type="checkbox" :aria-label="`${t('form_show')}: ${t(`fields.${key}`)}`" @change="sf.fields[key].show || (sf.fields[key].required = false)" /></td>
                                    <td class="text-center"><input v-model="sf.fields[key].required" type="checkbox" :disabled="!sf.fields[key].show" :aria-label="`${t('form_required')}: ${t(`fields.${key}`)}`" /></td>
                                </template>
                            </tr>
                        </tbody>
                    </table>

                    <div class="mt-4 flex flex-wrap items-center gap-4 text-sm">
                        <label class="inline-flex items-center gap-2 font-medium"><input v-model="sf.online_enabled" type="checkbox" /> {{ t('form_online_on') }}</label>
                        <span class="text-slate-500">{{ t('form_online_kinds') }}:</span>
                        <label v-for="k in kinds" :key="k" class="inline-flex items-center gap-1.5"><input v-model="sf.online_kinds" type="checkbox" :value="k" :disabled="!sf.online_enabled" /> {{ t(`form_kinds.${k}`) }}</label>
                    </div>

                    <div class="mt-4 flex justify-end gap-2">
                        <button type="button" :class="btn" @click="showSettings = false">{{ t('cancel') }}</button>
                        <button type="submit" :disabled="sf.processing" class="h-9 rounded-md bg-blue-700 px-4 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-50">{{ t('save') }}</button>
                    </div>
                </form>

                <!-- new / update / re-admission -->
                <div class="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-3" role="tablist">
                    <button v-for="k in kinds" :key="k" type="button" role="tab" :aria-selected="kind === k" :disabled="!can[k]"
                            class="rounded-md border px-3 py-2 text-left disabled:opacity-40"
                            :class="kind === k ? 'border-blue-600 bg-blue-50 ring-1 ring-blue-600 dark:bg-blue-950/40' : 'border-slate-200 bg-white hover:border-slate-300 dark:border-slate-800 dark:bg-slate-900'"
                            @click="setKind(k)">
                        <span class="block text-sm font-semibold">{{ t(`form_kinds.${k}`) }}</span>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">{{ t(`form_kind_${k}_hint`) }}</span>
                    </button>
                </div>

                <div v-if="flash.success" class="mb-4 flex flex-wrap items-center gap-3 rounded-md border border-l-4 border-slate-200 border-l-green-600 bg-white px-4 py-3 text-sm dark:border-slate-700 dark:border-l-green-500 dark:bg-slate-900" role="status">
                    <span>{{ flash.success }}</span>
                    <a v-if="saved && printFilled" :href="printFilled" target="_blank" rel="noopener" class="ml-auto font-medium text-blue-700 hover:underline dark:text-blue-400">{{ t('form_print_filled') }}</a>
                </div>
                <div v-if="form.errors.protected" class="mb-4 rounded-md border border-l-4 border-slate-200 border-l-red-600 bg-white px-4 py-3 text-sm dark:border-slate-700 dark:bg-slate-900" role="alert">{{ form.errors.protected }}</div>

                <!-- which student (update / re-admission) -->
                <section v-if="needsStudent" class="rounded-md border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                    <label :class="label" for="find">{{ t('form_find_student') }}</label>
                    <input id="find" v-model="q" type="search" autocomplete="off" :placeholder="t('form_find_hint')" :class="input" autofocus />
                    <ul v-if="found.length" class="mt-2 divide-y divide-slate-100 rounded-md border border-slate-200 dark:divide-slate-800 dark:border-slate-700">
                        <li v-for="s in found" :key="s.id">
                            <button type="button" class="flex w-full items-center gap-3 px-3 py-2 text-left text-sm hover:bg-slate-50 dark:hover:bg-slate-800" @click="pick(s)">
                                <span class="font-medium">{{ s.name }}</span><span class="text-xs text-slate-500">{{ s.code }}</span>
                                <span class="ml-auto text-xs text-slate-500">{{ s.class }} · {{ s.session }}</span>
                            </button>
                        </li>
                    </ul>
                    <p v-else-if="q.trim().length >= 2 && !searching" class="mt-2 text-sm text-slate-500">{{ t('form_no_match') }}</p>
                </section>

                <form v-else-if="allowed" novalidate @submit.prevent="send">
                    <div v-if="student" class="mb-3 flex flex-wrap items-center gap-3 rounded-md border border-slate-200 bg-white px-4 py-3 text-sm dark:border-slate-800 dark:bg-slate-900">
                        <div>
                            <div class="font-semibold">{{ student.name }} <span class="text-xs font-normal text-slate-500">{{ student.code }}</span></div>
                            <div class="text-xs text-slate-500">{{ t('form_current', { class: student.class || '—', session: student.session || '—' }) }}</div>
                        </div>
                        <a v-if="printFilled" :href="printFilled" target="_blank" rel="noopener" class="ml-auto text-xs font-medium text-blue-700 hover:underline dark:text-blue-400">{{ t('form_print_filled') }}</a>
                        <button type="button" class="text-xs font-medium text-slate-600 hover:underline dark:text-slate-300" @click="go({ kind })">{{ t('form_change_student') }}</button>
                    </div>

                    <DuplicatePanel :duplicate="duplicate" :message="form.errors.duplicate || ''" :can-override="can.override_duplicate"
                                    v-model:reason="form.override_reason" :processing="form.processing" @override="send" />

                    <section v-if="kind !== 'update'" class="mb-3 rounded-md border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
                            <div>
                                <label :class="label" for="session">{{ t('session') }}</label>
                                <select id="session" :value="session" :class="input" @change="changeSession">
                                    <option v-for="s in sessions" :key="s" :value="s">{{ s }}</option>
                                </select>
                            </div>
                            <div>
                                <label :class="label" for="medium_id">{{ t('medium') }}</label>
                                <select id="medium_id" v-model="form.medium_id" :class="input">
                                    <option value="">{{ t('select') }}</option>
                                    <option v-for="m in mediums" :key="m.id" :value="String(m.id)">{{ m.name }}</option>
                                </select>
                                <p v-if="form.errors.medium_id" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ form.errors.medium_id }}</p>
                            </div>
                            <div>
                                <label :class="label" for="shift_id">{{ t('shift') }}</label>
                                <select id="shift_id" v-model="form.shift_id" :class="input">
                                    <option value="">{{ t('select') }}</option>
                                    <option v-for="s in shifts" :key="s.id" :value="String(s.id)">{{ s.name }}</option>
                                </select>
                                <p v-if="form.errors.shift_id" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ form.errors.shift_id }}</p>
                            </div>
                            <div>
                                <label :class="label" for="class_id">{{ kind === 'readmit' ? t('form_new_class') : t('class_section') }} <span class="text-red-600">*</span></label>
                                <select id="class_id" v-model="form.class_id" required :class="input">
                                    <option value="">{{ t('select') }}</option>
                                    <option v-for="c in classList" :key="c.id" :value="String(c.id)">{{ c.label }}</option>
                                </select>
                                <p v-if="form.errors.class_id" class="mt-1 text-xs text-red-600">{{ form.errors.class_id }}</p>
                                <p v-else-if="classes.length && !classList.length" class="mt-1 text-xs text-amber-700 dark:text-amber-400">{{ t('form_no_class_for_shift') }}</p>
                            </div>
                            <div>
                                <label :class="label" for="roll_number">{{ t('roll') }}</label>
                                <input id="roll_number" v-model="form.roll_number" type="text" inputmode="numeric" maxlength="50" :class="input" />
                                <p v-if="form.errors.roll_number" class="mt-1 text-xs text-red-600">{{ form.errors.roll_number }}</p>
                            </div>
                        </div>
                    </section>

                    <section class="rounded-md border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <p v-if="kind !== 'new'" class="mb-3 text-xs text-slate-500 dark:text-slate-400">{{ t('form_update_note') }}</p>
                        <AdmissionFields :form="form" :fields="fields" :optional="kind === 'update'"
                                         :brn-hint="student?.brn_masked ? t('form_brn_masked', { brn: student.brn_masked }) : t('brn_hint')" />

                        <div v-if="kind === 'update'" class="mt-3">
                            <label :class="label" for="change_reason">{{ t('change_reason') }}</label>
                            <input id="change_reason" v-model="form.change_reason" type="text" maxlength="500" :class="input" />
                        </div>
                    </section>

                    <div class="mt-5 flex flex-wrap items-center justify-end gap-2">
                        <button type="submit" :disabled="form.processing" class="inline-flex h-9 items-center rounded-md bg-blue-700 px-5 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-50">{{ t('save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
