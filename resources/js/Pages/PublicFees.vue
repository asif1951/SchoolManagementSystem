<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import PaperButtons from '@/Components/Website/PaperButtons.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link, router, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({ filters: Object, years: Array, classes: Array, fees: Array })

const { t, num, lang } = usePublicLang()
// the server answers with what it could show, so the controls always follow its answer
const go = (change) => router.get(route('tuition-fees'), { ...props.filters, ...change }, { preserveState: true, preserveScroll: true, replace: true })

const KINDS = { monthly: 'Monthly', one_time: 'One time', yearly: 'Yearly', per_exam: 'Per exam', custom: 'As announced' }
const money = (v) => `৳ ${num(Number(v).toLocaleString('en-IN', { maximumFractionDigits: 2 }))}`
const nameOf = (fee) => (lang.value === 'bn' && fee.name_bn) || fee.name
// who pays this amount; the plain row of a fee with several amounts is for everyone the others do not name
const who = (fee, a) => [a.section && `${t('Section')} ${a.section}`, a.group, a.shift].filter(Boolean).join(' · ') || t(fee.amounts.length > 1 ? 'All others' : 'All students')

const page = usePage()
const className = computed(() => props.classes.find((c) => c.key === props.filters.class)?.name ?? '')
const make = (paper) => paper.tableSheet({
    school: page.props.school, title: `${t('Tuition Fees')} ${num(props.filters.year)}`, sub: className.value,
    columns: [{ title: t('Fee'), width: 6, bold: true }, { title: t('When'), width: 3 }, { title: t('For'), width: 5 }, { title: t('Amount'), width: 3 }],
    rows: props.fees.flatMap((fee) => fee.amounts.map((a) => [nameOf(fee), t(KINDS[fee.type] ?? 'As announced'), who(fee, a), money(a.amount)])),
})
</script>

<template>
    <Frame :title="t('Tuition Fees')" :heading="t('Tuition Fees')" href="/tuition-fees">
        <template v-if="fees.length">
            <section class="mb-5 space-y-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <select :value="filters.year" :aria-label="t('Session')" class="h-10 w-full rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] sm:w-48 dark:border-slate-700 dark:bg-slate-950" @change="go({ year: $event.target.value })"><option v-for="y in years" :key="y" :value="y">{{ num(y) }}</option></select>
                    <PaperButtons :make="make" :name="`tuition-fees-${filters.class}-${filters.year}`" class="w-full sm:w-auto" />
                </div>
                <div class="flex gap-2 overflow-x-auto pb-1 lg:flex-wrap lg:pb-0" role="group" :aria-label="t('Class')">
                    <button v-for="c in classes" :key="c.key" type="button" :aria-pressed="filters.class === c.key" class="shrink-0 rounded-full border px-4 py-2 text-sm font-semibold transition" :class="filters.class === c.key ? 'border-[#12306b] bg-[#12306b] text-white shadow' : 'border-slate-200 text-slate-600 hover:border-[#e8b949] dark:border-slate-700 dark:text-slate-300'" @click="go({ class: c.key })">{{ c.name }}</button>
                </div>
            </section>

            <div class="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <article v-for="fee in fees" :key="fee.id" class="overflow-hidden rounded-[14px] border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900">
                    <header class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                        <h2 class="min-w-0 break-words font-extrabold text-[#0b1f48] dark:text-white">{{ nameOf(fee) }}</h2>
                        <span class="shrink-0 rounded-full bg-[#eaf0fb] px-3 py-1 text-xs font-bold text-[#12306b] dark:bg-slate-800 dark:text-[#9dbbf5]">{{ t(KINDS[fee.type] ?? 'As announced') }}</span>
                    </header>
                    <dl class="divide-y divide-slate-100 px-4 dark:divide-slate-800">
                        <div v-for="a in fee.amounts" :key="a.id" class="flex items-center justify-between gap-3 py-3">
                            <dt class="min-w-0 break-words text-sm text-slate-600 dark:text-slate-300">{{ who(fee, a) }}</dt>
                            <dd class="shrink-0 text-lg font-extrabold text-[#12306b] dark:text-[#e8b949]">{{ money(a.amount) }}</dd>
                        </div>
                    </dl>
                </article>
            </div>
            <Link href="/pay-fees" class="mr-6 mt-5 inline-flex h-11 items-center rounded-lg bg-[#12306b] px-5 text-sm font-bold text-white hover:bg-[#1d448f]">{{ t('Pay Fees Online') }}</Link>
            <Link href="/mobile-banking" class="mt-5 inline-block text-sm font-bold text-[#1d448f] hover:underline dark:text-[#9dbbf5]">{{ t('How to pay by mobile banking') }} →</Link>
        </template>
        <div v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center dark:border-slate-700 dark:bg-slate-900">
            <p class="text-4xl" aria-hidden="true">💳</p>
            <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">{{ t('No fee has been published yet.') }}</p>
        </div>
    </Frame>
</template>
