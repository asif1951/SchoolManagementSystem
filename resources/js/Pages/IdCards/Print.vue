<script setup>
import CardFace from '@/Components/IdCards/CardFace.vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { FONT_HREF, size } from '@/idcards/core'

const props = defineProps({
    batch: { type: Object, required: true },
    cards: { type: Array, required: true },
})

const dims = computed(() => size(props.batch.layout))
const hasBack = computed(() => props.batch.layout.back.enabled)
const usable = computed(() => props.cards.filter((c) => !c.void))
const flash = computed(() => usePage().props.flash?.success)

const mode = ref(hasBack.value ? 'pair' : 'front')
const cutLines = ref(false)
// CR80 is the size of a bank card and of the usual card holder; the larger ones keep the same shape
const SIZES = [
    { k: 1, label: 'Standard CR80' },
    { k: 1.15, label: 'Large' },
    { k: 1.3, label: 'Extra large' },
]
const factor = ref(1)
const busy = ref(false)

const mm = computed(() => ({ w: +(dims.value.mmW * factor.value).toFixed(2), h: +(dims.value.mmH * factor.value).toFixed(2) }))
const sizeLabel = (s) => `${s.label} — ${+(dims.value.mmW * s.k).toFixed(1)} × ${+(dims.value.mmH * s.k).toFixed(1)} mm`
// 1 mm is 96/25.4 CSS pixels
const scale = computed(() => (mm.value.w * 96) / 25.4 / dims.value.w)

const GAP = 3
const PAIR_GAP = 8       // between a front and its back, so each is cut out on its own for a card holder
// what fits on an A4 sheet with 7 mm margins
const columns = computed(() => Math.max(1, Math.floor((196 + GAP) / (mm.value.w + GAP))))
const rows = computed(() => Math.max(1, Math.floor((283 + GAP) / (mm.value.h + GAP))))
// a front and its back stand side by side when the page is wide enough, otherwise one under the other
const beside = computed(() => 2 * mm.value.w + PAIR_GAP <= 196)
const pairsPerSheet = computed(() => (beside.value ? rows.value : Math.max(1, Math.floor(rows.value / 2))))

const chunk = (list, n) => Array.from({ length: Math.ceil(list.length / n) }, (_, i) => list.slice(i * n, i * n + n))

const sheets = computed(() => {
    const cards = usable.value
    if (mode.value === 'pvc') {
        return cards.flatMap((c) => [{ side: 'front', items: [c] }, ...(hasBack.value ? [{ side: 'back', items: [c] }] : [])])
    }
    if (mode.value === 'pair') {
        // front and back side by side, with room between them to cut each one out
        return chunk(cards, pairsPerSheet.value).map((items) => ({ side: 'pair', items }))
    }
    return chunk(cards, columns.value * rows.value).flatMap((items) => [
        { side: 'front', items },
        // backs are mirrored left to right, so they land behind their fronts when the sheet is turned on its long edge
        ...(mode.value === 'duplex' ? [{ side: 'back', items, mirror: true }] : []),
    ])
})

const grid = (sheet) => ({
    display: 'grid',
    gridTemplateColumns: `repeat(${mode.value === 'pvc' ? 1 : sheet.side === 'pair' ? (beside.value ? 2 : 1) : columns.value}, ${mm.value.w}mm)`,
    gap: mode.value === 'pvc' ? 0 : sheet.side === 'pair' ? `${GAP}mm ${PAIR_GAP}mm` : `${GAP}mm`,
    justifyContent: 'center', alignContent: 'start',
    direction: sheet.mirror ? 'rtl' : 'ltr',
})
const cell = computed(() => ({ width: mm.value.w + 'mm', height: mm.value.h + 'mm', overflow: 'hidden', direction: 'ltr', outline: cutLines.value && mode.value !== 'pvc' ? '0.2mm dashed #94a3b8' : 'none' }))
const sides = (sheet) => (sheet.side === 'pair' ? sheet.items.flatMap((c) => [[c, 'front'], [c, 'back']]) : sheet.items.map((c) => [c, sheet.side]))

// the page size follows the way of printing
let style = null
const setPage = () => {
    style.textContent = mode.value === 'pvc'
        ? `@page { size: ${mm.value.w}mm ${mm.value.h}mm; margin: 0; }`
        : '@page { size: A4 portrait; margin: 0; }'
}
// on a narrow screen the sheet is shown smaller; paper is not affected
const view = ref(1)
const fitScreen = () => {
    const sheet = mode.value === 'pvc' ? (mm.value.w * 96) / 25.4 : 794
    view.value = Math.min(1, (document.documentElement.clientWidth - 24) / sheet)
}
onMounted(() => { style = document.head.appendChild(document.createElement('style')); setPage(); fitScreen(); window.addEventListener('resize', fitScreen) })
onBeforeUnmount(() => { style?.remove(); window.removeEventListener('resize', fitScreen) })
watch([mode, factor], () => { setPage(); fitScreen() })

const print = async () => {
    busy.value = true
    try {
        await document.fonts?.ready
        await Promise.all([...document.querySelectorAll('.idc-sheets img')].map((i) => i.decode().catch(() => {})))
        await new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done)))     // text has been fitted
        axios.post(route('idcards.printed', props.batch.id), { ids: usable.value.map((c) => c.id) }).catch(() => {})
        window.print()
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <Head :title="'Print ID cards — ' + batch.design_name"><link rel="stylesheet" :href="FONT_HREF" /></Head>

    <div class="idc-print min-h-screen bg-slate-200 text-slate-800">
        <div class="idc-bar top-0 z-10 sm:sticky flex flex-wrap items-center gap-3 border-b border-slate-300 bg-white px-4 py-3">
            <Link :href="route('idcards.history')" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium hover:bg-slate-100">← History</Link>
            <Link :href="route('idcards.create', batch.type)" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium hover:bg-slate-100">Issue more</Link>
            <span class="text-sm"><b>{{ usable.length }}</b> card(s) · {{ batch.design_name }}</span>
            <label class="flex w-full items-center gap-2 text-sm sm:ml-auto sm:w-auto">Layout
                <select v-model="mode" class="h-9 min-w-0 flex-1 rounded-md border border-slate-300 py-0 text-sm">
                    <option v-if="hasBack" value="pair">A4 — front and back side by side (cut apart)</option>
                    <option v-if="hasBack" value="duplex">A4 — both sides (duplex, flip on long edge)</option>
                    <option value="front">A4 — front only</option>
                    <option value="pvc">One card per page (PVC card printer)</option>
                </select>
            </label>
            <label class="flex w-full items-center gap-2 text-sm sm:w-auto">Size
                <select v-model.number="factor" class="h-9 min-w-0 flex-1 rounded-md border border-slate-300 py-0 text-sm"><option v-for="s in SIZES" :key="s.k" :value="s.k">{{ sizeLabel(s) }}</option></select>
            </label>
            <label v-if="mode !== 'pvc'" class="flex items-center gap-1.5 text-sm"><input v-model="cutLines" type="checkbox" class="rounded border-slate-300" /> Cut lines</label>
            <button type="button" :disabled="busy || !usable.length" class="ml-auto rounded-md bg-brand-700 px-5 py-2 text-sm sm:ml-0 font-semibold text-white hover:bg-brand-800 disabled:opacity-50" @click="print">🖨 Print / Save as PDF</button>
        </div>

        <div class="idc-bar px-4 pt-3 text-center text-xs text-slate-600">
            <p v-if="flash" class="mb-1 font-semibold text-green-700" role="status">{{ flash }}</p>
            In the print window choose scale <b>100%</b> (not “fit to page”) and turn <b>Background graphics</b> on.
            <p v-if="cards.length !== usable.length" class="mt-1 text-red-700">{{ cards.length - usable.length }} cancelled card(s) are left out.</p>
        </div>

        <div class="idc-sheets overflow-x-auto px-3 py-4">
            <p v-if="!usable.length" class="py-20 text-center text-slate-500">There is no valid card to print.</p>
            <div v-for="(sheet, i) in sheets" :key="mode + factor + i" :class="['idc-sheet mx-auto mb-4 bg-white shadow', mode === 'pvc' ? 'idc-pvc' : 'idc-a4']" :style="[{ zoom: view }, mode === 'pvc' ? { width: mm.w + 'mm', height: mm.h + 'mm' } : null]">
                <div :style="grid(sheet)">
                    <div v-for="[c, s] in sides(sheet)" :key="c.id + s" :style="cell">
                        <CardFace :layout="batch.layout" :side="s" :data="c.data" :scale="scale" :square="mode === 'pvc'" />
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style>
.idc-a4 { width: 210mm; height: 297mm; padding: 7mm;box-sizing: border-box; overflow: hidden; }
.idc-pvc { overflow: hidden; }
/* on screen, only the sheets in view are drawn */
@media screen {
    .idc-a4 { content-visibility: auto; contain-intrinsic-size: 210mm 297mm; }
}
@media print {
    html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
    .idc-bar { display: none !important; }
    .idc-print, .idc-sheets { background: #fff !important; padding: 0 !important; min-height: 0 !important; overflow: visible !important; }
    .idc-sheet { zoom: 1 !important; margin: 0 auto !important; box-shadow: none !important; break-after: page; }
    .idc-sheet:last-child { break-after: auto; }
    .idc-a4 { height: 296mm; }
}
</style>
