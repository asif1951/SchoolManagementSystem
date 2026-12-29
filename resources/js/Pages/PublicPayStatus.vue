<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import ReceiptSheet from '@/Components/Fees/ReceiptSheet.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link, router } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted } from 'vue'

const props = defineProps({ values: Object })
const { t, num } = usePublicLang()

const waiting = computed(() => props.values.status === 'checking')
const VIEW = {
    checking: ['⏳', 'Your payment is being confirmed', 'When many pay together this can take some time. You need not pay again. You may close this page: the receipt will be here.'],
    paid: ['✅', 'Payment complete', 'Thank you. The receipt is below.'],
    attention: ['📩', 'The school has received your payment', 'The office will make the receipt. You need not pay again.'],
    refunded: ['↩️', 'This payment was refunded', 'The school office can tell you more.'],
    started: ['💳', 'The payment is not finished', 'If money was taken from your account, wait a little: it is confirmed by itself. Otherwise you can pay again.'],
    cancelled: ['✖️', 'The payment was cancelled', 'No fee was paid. You can try again.'],
    failed: ['⚠️', 'The payment did not go through', 'If money was taken from your account, wait a little: it is confirmed by itself. Otherwise you can pay again.'],
    expired: ['⌛', 'The payment was not finished in time', 'No fee was paid. You can try again.'],
}
const view = computed(() => VIEW[props.values.status] ?? VIEW.started)
const again = computed(() => ['started', 'cancelled', 'failed', 'expired'].includes(props.values.status))
const money = (v) => `৳ ${num(Number(v).toLocaleString('en-IN', { maximumFractionDigits: 2 }))}`

// asks often at first, then less and less, so a crowd of waiting pages stays light on the server
let timer = null
let wait = 2000
const look = async () => {
    try {
        const { data } = await window.axios.get(route('pay-fees.check', props.values.token))
        if (data.status !== props.values.status) return router.reload({ onFinish: next })
    } catch { /* asked again below */ }
    next()
}
const next = () => {
    clearTimeout(timer)
    if (!waiting.value) return
    // a little chance in it keeps the pages from asking all at the same moment
    timer = setTimeout(look, wait * (0.8 + Math.random() * 0.4))
    wait = Math.min(wait * 1.5, 30000)
}
onMounted(() => waiting.value && look())
onBeforeUnmount(() => clearTimeout(timer))
const print = () => window.print()
</script>

<template>
    <Frame class="pay-status" :title="t('Pay Fees Online')" :heading="t('Pay Fees Online')" href="/pay-fees">
        <component :is="'style'">@page { size: A4 landscape; margin: 7mm; }</component>
        <section class="mx-auto max-w-xl rounded-[14px] border border-slate-200 bg-white p-6 text-center shadow-[0_3px_14px_rgba(11,31,72,0.07)] print:hidden dark:border-slate-800 dark:bg-slate-900" aria-live="polite">
            <p class="text-4xl" :class="waiting && 'animate-pulse'" aria-hidden="true">{{ view[0] }}</p>
            <h2 class="mt-3 text-lg font-extrabold text-[#0b1f48] dark:text-white">{{ t(view[1]) }}</h2>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ values.test && values.status === 'paid' ? 'Test payment: the gateway works. No receipt is made for a test.' : t(view[2]) }}</p>
            <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 rounded-lg bg-slate-50 p-3 text-left text-sm dark:bg-slate-950">
                <dt class="text-slate-500 dark:text-slate-400">{{ t('Amount') }}</dt><dd class="text-right font-bold">{{ money(values.amount) }}</dd>
                <dt class="text-slate-500 dark:text-slate-400">{{ t('Payment no') }}</dt><dd class="break-all text-right font-mono text-xs leading-5">{{ values.reference }}</dd>
                <template v-if="values.receipt"><dt class="text-slate-500 dark:text-slate-400">{{ t('Receipt no') }}</dt><dd class="text-right font-bold">{{ values.receipt.data.number }}</dd></template>
            </dl>
            <div class="mt-4 grid gap-2" :class="values.receipt && 'sm:grid-cols-2'">
                <button v-if="values.receipt" type="button" class="h-11 rounded-lg bg-[#12306b] px-5 text-sm font-bold text-white hover:bg-[#1d448f]" @click="print">🖨 {{ t('Print or save as PDF') }}</button>
                <Link href="/pay-fees" class="flex h-11 items-center justify-center rounded-lg px-5 text-sm font-bold" :class="again ? 'bg-[#12306b] text-white hover:bg-[#1d448f]' : 'border border-slate-300 text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800'">{{ t(again ? 'Pay again' : 'Back to my fees') }}</Link>
            </div>
        </section>
        <div v-if="values.receipt" class="mt-5 overflow-x-auto print:mt-0 print:overflow-visible"><ReceiptSheet :data="values.receipt.data" :frame="values.receipt.frame" :copies="['student']" /></div>
    </Frame>
</template>

<style>
/* only the receipt goes on paper */
@media print {
    .pay-status, .pay-status main { background: #fff !important; padding: 0 !important; min-height: 0 !important; }
    .pay-status > :not(main) { display: none !important; }
}
</style>
