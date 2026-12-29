<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'

const props = defineProps({ mode: String })

const { t, num, lang, locale } = usePublicLang()
const who = reactive({ student_id: '', date_of_birth: '' })
const found = ref(null)
const chosen = ref([])
const part = ref('')
const error = ref('')
const busy = ref('')

const say = (e, fallback) => {
    const d = e.response?.data
    error.value = e.response?.status === 429 ? t('Too many attempts. Please wait a minute and try again.') : t((d?.errors && Object.values(d.errors)[0][0]) || (e.response?.status < 500 && d?.message) || fallback)
}
const find = async () => {
    busy.value = 'find'; error.value = ''; found.value = null
    try {
        found.value = (await window.axios.post(route('pay-fees.dues'), who)).data
        chosen.value = found.value.dues.map((d) => d.id)
        part.value = ''
    } catch (e) { say(e, 'Could not load. Please try again.') }
    busy.value = ''
}

// whole paisa, so nothing is lost in adding up
const total = computed(() => (found.value?.dues ?? []).filter((d) => chosen.value.includes(d.id)).reduce((sum, d) => sum + Math.round(d.total * 100), 0) / 100)
watch(chosen, () => { part.value = '' })
const paying = computed(() => (part.value === '' ? total.value : Number(part.value)))
const ready = computed(() => chosen.value.length > 0 && paying.value >= (found.value?.least ?? 10) && paying.value <= total.value)

const money = (v) => `৳ ${num(Number(v).toLocaleString('en-IN', { minimumFractionDigits: Number.isInteger(Number(v)) ? 0 : 2, maximumFractionDigits: 2 }))}`
const day = (v) => new Date(`${v}T00:00:00`).toLocaleDateString(locale(), { day: 'numeric', month: 'short', year: 'numeric' })
const nameOf = (d) => (lang.value === 'bn' && d.head_bn) || d.head
const STATES = { checking: 'Being confirmed', paid: 'Paid', attention: 'Received by the school', refunded: 'Refunded' }

const pay = async () => {
    busy.value = 'pay'; error.value = ''
    try {
        const { url } = (await window.axios.post(route('pay-fees.pay'), { ...who, dues: chosen.value, amount: part.value === '' ? null : part.value })).data
        window.location.href = url      // stays busy while the gateway's page opens
    } catch (e) {
        say(e, 'The payment page could not be opened. Please try again in a moment.')
        busy.value = ''
    }
}
// "back" from the gateway may show this page as it was left
if (typeof window !== 'undefined') window.addEventListener('pageshow', (e) => { if (e.persisted) busy.value = '' })

const input = 'h-11 w-full rounded-lg border-slate-300 bg-slate-50 py-0 text-sm text-slate-900 focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100'
const card = 'rounded-[14px] border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900'
const action = 'flex h-11 w-full items-center justify-center rounded-lg bg-[#12306b] px-5 text-sm font-bold text-white transition hover:bg-[#1d448f] disabled:cursor-not-allowed disabled:opacity-50'
</script>

<template>
    <Frame :title="t('Pay Fees Online')" :heading="t('Pay Fees Online')" href="/pay-fees">
        <div v-if="mode === 'off'" class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <p class="text-4xl" aria-hidden="true">💳</p>
            <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">{{ t('Online payment has not started yet. Please pay at the school office.') }}</p>
            <Link href="/tuition-fees" class="mt-4 inline-block text-sm font-bold text-[#1d448f] hover:underline dark:text-[#9dbbf5]">{{ t('Tuition Fees') }} →</Link>
        </div>

        <div v-else class="mx-auto max-w-5xl space-y-4">
            <p v-if="mode === 'test'" class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200">Test mode: only you (signed-in staff) see this page. No real money moves and no receipt is made.</p>

            <form :class="[card, 'grid gap-3 p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end']" @submit.prevent="find">
                <label><span class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">{{ t('Student ID') }}</span><input v-model="who.student_id" :class="input" maxlength="30" required autocomplete="off" inputmode="numeric" @input="found = null"></label>
                <label><span class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">{{ t('Date of birth') }}</span><input v-model="who.date_of_birth" type="date" :class="input" required @input="found = null"></label>
                <button type="submit" :class="[action, 'sm:w-44']" :disabled="!!busy">{{ t(busy === 'find' ? 'Searching…' : 'Show my fees') }}</button>
            </form>

            <p v-if="error" class="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/50 dark:text-red-200" role="alert">{{ error }}</p>

            <div v-if="found" class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <section :class="[card, 'overflow-hidden']">
                    <header class="border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                        <h2 class="break-words font-extrabold text-[#0b1f48] dark:text-white">{{ found.student.name }}</h2>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ found.student.class }} · {{ t('roll') }} {{ num(found.student.roll ?? '') }} · {{ num(found.student.code) }}</p>
                    </header>
                    <ul v-if="found.dues.length" class="divide-y divide-slate-100 dark:divide-slate-800">
                        <li v-for="d in found.dues" :key="d.id">
                            <label class="flex cursor-pointer items-center gap-3 px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <input v-model="chosen" type="checkbox" :value="d.id" class="h-5 w-5 shrink-0 rounded border-slate-400 text-[#12306b] focus:ring-[#12306b] dark:bg-slate-950">
                                <span class="min-w-0 flex-1">
                                    <span class="block break-words text-sm font-semibold">{{ nameOf(d) }} <span class="font-normal text-slate-500 dark:text-slate-400">{{ num(d.period) }}</span></span>
                                    <span class="block text-xs" :class="d.overdue ? 'text-red-600 dark:text-red-400' : 'text-slate-500 dark:text-slate-400'">{{ t('Last date') }}: {{ day(d.due_date) }}<template v-if="d.late"> · {{ t('late fee') }} {{ money(d.late) }}</template></span>
                                </span>
                                <span class="shrink-0 font-extrabold tabular-nums text-[#12306b] dark:text-[#e8b949]">{{ money(d.total) }}</span>
                            </label>
                        </li>
                    </ul>
                    <p v-else class="px-4 py-12 text-center text-sm text-slate-500 dark:text-slate-400">✓ {{ t('Nothing is due. Thank you.') }}</p>
                </section>

                <aside class="space-y-4">
                    <section v-if="found.dues.length" :class="[card, 'space-y-3 p-4']">
                        <div class="flex items-center justify-between gap-3"><span class="text-sm font-semibold">{{ t('Total chosen') }}</span><span class="text-xl font-extrabold tabular-nums text-[#12306b] dark:text-[#e8b949]">{{ money(total) }}</span></div>
                        <label v-if="found.partial" class="block"><span class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">{{ t('Pay a part only (optional)') }}</span><input v-model="part" type="number" step="0.01" :min="found.least" :max="total" inputmode="decimal" :placeholder="String(total)" :class="input"></label>
                        <button type="button" :class="action" :disabled="!ready || !!busy" @click="pay">{{ busy === 'pay' ? t('Opening the payment page…') : `${t('Pay')} ${money(paying || 0)}` }}</button>
                        <p class="text-xs leading-relaxed text-slate-500 dark:text-slate-400">{{ t('bKash, Nagad, Rocket, cards and internet banking, through SSLCommerz.') }}</p>
                    </section>
                    <section v-if="found.recent.length" :class="[card, 'overflow-hidden']">
                        <h3 class="border-b border-slate-200 px-4 py-3 text-sm font-bold dark:border-slate-800">{{ t('Earlier online payments') }}</h3>
                        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                            <li v-for="p in found.recent" :key="p.id"><a :href="p.url" class="flex items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-slate-50 dark:hover:bg-slate-800/50"><span><span class="block font-semibold">{{ money(p.amount) }}</span><span class="text-xs text-slate-500 dark:text-slate-400">{{ day(p.date) }}</span></span><span class="text-xs font-bold text-[#1d448f] dark:text-[#9dbbf5]">{{ t(STATES[p.status]) }} →</span></a></li>
                        </ul>
                    </section>
                </aside>
            </div>
        </div>
    </Frame>
</template>
