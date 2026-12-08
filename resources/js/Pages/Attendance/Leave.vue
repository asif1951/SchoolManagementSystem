<script setup>
import Shell from '@/Components/Attendance/Shell.vue'
import Dialog from '@/Components/Attendance/Dialog.vue'
import Empty from '@/Components/Attendance/Empty.vue'
import Pagination from '@/Components/Attendance/Pagination.vue'
import { router, useForm, usePage } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, reactive, ref } from 'vue'
import { useT } from '@/composables/useT'
import { SOFT, clean, day, num, useCalendarMode } from '@/lib/attendance'
import { PaperClipIcon, PlusIcon } from '@heroicons/vue/24/outline'

const props = defineProps({ leaves: Object, counts: Object, types: Array, classes: Array, filters: Object, canApply: Boolean })
const t = useT('attendance')
const page = usePage()
const mode = useCalendarMode()
const n = (v) => num(v, page.props.locale)
const look = { pending: SOFT.late, approved: SOFT.present, rejected: SOFT.absent, cancelled: SOFT.leave }

// ---- the list: filtered and paged on the server -----------------------------
const f = reactive({ status: props.filters.status, search: props.filters.search, class: props.filters.class, from: props.filters.from, to: props.filters.to, per_page: props.leaves.per_page })
const list = (extra = {}) => router.get(route('attendance.leave'), clean({ ...f, ...extra }), { preserveState: true, preserveScroll: true })
const tab = (s) => { f.status = s; list() }
let wait = null
const typed = () => { clearTimeout(wait); wait = setTimeout(() => list(), 350) }
const narrowed = computed(() => !!(f.search || f.class || f.from || f.to || props.filters.student))
const clear = () => { Object.assign(f, { search: '', class: '', from: '', to: '' }); list() }

// ---- new application -------------------------------------------------------
const adding = ref(false)
const query = ref('')
const found = ref([])
const picked = ref(null)
const form = useForm({ student_id: null, type: props.types[0], starts_on: '', ends_on: '', reason: '', attachment: null })
let timer = null
const find = () => {
    clearTimeout(timer)
    timer = setTimeout(async () => { found.value = query.value.trim() ? (await window.axios.get(route('attendance.leave.students'), { params: { q: query.value } })).data : [] }, 300)
}
const choose = (s) => { picked.value = s; form.student_id = s.id; found.value = []; query.value = '' }
const startAdd = () => { form.reset(); form.clearErrors(); picked.value = null; adding.value = true }
const send = () => form.post(route('attendance.leave.store'), { forceFormData: true, preserveScroll: true, onSuccess: () => { adding.value = false } })
onBeforeUnmount(() => { clearTimeout(wait); clearTimeout(timer) })

// ---- decisions --------------------------------------------------------------
const deciding = ref(null)
const decision = useForm({ status: '', remark: '' })
const ask = (leave, status) => { decision.status = status; decision.remark = ''; decision.clearErrors(); deciding.value = leave }
const decide = () => decision.post(route('attendance.leave.decide', deciding.value.id), { preserveScroll: true, onSuccess: () => { deciding.value = null } })
const label = { approved: 'approve', rejected: 'reject', cancelled: 'cancel_leave' }
</script>

<template>
    <Shell :title="t('leave_title')" :subtitle="t('leave_sub')">
        <template #actions><button v-if="canApply" type="button" class="btn btn-primary" @click="startAdd"><PlusIcon class="h-4 w-4" aria-hidden="true" />{{ t('new_leave') }}</button></template>

        <div class="panel mb-4 !rounded-xl">
            <div class="flex gap-1 overflow-x-auto border-b border-slate-100 px-2 dark:border-slate-800" role="tablist">
                <button v-for="s in ['pending', 'approved', 'rejected', 'cancelled', 'all']" :key="s" type="button" role="tab" :aria-selected="!filters.student && filters.status === s" class="flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm font-semibold"
                        :class="!filters.student && filters.status === s ? 'border-brand-700 text-brand-800 dark:border-brand-400 dark:text-brand-300' : 'border-transparent text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'" @click="tab(s)">
                    {{ t(`status_leave.${s}`) }}<span v-if="s !== 'all' && counts[s]" class="badge" :class="look[s]">{{ n(counts[s]) }}</span>
                </button>
            </div>
            <form class="grid gap-3 p-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="list()">
                <label><span class="field-label">{{ t('search') }}</span><input v-model="f.search" type="search" class="field" :placeholder="t('ui.search_leave')" @input="typed"></label>
                <label><span class="field-label">{{ t('class') }}</span><select v-model="f.class" class="field" @change="list()"><option value="">{{ t('all_classes') }}</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option></select></label>
                <label><span class="field-label">{{ t('from') }}</span><input v-model="f.from" type="date" class="field" @change="list()"></label>
                <label><span class="field-label">{{ t('to') }}</span><input v-model="f.to" type="date" class="field" @change="list()"></label>
            </form>
            <div v-if="narrowed" class="px-3 pb-3"><button type="button" class="btn !h-8" @click="clear">× {{ filters.student ? t('history_student') : t('ui.clear') }}</button></div>
        </div>

        <Empty v-if="!leaves.data.length" :text="t('no_leave')" />
        <ul class="space-y-2">
            <li v-for="l in leaves.data" :key="l.id" class="panel !rounded-xl p-4 text-sm">
                <div class="flex flex-wrap items-start gap-x-4 gap-y-3">
                    <div class="min-w-0 flex-1 basis-64">
                        <p class="flex flex-wrap items-center gap-2"><span class="font-semibold text-slate-900 dark:text-white">{{ l.student }}</span><span class="badge" :class="look[l.status]">{{ t(`status_leave.${l.status}`) }}</span></p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ l.class }} · {{ t('col.roll') }} {{ l.roll ? n(l.roll) : '—' }} · {{ l.code }}</p>
                        <p class="mt-2 font-medium">{{ l.type }} · {{ day(l.from, mode) }}<template v-if="l.to !== l.from"> – {{ day(l.to, mode) }}</template></p>
                        <p class="mt-1 whitespace-pre-line text-slate-600 dark:text-slate-300">{{ l.reason }}</p>
                        <p v-if="l.remark" class="mt-1 italic text-slate-500">“{{ l.remark }}”</p>
                        <p class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                            <span>{{ t('applied_by', { name: l.applied_by || '—' }) }}<template v-if="l.decided_by"> · {{ t('decided_by', { name: l.decided_by }) }}</template></span>
                            <a v-if="l.attachment" class="inline-flex items-center gap-1 underline" :href="route('attendance.leave.attachment', l.id)"><PaperClipIcon class="h-3.5 w-3.5" aria-hidden="true" />{{ l.attachment }}</a>
                            <button type="button" class="underline" @click="router.get(route('attendance.leave'), { student: l.student_id })">{{ t('history_student') }}</button>
                        </p>
                    </div>
                    <div v-if="l.can_decide" class="flex gap-2">
                        <template v-if="l.status === 'pending'"><button type="button" class="btn btn-primary" @click="ask(l, 'approved')">✓ {{ t('approve') }}</button><button type="button" class="btn btn-danger" @click="ask(l, 'rejected')">✕ {{ t('reject') }}</button></template>
                        <button v-else-if="l.status === 'approved'" type="button" class="btn" @click="ask(l, 'cancelled')">{{ t('cancel_leave') }}</button>
                    </div>
                </div>
            </li>
        </ul>
        <Pagination :page="leaves.current_page" :pages="leaves.last_page" :total="leaves.total" :per-page="leaves.per_page"
                    @go="(p) => list({ page: p, student: filters.student })" @size="(s) => { f.per_page = s; list({ student: filters.student }) }" />

        <Dialog v-if="adding" :title="t('new_leave')" @close="adding = false">
            <form class="space-y-3" @submit.prevent="send">
                <div>
                    <span class="field-label">{{ t('student') }}</span>
                    <p v-if="picked" class="flex items-center justify-between rounded-md border border-slate-200 px-3 py-2 dark:border-slate-700"><span>{{ picked.name }} · {{ picked.class }} · {{ picked.roll }}</span><button type="button" :aria-label="t('remove')" @click="picked = null; form.student_id = null">×</button></p>
                    <template v-else>
                        <input v-model="query" type="search" class="field" :placeholder="t('find_student')" :aria-label="t('student')" @input="find">
                        <ul v-if="found.length" class="mt-1 max-h-40 overflow-y-auto rounded-md border border-slate-200 dark:border-slate-700"><li v-for="s in found" :key="s.id"><button type="button" class="block w-full px-3 py-1.5 text-left hover:bg-brand-50 dark:hover:bg-slate-800" @click="choose(s)">{{ s.name }} · {{ s.class }} · {{ s.roll }}</button></li></ul>
                    </template>
                    <p v-if="form.errors.student_id" class="text-xs text-rose-600">{{ form.errors.student_id }}</p>
                </div>
                <label class="block"><span class="field-label">{{ t('type') }}</span><select v-model="form.type" class="field"><option v-for="x in types" :key="x" :value="x">{{ x }}</option></select></label>
                <div class="grid grid-cols-2 gap-2">
                    <label><span class="field-label">{{ t('starts') }}</span><input v-model="form.starts_on" type="date" required class="field" @change="form.ends_on ||= form.starts_on"></label>
                    <label><span class="field-label">{{ t('ends') }}</span><input v-model="form.ends_on" type="date" required class="field" :min="form.starts_on"></label>
                </div>
                <label class="block"><span class="field-label">{{ t('reason') }}</span><textarea v-model="form.reason" required maxlength="500" rows="3" class="field" /></label>
                <label class="block"><span class="field-label">{{ t('attachment') }}</span><input type="file" accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-sm" @change="form.attachment = $event.target.files[0] ?? null"></label>
                <p v-for="(e, k) in form.errors" :key="k" class="text-xs text-rose-600">{{ e }}</p>
                <div class="flex justify-end gap-2"><button type="button" class="btn" @click="adding = false">{{ t('cancel') }}</button><button type="submit" class="btn btn-primary" :disabled="form.processing || !form.student_id">{{ t('apply') }}</button></div>
            </form>
        </Dialog>

        <Dialog v-if="deciding" :title="t(label[decision.status])" @close="deciding = null">
            <p>{{ deciding.student }} · {{ day(deciding.from, mode) }} – {{ day(deciding.to, mode) }}</p>
            <label class="mt-3 block"><span class="field-label">{{ t('decide_remark') }}</span><textarea v-model="decision.remark" rows="2" maxlength="500" class="field" /></label>
            <p v-for="(e, k) in decision.errors" :key="k" class="text-xs text-rose-600">{{ e }}</p>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" @click="deciding = null">{{ t('close') }}</button><button type="button" class="btn btn-primary" :disabled="decision.processing" @click="decide">{{ t('confirm') }}</button></div>
        </Dialog>
    </Shell>
</template>
