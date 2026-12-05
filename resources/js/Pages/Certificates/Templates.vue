<script setup>
import Frame from '@/Components/Certificates/Frame.vue'
import CardFace from '@/Components/IdCards/CardFace.vue'
import Pager from '@/Components/Pager.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useFilters } from '@/composables/useFilters'
import { THEMES, preset, sample } from '@/certificates/core'
import { input, label, panel, select, small } from '@/certificates/ui'

const props = defineProps({ templates: { type: Object, required: true }, filters: { type: Object, required: true }, types: { type: Array, required: true }, school: { type: Object, required: true } })

const filters = useFilters('certs.templates.index', props.filters)
const chosen = ref(props.filters.type || props.types[0]?.id || '')
const type = computed(() => props.types.find((t) => t.id === Number(chosen.value)) || props.types[0])
const orientation = ref('landscape')
const ready = computed(() => THEMES.map((t) => ({ ...t, layout: preset(t.key, orientation.value) })))
const datas = computed(() => new Map(props.types.map((t) => [t.id, sample(t, props.school)])))
const dataFor = (id) => datas.value.get(id) || datas.value.get(props.types[0]?.id) || {}
const scaleOf = (layout) => (layout.orientation === 'portrait' ? 0.2 : 0.22)

const copy = (t) => router.post(route('certs.templates.copy', t.id), {}, { preserveScroll: true, preserveState: true })
const makeDefault = (t) => router.post(route('certs.templates.default', t.id), {}, { preserveScroll: true, preserveState: true })
const remove = (t) => { if (confirm(`Delete the template "${t.name}"? Certificates already issued keep their look.`)) router.delete(route('certs.templates.destroy', t.id), { preserveScroll: true, preserveState: true }) }
</script>

<template>
    <Frame title="Certificate Template Setup" subtitle="Start from a ready-made design, change anything on it and save it as your own.">
        <section :class="[panel, 'mb-4 grid grid-cols-1 gap-3 p-4 sm:grid-cols-2']">
            <div><label :class="label" for="ms">Search saved templates</label><input id="ms" v-model="filters.search" type="search" :class="input" /></div>
            <div><label :class="label" for="mt">Certificate type</label><select id="mt" v-model="filters.type" :class="select"><option value="">All types</option><option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option></select></div>
        </section>

        <section class="mb-8">
            <h2 class="mb-3 text-sm font-semibold">Saved templates</h2>
            <p v-if="!templates.data.length" class="rounded-lg border border-dashed border-slate-300 px-4 py-8 text-center text-sm text-slate-500 dark:border-slate-700">No saved template {{ filters.search || filters.type ? 'matches' : 'yet. Pick a ready-made one below to begin' }}.</p>
            <div v-else class="flex flex-wrap justify-center gap-4 sm:justify-start">
                <article v-for="t in templates.data" :key="t.id" :class="[panel, 'flex max-w-full flex-col items-center gap-2 p-3']">
                    <Link :href="route('certs.templates.edit', t.id)" class="block max-w-full overflow-hidden shadow-lg transition hover:-translate-y-0.5" :aria-label="'Edit ' + t.name"><CardFace :layout="t.layout" :data="dataFor(t.type_id)" :scale="scaleOf(t.layout)" /></Link>
                    <div class="text-center"><div class="text-sm font-semibold">{{ t.name }} <span v-if="t.is_default" class="ml-1 rounded bg-brand-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-brand-800">Default</span></div><div class="text-xs text-slate-500">{{ t.type }} · changed {{ t.updated }}</div></div>
                    <div class="flex flex-wrap justify-center gap-1.5">
                        <Link :href="route('certs.templates.edit', t.id)" :class="small">Edit</Link>
                        <button type="button" :class="small" @click="copy(t)">Copy</button>
                        <button v-if="!t.is_default" type="button" :class="small" @click="makeDefault(t)">Make default</button>
                        <button type="button" :class="[small, 'text-red-700']" @click="remove(t)">Delete</button>
                    </div>
                </article>
            </div>
            <Pager :page="templates" />
        </section>

        <section v-if="type">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <h2 class="text-sm font-semibold">Ready-made designs for</h2>
                <select v-model="chosen" aria-label="Type for the new design" :class="[select, '!w-auto']"><option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option></select>
                <span class="ml-auto flex gap-1"><button v-for="o in ['landscape', 'portrait']" :key="o" type="button" :class="[small, 'capitalize', orientation === o ? '!border-brand-700 !bg-brand-700 text-white' : '']" @click="orientation = o">{{ o }}</button></span>
            </div>
            <div class="flex flex-wrap justify-center gap-4 sm:justify-start">
                <Link v-for="t in ready" :key="t.key + orientation" :href="route('certs.templates.create', { type: type.id, preset: t.key, orientation })" :class="[panel, 'group flex max-w-full flex-col items-center gap-2 p-3 hover:border-brand-500']">
                    <div class="max-w-full overflow-hidden shadow-lg transition group-hover:-translate-y-0.5"><CardFace :layout="t.layout" :data="dataFor(type.id)" :scale="scaleOf(t.layout)" /></div>
                    <span class="text-sm font-semibold">{{ t.name }}</span>
                    <span class="text-xs text-brand-700 dark:text-brand-300">Customize →</span>
                </Link>
            </div>
        </section>
        <p v-else class="text-sm text-slate-500">Add a certificate type first.</p>
    </Frame>
</template>
