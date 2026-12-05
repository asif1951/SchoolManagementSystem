<script setup>
import CardFace from '@/Components/IdCards/CardFace.vue'
import { Head } from '@inertiajs/vue3'
import { computed } from 'vue'
import { FONT_HREF, size } from '@/idcards/core'
import { usePaper } from '@/certificates/paper'

// the online copy: what anyone sees who has the link or scans the code on the sheet
const props = defineProps({ certificate: { type: Object, required: true }, copy: { type: Object, default: null }, schoolName: { type: String, required: true } })

const dims = computed(() => (props.copy ? size(props.copy.layout) : null))
const { view, scale, sheet } = usePaper(dims)
const print = async () => { await document.fonts?.ready; window.print() }
</script>

<template>
    <Head :title="certificate.number"><meta name="robots" content="noindex, nofollow" /><link rel="stylesheet" :href="FONT_HREF" /></Head>

    <div class="cert-print min-h-screen bg-slate-200 text-slate-800">
        <div class="cert-bar border-b border-slate-300 bg-white px-4 py-4">
            <div class="mx-auto flex max-w-4xl flex-wrap items-center gap-3">
                <div class="min-w-0 flex-1">
                    <p class="text-xs text-slate-500">{{ schoolName }} · certificate check</p>
                    <h1 class="text-lg font-semibold">{{ certificate.type }} — {{ certificate.name }}</h1>
                    <p class="text-sm text-slate-600"><span class="font-mono">{{ certificate.number }}</span> · issued {{ certificate.issued }}</p>
                </div>
                <span :class="['rounded-full px-3 py-1 text-sm font-semibold', certificate.void ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800']">{{ certificate.void ? '✕ Cancelled — not valid' : '✓ Genuine and valid' }}</span>
                <button v-if="copy" type="button" class="rounded-md bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800" @click="print">Download / Print</button>
            </div>
        </div>

        <div class="cert-sheets overflow-x-auto px-3 py-4">
            <div v-if="copy" class="cert-sheet mx-auto shadow-lg" :style="[sheet, { zoom: view }]"><CardFace :layout="copy.layout" :data="copy.data" :scale="scale" /></div>
            <p v-else-if="!certificate.void" class="py-16 text-center text-sm text-slate-600">The online copy of this certificate is not shared. The details above are from the school's register.</p>
        </div>
    </div>
</template>
