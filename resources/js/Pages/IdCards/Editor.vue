<script setup>
import Designer from '@/Components/Design/Designer.vue'
import { THEMES, TYPES, fieldGroups, preset, sample } from '@/idcards/core'

const props = defineProps({
    design: { type: Object, default: null },
    type: { type: String, required: true },
    preset: { type: String, default: '' },
    orientation: { type: String, default: 'portrait' },
    school: { type: Object, required: true },
    can: { type: Object, default: () => ({}) },
    errors: { type: Object, default: () => ({}) },
})

const type = props.type
const kit = {
    title: 'Design ID Card', noun: 'card', badge: TYPES[type], label: `${TYPES[type]} card`, saveText: 'Save design', twoSided: true, minZoom: 0.35,
    qrNote: "The code holds the school, the person's name, ID and card serial.",
    themes: THEMES, fields: fieldGroups(type),
    preset: (key, orientation) => preset(key, type, orientation),
    sample: (school) => sample(type, school),
    people: (q) => [window.route('idcards.people'), { params: { type, q } }],
    person: (p) => p,
    body: (name, layout) => ({ name, type, layout }),
    routes: { index: 'idcards.designs.index', store: 'idcards.designs.store', update: 'idcards.designs.update', upload: 'idcards.designs.upload' },
}
</script>

<template>
    <Designer v-bind="$props" :kit="kit" />
</template>
