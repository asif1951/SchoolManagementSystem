<script setup>
import Frame from '@/Components/Library/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { computed, ref } from 'vue'
import { useLibFilters } from '@/library/filters'
import { KIND, input, label, money, panel, plain, primary } from '@/library/ui'

const props = defineProps({ scope: String, report: String, list: Object, title: String, columns: Array, page: Object, rows: Array, summary: Object, filters: Object })
const f = useLibFilters('lib.reports', { scope: props.scope, report: props.report }, props.filters)
const tabs = computed(() => Object.entries(props.list).map(([k, n]) => ({ label: n, href: route('lib.reports', { scope: props.scope, report: k }), active: k === props.report })))
const data = computed(() => props.page ? props.page.data : props.rows)
const sheet = ref(null)

const show = (c, v) => {
    if (v === null || v === undefined || v === '') return ''
    if (c.type === 'money') return money(v)
    if (c.type === 'int') return Number(v).toLocaleString()
    return KIND[v] || (c.key === 'status' || c.key === 'kind' ? String(v) : v)
}
const query = computed(() => new URLSearchParams(Object.fromEntries(Object.entries(f).filter(([k, v]) => v !== '' && ['search', 'from', 'to'].includes(k)))).toString())
const exportUrl = computed(() => route('lib.reports.export', { scope: props.scope, report: props.report }) + '?' + query.value)

// print / save as PDF: only the report, in its own window
const print = () => {
    const w = window.open('', '_blank')
    if (!w) return
    const range = f.from || f.to ? `${f.from || '…'} to ${f.to || '…'}` : 'All dates'
    w.document.write(`<html><head><title>${props.title}</title><style>body{font:12px sans-serif;margin:24px}h1{font-size:18px;margin:0}p{color:#555;margin:2px 0 12px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:4px 6px}th{background:#eee;text-align:left}.r{text-align:right}</style></head><body><h1>${props.title}</h1><p>${range}</p>${sheet.value.innerHTML}</body></html>`)
    w.document.close(); w.focus(); w.print()
}
</script>

<template>
    <Frame :scope="scope" title="Reports" :subtitle="title" :tabs="tabs">
        <template #actions><a :href="exportUrl" :class="plain">Excel (CSV)</a><button type="button" :class="primary" @click="print">Print / PDF</button></template>

        <section :class="[panel, 'mb-3 grid grid-cols-2 gap-3 p-4 md:grid-cols-4']">
            <div class="col-span-2"><label :class="label" for="rs">Search</label><input id="rs" v-model="f.search" type="search" :class="input" /></div>
            <div><label :class="label" for="rf">From</label><input id="rf" v-model="f.from" type="date" :class="input" /></div><div><label :class="label" for="rt">To</label><input id="rt" v-model="f.to" type="date" :class="input" /></div>
        </section>

        <div v-if="Object.keys(summary).length" class="mb-3 flex flex-wrap gap-3">
            <div v-for="(v, k) in summary" :key="k" :class="[panel, 'px-4 py-3']"><p class="text-xs text-slate-500">{{ k }}</p><p class="text-lg font-semibold tabular-nums">{{ v[0] === 'money' ? money(v[1]) : Number(v[1]).toLocaleString() }}</p></div>
        </div>

        <div :class="[panel, 'overflow-x-auto']">
            <div ref="sheet">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800/50"><tr><th v-for="c in columns" :key="c.key" :class="['px-3 py-2', c.type === 'money' || c.type === 'int' ? 'r text-right' : '']">{{ c.label }}</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <tr v-for="(r, i) in data" :key="i" :class="['whitespace-nowrap', r.bold ? 'font-semibold' : '']">
                            <td v-for="c in columns" :key="c.key" :class="['px-3 py-2', c.type === 'money' || c.type === 'int' ? 'r text-right tabular-nums' : '', c.type === 'money' && r[c.key] < 0 ? 'text-red-600' : '']">{{ show(c, r[c.key]) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="!data.length" class="px-4 py-10 text-center text-sm text-slate-500">Nothing in this report for the chosen dates.</p>
        </div>
        <Pager v-if="page" :page="page" />
    </Frame>
</template>
