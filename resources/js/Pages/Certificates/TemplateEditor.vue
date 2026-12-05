<script setup>
import Designer from '@/Components/Design/Designer.vue'
import { THEMES, fieldGroups, fillWords, preset, sample } from '@/certificates/core'

const props = defineProps({
    design: { type: Object, default: null },
    type: { type: Object, required: true },
    preset: { type: String, default: '' },
    orientation: { type: String, default: 'landscape' },
    school: { type: Object, required: true },
    can: { type: Object, default: () => ({}) },
    errors: { type: Object, default: () => ({}) },
})

const type = props.type
const kit = {
    title: 'Design Certificate', noun: 'certificate', badge: type.name, label: type.name, saveText: 'Save template', twoSided: false, minZoom: 0.25,
    qrNote: 'On an issued certificate the code opens its online copy, so anyone can check it is genuine.',
    themes: THEMES, fields: fieldGroups(type.audience),
    preset: (key, orientation) => preset(key, orientation),
    sample: (school) => sample(type, school),
    people: (q) => [window.route('certs.people'), { params: { type: type.id, q } }],
    person: (p, school) => ({ ...p, data: { ...p.data, body: fillWords(type.body, { ...sample(type, school), ...p.data }) } }),
    body: (name, layout) => ({ name, type_id: type.id, layout }),
    routes: { index: 'certs.templates.index', store: 'certs.templates.store', update: 'certs.templates.update', upload: 'certs.templates.upload' },
}
</script>

<template>
    <Designer v-bind="$props" :kit="kit" />
</template>
