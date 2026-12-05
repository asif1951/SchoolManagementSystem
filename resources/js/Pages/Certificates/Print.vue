<script setup>
import CardFace from '@/Components/IdCards/CardFace.vue'
import { Head, Link } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import axios from 'axios'
import { FONT_HREF, size } from '@/idcards/core'
import { usePaper } from '@/certificates/paper'

const props = defineProps({ batch: { type: Object, required: true }, issues: { type: Array, required: true } })

const usable = computed(() => props.issues.filter((i) => !i.void))
const dims = computed(() => size(props.batch.layout))
const { view, scale, sheet } = usePaper(dims)
const busy = ref(false)

const print = async () => {
    busy.value = true
    try {
        await document.fonts?.ready
        await Promise.all([...document.querySelectorAll('.cert-sheet img')].map((img) => img.decode().catch(() => {})))
        window.print()
        axios.post(route('certs.printed', props.batch.id), { ids: usable.value.map((i) => i.id) }).catch(() => {})
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <Head :title="'Certificates — ' + batch.type"><link rel="stylesheet" :href="FONT_HREF" /></Head>

    <div class="cert-print min-h-screen bg-slate-200 text-slate-800">
        <div class="cert-bar top-0 z-10 flex flex-wrap items-center gap-3 border-b border-slate-300 bg-white px-4 py-3 sm:sticky">
            <Link :href="route('certs.report')" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium hover:bg-slate-100">← Report</Link>
            <Link :href="route('certs.issue.create')" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium hover:bg-slate-100">Issue more</Link>
            <span class="text-sm"><b>{{ usable.length }}</b> · {{ batch.type }}</span>
            <button type="button" :disabled="busy || !usable.length" class="ml-auto rounded-md bg-brand-700 px-5 py-2 text-sm font-semibold text-white hover:bg-brand-800 disabled:opacity-50" @click="print">🖨 Print / Download PDF</button>
        </div>
        <p class="cert-bar px-4 pt-3 text-center text-xs text-slate-600">Paper A4, scale <b>100%</b>, “Background graphics” on. To download, choose <b>Save as PDF</b> as the printer.
            <span v-if="issues.length !== usable.length" class="block text-red-700">{{ issues.length - usable.length }} cancelled certificate(s) are left out.</span></p>

        <div class="cert-sheets overflow-x-auto px-3 py-4">
            <p v-if="!usable.length" class="py-20 text-center text-slate-500">There is no valid certificate to print.</p>
            <div v-for="i in usable" :key="i.id" class="cert-sheet mx-auto mb-4 shadow-lg" :style="[sheet, { zoom: view }]">
                <CardFace :layout="batch.layout" :data="i.data" :scale="scale" />
            </div>
        </div>
    </div>
</template>
