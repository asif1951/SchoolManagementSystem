<script setup>
/**
 * The fee memo exactly as it prints: A4 lying down, the office copy on the left and the student copy on the right.
 * Only presentation: every figure comes from the receipt as it was saved. Used by the receipt page and the settings preview.
 */
import { computed } from 'vue'

const props = defineProps({ data: Object, frame: Object, duplicate: Boolean, copies: { type: Array, default: null } })
const school = computed(() => props.frame.school)

const NAMES = { office: 'Office Copy', student: 'Student Copy', bank: 'Bank Copy' }
const shown = computed(() => {
    const chosen = props.copies ?? props.frame.settings.copies
    return Object.keys(NAMES).filter((c) => chosen.includes(c))
})

const number = (v) => Number(v || 0)
// whole taka as "300", anything with paisa as "300.50"
const money = (v) => number(v).toLocaleString('en-IN', { minimumFractionDigits: Number.isInteger(number(v)) ? 0 : 2, maximumFractionDigits: 2 })

// every fee head of the school, with what was charged under it here; anything else on the receipt follows
const lines = computed(() => {
    const rows = new Map((props.frame.heads ?? []).map((name) => [name, 0]))
    for (const i of props.data.items) rows.set(i.label, (rows.get(i.label) ?? 0) + number(i.paid) + number(i.discount))

    return [...rows]
})
const sums = computed(() => {
    const t = props.data.totals
    const fee = number(t.fee) + number(t.advance_in) + number(t.discount)

    return [
        ['Total Fee', fee, true],
        // the school keeps no fine for absence, so nothing is ever charged under it
        ['Absent Fine', 0],
        ['Late Fine', number(t.late)],
        ['Gross Total', fee + number(t.late), true],
        ['Remission', number(t.discount)],
        ['Total Received', number(t.paid), true],
    ]
})
const reference = computed(() => props.data.payments.map((p) => p.reference).filter(Boolean).join(', '))
const date = computed(() => String(props.data.date).slice(0, 10).split('-').reverse().join('/'))
// "January 2027" reads "January, 2027"
const month = computed(() => [...new Set(props.data.items.map((i) => i.period).filter(Boolean))]
    .map((p) => p.replace(/^([A-Za-z]+) (\d{4})$/, '$1, $2')).join('; '))
const words = computed(() => `${String(props.data.words_en).replace(/^Taka /, '').replace(/ Only$/, '')} Taka`)

// each row of the heading: label, value and the share of the width it takes
const info = computed(() => {
    const s = props.data.student

    return [
        [['Transaction No', reference.value, 34], ['Memo No', props.data.number, 39], ['Date', date.value, 27]],
        [['Name', s.name, 47], ['Student ID', s.student_id, 40], ['Roll', s.roll, 13]],
        [['Class', [s.class, s.group].filter(Boolean).join(', '), 37], ['Section', s.section, 21], ['Month', month.value, 42]],
    ]
})
</script>

<template>
    <div class="memo">
        <div class="sheet">
            <section v-for="copy in shown" :key="copy" class="copy" :class="lines.length > 17 && 'long'">
                <div v-if="data.cancelled" class="mark">CANCELLED</div>
                <div v-else-if="duplicate" class="mark">DUPLICATE</div>

                <header>
                    <span class="logo"><img v-if="school.logo" :src="school.logo" alt=""><template v-else>LOGO</template></span>
                    <h1>{{ school.name }}</h1>
                    <p class="doc">Student Fees Memo</p>
                    <p class="which">{{ NAMES[copy] }}</p>
                </header>

                <div class="body">
                    <div v-for="(row, r) in info" :key="r" class="row">
                        <span v-for="[label, value, width] in row" :key="label" :style="{ width: width + '%' }">{{ label }} : {{ value }}</span>
                    </div>

                    <table class="plain">
                        <colgroup><col class="c-sl"><col><col class="c-tk"></colgroup>
                        <thead><tr><th class="sl">SL No</th><th>Particular</th><th class="tk">Tk</th></tr></thead>
                        <tbody>
                            <tr v-for="([name, amount], k) in lines" :key="name"><td class="sl">{{ k + 1 }}</td><td>{{ name }}</td><td class="tk">{{ money(amount) }}</td></tr>
                        </tbody>
                    </table>

                    <div class="totals">
                        <div class="due"><span>Total Due</span><span>{{ money(data.student.remaining_due) }}</span></div>
                        <div class="sums">
                            <div v-for="[label, value, strong] in sums" :key="label"><span>{{ label }}</span><span :class="strong && 'strong'">{{ money(value) }}</span></div>
                        </div>
                    </div>

                    <div class="words"><span>In Words</span><span>{{ words }}</span></div>
                </div>

                <footer>
                    <div class="signs">
                        <div class="sign"><span>Student's Signature</span></div>
                        <div class="sign"><img v-if="frame.signatures.cashier" :src="frame.signatures.cashier" alt=""><span>Official's Signature</span></div>
                    </div>
                    <p class="by">Generated By : SoftNiiq</p>
                </footer>
            </section>
        </div>
    </div>
</template>

<style>
.memo { color: #111; font: 13px/1.3 Arial, Helvetica, 'Noto Sans Bengali', sans-serif; }
.memo .sheet { display: flex; box-sizing: border-box; width: 297mm; min-height: 210mm; margin: 0 auto 16px; padding: 10mm; background: #fff; box-shadow: 0 2px 12px rgb(0 0 0 / .15); }
/* two copies to a page: each takes one half, also when only one is printed */
.memo .copy { position: relative; flex: 1 1 0; min-width: 0; max-width: 50%; padding: 0 8mm; }
.memo .copy:first-child { padding-left: 0; }
.memo .copy:last-child:not(:first-child) { padding-right: 0; }
.memo .copy + .copy { border-left: 2px dotted #bbb; }
.memo .mark { position: absolute; inset: 42% 0 auto; z-index: 1; text-align: center; font-size: 46px; font-weight: 800; letter-spacing: 6px; color: rgb(200 20 20 / .18); transform: rotate(-24deg); pointer-events: none; }
.memo p { margin: 0; }
.memo header, .memo .sign, .memo .by { text-align: center; }
.memo header { position: relative; min-height: 62px; margin-bottom: 8px; padding: 0 64px; font-family: 'Times New Roman', Georgia, 'Noto Serif Bengali', serif; font-weight: 700; }
.memo .logo { position: absolute; top: 6px; left: 0; display: flex; align-items: center; justify-content: center; width: 58px; height: 58px; overflow: hidden; border: 1px solid #999; border-radius: 50%; color: #888; font: 400 11px Arial, sans-serif; }
.memo .logo img { width: 100%; height: 100%; object-fit: contain; }
.memo h1 { margin: 0; font: inherit; font-size: 22px; line-height: 1.2; }
.memo .doc { font-size: 17px; line-height: 1.35; }
.memo .which { font-size: 15px; line-height: 1.35; }
.memo .body { border: 1px solid #999; }
.memo .row { display: flex; border-bottom: 1px solid #999; }
.memo .row > span { box-sizing: border-box; min-width: 0; padding: 2px 6px; font-size: 11px; overflow-wrap: anywhere; }
.memo .row > span + span { border-left: 1px solid #999; }
.memo table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.memo .c-sl, .memo .c-tk { width: 13%; }
.memo th, .memo td { border: solid #999; border-width: 0 0 1px; padding: 1.5px 7px; text-align: left; font-weight: 400; overflow-wrap: anywhere; }
.memo th + th, .memo td + td { border-left-width: 1px; }
.memo thead th, .memo .words > span:first-child { background: #e6e6e6; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.memo th.sl, .memo td.sl { text-align: center; }
.memo th.tk, .memo td.tk { text-align: right; font-variant-numeric: tabular-nums; }
.memo .totals { display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #999; }
.memo .due { display: flex; flex-direction: column; width: 21%; margin-left: 17%; border: 1px solid #999; text-align: center; }
.memo .due span { padding: 1px 4px; }
.memo .due span + span { border-top: 1px solid #999; }
.memo .sums { flex: 1; }
.memo .sums > div { display: flex; justify-content: flex-end; }
.memo .sums span:first-child { padding: 1px 8px; white-space: nowrap; }
/* the figures stand under the Tk column */
.memo .sums span:last-child { box-sizing: border-box; flex: 0 0 34.2%; max-width: 62px; padding: 1px 7px; border-left: 1px solid #999; border-bottom: 1px solid #999; text-align: right; font-variant-numeric: tabular-nums; }
.memo .sums > div:last-child span:last-child { border-bottom: 0; }
.memo .sums .strong { font-weight: 700; }
.memo .words { display: flex; }
.memo .words > span { padding: 3px 8px; }
.memo .words > span:first-child { flex: 0 0 25%; border-right: 1px solid #999; box-sizing: border-box; }
.memo footer { padding-top: 9mm; }
.memo .signs { display: flex; justify-content: space-between; align-items: flex-end; padding: 0 16px; font-family: 'Times New Roman', Georgia, serif; font-weight: 700; }
.memo .sign { display: flex; flex-direction: column; align-items: center; }
.memo .sign img { max-width: 34mm; max-height: 36px; }
.memo .by { margin-top: 5mm; color: #666; font-size: 11px; }
/* many fee heads: tighter rows keep both copies on the one page */
.memo .long th, .memo .long td { padding-block: 0; font-size: 10px; line-height: 1.2; }
.memo .long .sums span { padding-block: 0; font-size: 12px; }
.memo .long footer { padding-top: 8mm; }
.memo .long .by { margin-top: 2mm; }
@media print {
    .memo .sheet { width: auto; min-height: 0; margin: 0; padding: 0 3mm; box-shadow: none; }
}
</style>
