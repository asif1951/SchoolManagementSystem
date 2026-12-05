<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { requestFit, watchFonts } from '@/idcards/fit'

// a line of text that, when asked to, gets smaller until it fits its box
const props = defineProps({ el: { type: Object, required: true }, value: { type: String, default: '' }, css: { type: Object, required: true } })
const span = ref(null)

const job = () => (span.value ? { node: span.value, size: props.el.size, shrink: props.el.shrink } : null)
let stop = null

onMounted(() => { stop = watchFonts(job); requestFit(job) })
onBeforeUnmount(() => stop?.())
watch(() => [props.value, props.el.size, props.el.shrink, props.el.wrap, props.el.w, props.el.h, props.el.font, props.el.weight, props.el.letterSpacing, props.el.uppercase, props.el.italic, props.el.lineHeight, props.el.bg], () => requestFit(job), { flush: 'post' })
</script>

<template>
    <div :style="css">
        <span ref="span" :style="{ display: 'block', width: '100%', overflow: 'hidden', flex: 'none', whiteSpace: el.shrink && !el.wrap && !value.includes('\n') ? 'nowrap' : 'pre-wrap', overflowWrap: 'break-word' }">{{ value }}</span>
    </div>
</template>
