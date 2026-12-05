<script setup>
const props = defineProps({ modelValue: { type: Array, required: true }, all: { type: Object, required: true } })
const emit = defineEmits(['update:modelValue'])
// kept in the order of the list; at least one copy stays chosen
const flip = (key) => {
    const next = Object.keys(props.all).filter((k) => (k === key ? !props.modelValue.includes(k) : props.modelValue.includes(k)))
    if (next.length) emit('update:modelValue', next)
}
</script>

<template>
    <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Copies to print">
        <button v-for="(name, key) in all" :key="key" type="button" :aria-pressed="modelValue.includes(key)"
            class="rounded-full border px-3 py-1 text-xs font-semibold" :class="modelValue.includes(key) ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-300 text-slate-600 dark:border-slate-700 dark:text-slate-300'"
            @click="flip(key)">{{ modelValue.includes(key) ? '✓ ' : '' }}{{ key === 'office' ? 'School copy' : name }}</button>
    </div>
</template>
