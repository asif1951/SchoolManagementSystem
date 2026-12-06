<script setup>
import CopyPicker from '@/Components/Fees/CopyPicker.vue'
import ReceiptSheet from '@/Components/Fees/ReceiptSheet.vue'
import { useCopies } from '@/composables/useCopies'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import { computed, nextTick, ref } from 'vue'

const props = defineProps({ receipt: Object, data: Object, frame: Object, requests: Array, refundable: Array, methods: Array, can: Object })
const page = usePage()
const copies = useCopies(props.frame.settings.copies)
const names = { student: 'Student copy', office: 'School copy', bank: 'Bank copy' }
// the first print is the original; a receipt already printed shows as a duplicate
const duplicate = ref(props.receipt.printed)
const busy = ref(false)
const print = async () => {
    busy.value = true
    try {
        duplicate.value = (await window.axios.post(route('fee.receipt.printed', props.receipt.id))).data.duplicate
        await nextTick()
        window.print()
    } finally { busy.value = false }
}
const lying = computed(() => props.frame.settings.paper === 'a4' && !props.frame.settings.separate && copies.value.length > 1)
const size = computed(() => lying.value ? 'A4 landscape' : ({ a4: 'A4', a5: 'A5', half: 'A4', t80: '80mm auto', t58: '58mm auto', custom: `${props.frame.settings.custom_w}mm ${props.frame.settings.custom_h}mm` })[props.frame.settings.paper])
const margin = computed(() => (props.frame.settings.paper.startsWith('t') ? '2mm' : '7mm'))

const cancel = useForm({ reason: '' })
const refund = useForm({ student_id: props.receipt.student_id, item_id: '', amount: '', method: props.methods[0]?.id ?? '', reference: '', reason: '' })
const panel = ref('')
const askCancel = () => cancel.post(route('fee.receipt.cancel', props.receipt.id), { preserveScroll: true, onSuccess: () => { panel.value = '' } })
const askRefund = () => refund.post(route('fee.refunds.store'), { preserveScroll: true, onSuccess: () => { panel.value = '' } })
const errors = computed(() => Object.values({ ...cancel.errors, ...refund.errors, ...page.props.errors }))
</script>

<template>
    <Head :title="`Receipt ${data.number}`" />
    <component :is="'style'">@page { size: {{ size }}; margin: {{ margin }}; }</component>
    <div class="min-h-screen bg-slate-100 pb-8 print:bg-white print:pb-0">
        <div class="sticky top-0 z-10 flex flex-wrap items-center gap-2 border-b border-slate-200 bg-white px-4 py-2 text-sm print:hidden">
            <Link :href="route('fee.collect')" class="btn">← Collect another</Link>
            <Link :href="route('fee.receipts')" class="btn">Receipts</Link>
            <span v-if="data.cancelled" class="badge bg-red-100 text-red-800">Cancelled</span>
            <span v-else-if="duplicate" class="badge bg-yellow-100 text-yellow-900">Will print as DUPLICATE</span>
            <CopyPicker v-model="copies" :all="names" />
            <span class="flex-1" />
            <button v-if="can.reverse && !data.cancelled && refundable.length" type="button" class="btn" @click="panel = panel === 'refund' ? '' : 'refund'">Refund…</button>
            <button v-if="can.reverse && !data.cancelled" type="button" class="btn" @click="panel = panel === 'cancel' ? '' : 'cancel'">Cancel receipt…</button>
            <button type="button" class="btn btn-primary" :disabled="busy" @click="print">🖨 Print</button>
        </div>
        <div class="mx-auto max-w-3xl px-3 print:hidden">
            <p v-for="e in errors" :key="e" class="mt-3 rounded-md border border-red-300 bg-red-50 px-4 py-2 text-sm text-red-800" role="alert">{{ e }}</p>
            <p v-for="r in requests" :key="r.id" class="mt-3 rounded-md border border-slate-200 bg-white px-4 py-2 text-sm">{{ r.type === 'cancel' ? 'Cancellation' : `Refund of ${r.amount}` }}: <b>{{ r.status }}</b> · {{ r.reason }}<template v-if="r.remarks"> · {{ r.remarks }}</template></p>
            <form v-if="panel === 'cancel'" class="mt-3 flex flex-wrap items-end gap-2 rounded-lg border-2 border-red-600 bg-white p-3 text-sm" @submit.prevent="askCancel">
                <label class="min-w-0 flex-1"><span class="field-label">Why is this receipt cancelled? *</span><input v-model="cancel.reason" class="field" maxlength="255" required></label>
                <button type="submit" class="btn btn-danger" :disabled="cancel.processing">Send for approval</button>
            </form>
            <form v-if="panel === 'refund'" class="mt-3 grid gap-2 rounded-lg border-2 border-brand-600 bg-white p-3 text-sm sm:grid-cols-2" @submit.prevent="askRefund">
                <label><span class="field-label">Fee *</span><select v-model="refund.item_id" class="field" required @change="refund.amount = refundable.find((i) => i.id === refund.item_id)?.left ?? ''"><option value="">Choose</option><option v-for="i in refundable" :key="i.id" :value="i.id">{{ i.label }}, {{ i.period_label }} (up to {{ i.left }})</option></select></label>
                <label><span class="field-label">Amount *</span><input v-model="refund.amount" class="field" inputmode="decimal" required></label>
                <label><span class="field-label">Pay from *</span><select v-model="refund.method" class="field"><option v-for="m in methods" :key="m.id" :value="m.id">{{ m.name }}</option></select></label>
                <label><span class="field-label">Reference</span><input v-model="refund.reference" class="field" maxlength="80"></label>
                <label class="sm:col-span-2"><span class="field-label">Reason *</span><input v-model="refund.reason" class="field" maxlength="255" required></label>
                <div><button type="submit" class="btn btn-primary" :disabled="refund.processing">Send for approval</button></div>
            </form>
        </div>
        <div class="overflow-x-auto px-3 py-4 print:overflow-visible print:p-0"><ReceiptSheet :data="data" :frame="frame" :duplicate="duplicate" :copies="copies" /></div>
    </div>
</template>
