<script setup>
/** The money receipt exactly as it prints, driven by the receipt settings. Used by the receipt page and the settings preview. */
import QrcodeVue from 'qrcode.vue'
import { computed } from 'vue'

const props = defineProps({ data: Object, frame: Object, duplicate: Boolean, copies: { type: Array, default: null } })
const s = computed(() => props.frame.settings)
const school = computed(() => props.frame.school)
const borderCss = computed(() => ({ solid: '1px solid #888', double: '3px double #555', dashed: '1px dashed #666', none: '0 solid transparent' })[s.value.border] ?? '1px solid #888')
const thermal = computed(() => s.value.paper.startsWith('t'))
const bn = { receipt: 'রসিদ', number: 'রসিদ নং', date: 'তারিখ', name: 'নাম', id: 'আইডি', roll: 'রোল', class: 'শ্রেণি', section: 'শাখা', dueUnder: 'যে খাতে বাকি', session: 'শিক্ষাবর্ষ', guardian: 'অভিভাবক', head: 'বিবরণ', period: 'সময়কাল', fee: 'ফি', waiver: 'মওকুফ', discount: 'ছাড়', late: 'বিলম্ব ফি', paidcol: 'পরিশোধ', total: 'মোট', previous: 'পূর্বের বকেয়া', paid: 'এখন পরিশোধ', remaining: 'অবশিষ্ট বকেয়া', advance: 'অগ্রিম জমা', method: 'পরিশোধ মাধ্যম', ref: 'লেনদেন নং', collector: 'গ্রহণকারী', time: 'সময়', words: 'কথায়', change: 'ফেরত', received: 'গৃহীত', student: 'শিক্ষার্থীর কপি', office: 'স্কুল কপি', bank: 'ব্যাংক কপি', cashier: 'আদায়কারীর স্বাক্ষর', accountant: 'হিসাবরক্ষক', headsign: 'প্রধান শিক্ষক', verify: 'যাচাই করুন', advanceIn: 'অগ্রিম' }
const en = { receipt: 'Money Receipt', number: 'Receipt no', date: 'Date', name: 'Name', id: 'Student ID', roll: 'Roll', class: 'Class', section: 'Section', dueUnder: 'Still due under', session: 'Session', guardian: 'Guardian', head: 'Particulars', period: 'Period', fee: 'Fee', waiver: 'Waiver', discount: 'Discount', late: 'Late fee', paidcol: 'Paid', total: 'Total', previous: 'Previous due', paid: 'Paid now', remaining: 'Remaining due', advance: 'Advance balance', method: 'Paid by', ref: 'Transaction ID', collector: 'Collected by', time: 'Date and time', words: 'In words', change: 'Change returned', received: 'Received', student: 'Student copy', office: 'School copy', bank: 'Bank copy', cashier: 'Collector\'s signature', accountant: 'Accountant', headsign: 'Head Teacher', verify: 'Scan to verify', advanceIn: 'Advance' }
const title = (c) => s.value.titles?.[c] || t(c)
const t = (k) => (s.value.language === 'bn' ? bn[k] : s.value.language === 'both' ? `${en[k]} / ${bn[k]}` : en[k])
const label = (en_, bn_) => (s.value.language === 'bn' ? bn_ || en_ : s.value.language === 'both' && bn_ ? `${en_} / ${bn_}` : en_)
const on = (k) => s.value.fields[k]
const money = (v) => Number(v).toLocaleString('en-IN', { minimumFractionDigits: 2 })
const some = (k) => props.data.items.some((i) => Number(i[k]) > 0)
const info = computed(() => {
    const st = props.data.student
    return [
        ['name', t('name'), st.name, true], ['student_id', t('id'), st.student_id], ['roll', t('roll'), st.roll],
        ['class', t('class'), [st.class, st.group].filter(Boolean).join(', ')], ['class', t('section'), st.section], ['session', t('session'), st.session], ['guardian', t('guardian'), st.guardian],
    ].filter(([k, , v, always]) => (always || on(k)) && v)
})
const sums = computed(() => [
    on('waiver') && Number(props.data.totals.waiver) > 0 && [t('waiver'), props.data.totals.waiver],
    on('discount') && Number(props.data.totals.discount) > 0 && [t('discount'), props.data.totals.discount],
    on('late') && Number(props.data.totals.late) > 0 && [t('late'), props.data.totals.late],
    on('previous_due') && Number(props.data.student.previous_due) > 0 && [t('previous'), props.data.student.previous_due],
    on('paid') && [t('paid'), props.data.totals.paid, true],
    Number(props.data.totals.change) > 0 && [t('change'), props.data.totals.change],
    on('remaining_due') && !props.data.student.remaining_items?.length && Number(props.data.student.remaining_due) > 0 && [t('remaining'), props.data.student.remaining_due],
    on('advance') && Number(props.data.student.advance) > 0 && [t('advance'), props.data.student.advance],
].filter(Boolean))
// half A4 puts two receipts on a page: the chosen copies are paired
const sheets = computed(() => {
    const copies = props.copies ?? s.value.copies
    if (thermal.value || s.value.separate) return copies.map((c) => [c])
    if (s.value.paper === 'half') { const out = []; for (let i = 0; i < copies.length; i += 2) out.push(copies.length === 1 ? [copies[0], copies[0]] : copies.slice(i, i + 2)); return out }
    return [copies]
})
// several copies on A4 stand side by side on a lying sheet, so they share one page
const side = computed(() => s.value.paper === 'a4' && !s.value.separate && sheets.value[0].length > 1)
</script>

<template>
    <div class="receipts" :style="{ '--fs': s.font + 'px', '--bd': borderCss, '--cw': s.col_amount + '%', '--pw': s.col_period + '%', ...(s.paper === 'custom' ? { '--w': s.custom_w + 'mm', '--h': s.custom_h + 'mm' } : {}) }" :class="[`paper-${s.paper}`, thermal && 'thermal', side && 'side', side && sheets[0].length > 2 && 'three']" :lang="s.language === 'bn' ? 'bn' : 'en'">
        <div v-for="(sheet, n) in sheets" :key="n" class="sheet">
            <section v-for="(copy, c) in sheet" :key="c" class="copy">
                <div v-if="data.cancelled" class="mark">CANCELLED</div>
                <div v-else-if="duplicate" class="mark">DUPLICATE</div>
                <header>
                    <img v-if="s.header.logo && school.logo" :src="school.logo" alt="" class="logo">
                    <div class="who">
                        <h1 v-if="s.header.name">{{ school.name }}</h1>
                        <p v-if="s.header.address && school.address">{{ school.address }}</p>
                        <p>
                            <span v-if="s.header.eiin && s.eiin">EIIN: {{ s.eiin }} </span>
                            <span v-if="s.header.phone && school.phone">☎ {{ school.phone }}&nbsp;&nbsp;</span>
                            <span v-if="s.header.email && school.email">✉ {{ school.email }}</span>
                        </p>
                        <p v-if="s.header.custom && s.header_text">{{ s.header_text }}</p>
                    </div>
                </header>
                <div class="title"><b>{{ t('receipt') }}</b><span>{{ title(copy) }}</span></div>
                <div class="meta"><span>{{ t('number') }}: <b>{{ data.number }}</b></span><span>{{ t('date') }}: <b>{{ data.date }}</b></span></div>
                <div class="who-row">
                    <dl><template v-for="[k, l, v] in info" :key="l"><dt>{{ l }}</dt><dd>{{ v }}</dd></template></dl>
                    <img v-if="on('photo') && data.student.photo" :src="data.student.photo" alt="" class="photo">
                </div>
                <table v-if="on('breakdown')">
                    <thead><tr><th>{{ t('head') }}</th><th v-if="!thermal && on('period')">{{ t('period') }}</th><th v-if="!thermal && some('amount')" class="n">{{ t('fee') }}</th><th v-if="!thermal && on('waiver') && some('waiver')" class="n">{{ t('waiver') }}</th><th v-if="!thermal && on('discount') && some('discount')" class="n">{{ t('discount') }}</th><th v-if="!thermal && on('late') && some('late')" class="n">{{ t('late') }}</th><th class="n">{{ t('paidcol') }}</th></tr></thead>
                    <tbody><tr v-for="(i, k) in data.items" :key="k">
                        <td>{{ label(i.label, i.label_bn) }}<small v-if="thermal && on('period') && i.period">{{ i.period }}</small></td><td v-if="!thermal && on('period')">{{ i.period }}</td>
                        <td v-if="!thermal && some('amount')" class="n">{{ i.amount ? money(i.amount) : '' }}</td><td v-if="!thermal && on('waiver') && some('waiver')" class="n">{{ Number(i.waiver) ? money(i.waiver) : '' }}</td>
                        <td v-if="!thermal && on('discount') && some('discount')" class="n">{{ Number(i.discount) ? money(i.discount) : '' }}</td><td v-if="!thermal && on('late') && some('late')" class="n">{{ Number(i.late) ? money(i.late) : '' }}</td>
                        <td class="n">{{ money(Number(i.paid) + Number(i.late || 0)) }}</td></tr></tbody>
                </table>
                <p v-else-if="on('period')" class="line">{{ t('period') }}: {{ [...new Set(data.items.map((i) => i.period).filter(Boolean))].join(', ') }}</p>
                <div class="sums"><div v-for="[l, v, strong] in sums" :key="l" :class="strong && 'strong'"><span>{{ l }}</span><b>{{ money(v) }}</b></div></div>
                <table v-if="on('remaining_due') && data.student.remaining_items?.length" class="left">
                    <thead><tr><th>{{ t('dueUnder') }}</th><th v-if="!thermal">{{ t('period') }}</th><th class="n">{{ t('total') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="(i, k) in data.student.remaining_items" :key="k"><td>{{ label(i.label, i.label_bn) }}<small v-if="thermal">{{ i.period }}</small></td><td v-if="!thermal">{{ i.period }}</td><td class="n">{{ money(i.amount) }}</td></tr>
                        <tr v-if="Number(data.student.remaining_late)"><td :colspan="thermal ? 1 : 2">{{ t('late') }}</td><td class="n">{{ money(data.student.remaining_late) }}</td></tr>
                        <tr><th :colspan="thermal ? 1 : 2">{{ t('remaining') }}</th><th class="n">{{ money(data.student.remaining_due) }}</th></tr>
                    </tbody>
                </table>
                <p v-if="['en', 'both'].includes(s.words)" class="line">{{ data.words_en }}</p>
                <p v-if="['bn', 'both'].includes(s.words)" class="line" lang="bn">{{ data.words_bn }}</p>
                <p v-if="(on('method') || copy === 'bank') && data.payments.length" class="line">{{ t('method') }}:
                    <span v-for="(p, k) in data.payments" :key="k">{{ k ? '; ' : '' }}{{ label(p.name, p.name_bn) }} {{ money(p.amount) }}<template v-if="(on('transaction') || copy === 'bank') && p.reference"> ({{ p.reference }})</template></span></p>
                <p v-if="copy === 'office'" class="line small">{{ data.verify }}</p>
                <p class="line small"><span v-if="on('collector')">{{ t('collector') }}: {{ data.student.collector }}. </span><span v-if="on('datetime')">{{ data.student.at }}</span></p>
                <footer>
                    <div v-if="s.qr" class="qr"><QrcodeVue :value="data.verify" :size="thermal ? 80 : 64" render-as="svg" :margin="0" /><small>{{ t('verify') }}</small></div>
                    <p v-if="s.footer" class="note">{{ s.footer }}</p>
                    <div class="signs">
                        <template v-for="(on_, who) in s.signatures" :key="who"><div v-if="on_" class="sign"><img v-if="frame.signatures[who]" :src="frame.signatures[who]" alt=""><span>{{ t(who === 'head' ? 'headsign' : who) }}</span><small v-if="who === 'cashier' && on('collector')">{{ data.student.collector }}</small></div></template>
                    </div>
                </footer>
            </section>
        </div>
    </div>
</template>

<style>
.receipts { color: #111; font: var(--fs, 12px)/1.35 'Figtree', Arial, 'Noto Sans Bengali', sans-serif; }
.receipts .sheet { background: #fff; width: 210mm; margin: 0 auto 16px; padding: 8mm; box-shadow: 0 2px 12px rgb(0 0 0 / .15); box-sizing: border-box; }
.receipts.paper-a5 .sheet { width: 148mm; padding: 6mm; }
.receipts.paper-custom .sheet { width: var(--w, 210mm); min-height: var(--h, 148mm); padding: 5mm; }
.receipts.paper-t80 .sheet { width: 80mm; padding: 3mm; }
.receipts.paper-t58 .sheet { width: 58mm; padding: 2mm; font-size: 10px; }
.receipts .copy { position: relative; overflow: hidden; break-inside: avoid; }
.receipts .copy + .copy { margin-top: 6mm; padding-top: 6mm; border-top: 1px dashed #999; }
.receipts.paper-half .copy { min-height: 134mm; }
.receipts .mark { position: absolute; inset: 40% 0 auto; text-align: center; font-size: 46px; font-weight: 800; letter-spacing: 6px; color: rgb(200 20 20 / .18); transform: rotate(-24deg); pointer-events: none; }
.receipts.thermal .mark { font-size: 26px; }
.receipts header { display: flex; gap: 10px; align-items: center; justify-content: center; text-align: center; }
.receipts.thermal header { flex-direction: column; gap: 2px; }
.receipts .logo { height: 48px; width: 48px; object-fit: contain; }
.receipts h1 { margin: 0; font-size: 18px; font-weight: 700; }
.receipts.thermal h1 { font-size: 13px; }
.receipts p { margin: 0; }
.receipts .title { display: flex; justify-content: space-between; border-block: 1px solid #333; margin: 6px 0; padding: 2px 0; text-transform: uppercase; letter-spacing: .5px; }
.receipts .meta { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px; }
.receipts .who-row { display: flex; justify-content: space-between; gap: 8px; margin: 6px 0; }
.receipts dl { display: grid; grid-template-columns: auto 1fr auto 1fr; gap: 1px 8px; margin: 0; flex: 1; }
.receipts.thermal dl, .receipts.paper-a5 dl { grid-template-columns: auto 1fr; }
.receipts dt { color: #555; } .receipts dd { margin: 0; font-weight: 600; }
.receipts .photo { height: 64px; width: 54px; object-fit: cover; border: 1px solid #999; }
.receipts table { width: 100%; border-collapse: collapse; margin: 4px 0; }
.receipts th:nth-child(2), .receipts td:nth-child(2) { max-width: var(--pw, 22%); }
.receipts th.n, .receipts td.n { width: var(--cw, 22%); }
.receipts .copy { border: var(--bd, 0); padding: 3mm; }
.receipts th, .receipts td { border: 1px solid #888; padding: 2px 5px; text-align: left; vertical-align: top; }
.receipts.thermal th, .receipts.thermal td { border-width: 0 0 1px; border-style: dashed; padding: 2px 0; }
.receipts td small { display: block; color: #555; }
.receipts .n { text-align: right; font-variant-numeric: tabular-nums; }
.receipts .sums { margin-left: auto; max-width: 75mm; }
.receipts .sums div { display: flex; justify-content: space-between; gap: 12px; }
.receipts .sums .strong { border-block: 1px solid #333; font-size: 1.15em; font-weight: 700; margin: 2px 0; }
.receipts .line { margin-top: 3px; } .receipts .small { color: #555; font-size: .9em; }
.receipts footer { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; margin-top: 10px; }
.receipts .qr { text-align: center; font-size: 8px; }
.receipts .note { flex: 1; min-width: 40mm; white-space: pre-line; font-size: .9em; color: #333; }
.receipts .signs { display: flex; gap: 18px; margin-left: auto; }
.receipts .sign { display: flex; flex-direction: column; align-items: center; min-width: 26mm; }
.receipts .sign img { max-height: 36px; max-width: 34mm; }
.receipts .sign span { border-top: 1px solid #333; padding: 1px 8px 0; margin-top: 4px; }
.receipts.side .sheet { display: flex; width: 297mm; padding: 7mm; }
.receipts.side .copy { flex: 1 1 0; min-width: 0; display: flex; flex-direction: column; padding: 0 4mm; }
.receipts.side .copy + .copy { margin: 0; padding-top: 0; border-top: 0; border-left: 1px dashed #999; }
.receipts.side dl { grid-template-columns: auto 1fr; }
.receipts.side footer { margin-top: auto; padding-top: 8mm; }
.receipts.side .sums { max-width: none; width: 100%; }
.receipts.side.three { font-size: 10px; }
.receipts.side.three h1 { font-size: 14px; }
.receipts.side.three th, .receipts.side.three td { padding: 1px 3px; }
@media print {
    .receipts.side .sheet { width: auto; min-height: 190mm; padding: 0; }
    .receipts .sheet { width: auto; margin: 0; padding: 0; box-shadow: none; break-after: page; }
    .receipts .sheet:last-child { break-after: auto; }
}
</style>
