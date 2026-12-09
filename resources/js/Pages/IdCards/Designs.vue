<script setup>
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import CardFace from '@/Components/IdCards/CardFace.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { FONT_HREF, THEMES, TYPES, preset, sample } from '@/idcards/core'

const props = defineProps({ designs: { type: Object, required: true }, filters: { type: Object, required: true }, school: { type: Object, required: true } })

const filters = useFilters('idcards.designs.index', props.filters)
const type = computed(() => filters.type)
const orientation = ref('portrait')
const data = computed(() => sample(type.value, props.school))
const ready = computed(() => THEMES.map((t) => ({ ...t, layout: preset(t.key, type.value, orientation.value) })))
const scaleOf = (layout) => (layout.orientation === 'landscape' ? 0.28 : 0.3)

const copy = (d) => router.post(route('idcards.designs.copy', d.id), {}, { preserveScroll: true })
const makeDefault = (d) => router.post(route('idcards.designs.default', d.id), {}, { preserveScroll: true })
const remove = (d) => { if (confirm(`Delete the design "${d.name}"? Cards already issued keep their look.`)) router.delete(route('idcards.designs.destroy', d.id), { preserveScroll: true }) }

const small = 'rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800'
</script>

<template>
    <Head title="ID Card Designs"><link rel="stylesheet" :href="FONT_HREF" /></Head>

    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="mx-auto max-w-[1500px] px-3 py-5 sm:px-6 lg:px-8 lg:py-7">
                <nav class="mb-2 text-xs text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">ID Card / <span class="font-medium text-slate-700 dark:text-slate-200">Card Designs</span></nav>
                <header class="mb-4 flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                    <div>
                        <h1 class="text-xl font-semibold text-slate-900 dark:text-white">Card Designs</h1>
                        <p class="mt-1 text-sm text-slate-500">Start from a ready-made design, make it your own and save it.</p>
                    </div>
                    <div class="flex rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900" role="tablist">
                        <button v-for="(n, k) in TYPES" :key="k" type="button" role="tab" :aria-selected="type === k" :class="['rounded-md px-4 py-1.5 text-sm font-medium', type === k ? 'bg-brand-700 text-white' : 'text-slate-600 dark:text-slate-300']" @click="filters.type = k">{{ n }}</button>
                    </div>
                </header>


                <section class="mb-8">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold">Saved designs</h2>
                        <input v-model="filters.search" type="search" placeholder="Search by name…" aria-label="Search saved designs" class="h-9 w-full rounded-md border border-slate-300 bg-white px-3 text-sm sm:w-64 dark:border-slate-700 dark:bg-slate-900" />
                    </div>
                    <p v-if="!designs.data.length" class="rounded-lg border border-dashed border-slate-300 px-4 py-8 text-center text-sm text-slate-500 dark:border-slate-700">{{ filters.search ? 'No design matches.' : `No saved ${TYPES[type].toLowerCase()} design yet. Pick one below to begin.` }}</p>
                    <div v-else class="flex flex-wrap gap-4">
                        <article v-for="d in designs.data" :key="d.id" class="flex flex-col items-center gap-2 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                            <Link :href="route('idcards.designs.edit', d.id)" class="block shadow-lg transition hover:-translate-y-0.5" :aria-label="'Edit ' + d.name"><CardFace :layout="d.layout" :data="data" :scale="scaleOf(d.layout)" /></Link>
                            <div class="text-center"><div class="text-sm font-semibold">{{ d.name }} <span v-if="d.is_default" class="ml-1 rounded bg-brand-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-brand-800">Default</span></div><div class="text-xs text-slate-500">Changed {{ d.updated }}</div></div>
                            <div class="flex flex-wrap justify-center gap-1.5">
                                <Link :href="route('idcards.designs.edit', d.id)" :class="small">Edit</Link>
                                <button type="button" :class="small" @click="copy(d)">Copy</button>
                                <button v-if="!d.is_default" type="button" :class="small" @click="makeDefault(d)">Make default</button>
                                <button type="button" :class="[small, 'text-red-700']" @click="remove(d)">Delete</button>
                            </div>
                        </article>
                    </div>
                    <Pager :page="designs" />
                </section>

                <section>
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-semibold">Ready-made designs</h2>
                        <div class="flex gap-1">
                            <button v-for="o in ['portrait', 'landscape']" :key="o" type="button" :class="[small, 'capitalize', orientation === o ? '!border-brand-700 !bg-brand-700 text-white' : '']" @click="orientation = o">{{ o }}</button>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-4">
                        <Link v-for="t in ready" :key="t.key + orientation + type" :href="route('idcards.designs.create', { type, preset: t.key, orientation })" class="group flex flex-col items-center gap-2 rounded-xl border border-slate-200 bg-white p-4 hover:border-brand-500 dark:border-slate-800 dark:bg-slate-900">
                            <div class="shadow-lg transition group-hover:-translate-y-0.5"><CardFace :layout="t.layout" :data="data" :scale="scaleOf(t.layout)" /></div>
                            <span class="text-sm font-semibold">{{ t.name }}</span>
                            <span class="text-xs text-brand-700 dark:text-brand-300">Customize →</span>
                        </Link>
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
