<script setup>
// a colour with a picker and a hex box; "none" when the property may be empty
const props = defineProps({ modelValue: { type: String, default: '' }, label: { type: String, required: true }, optional: { type: Boolean, default: false } })
const emit = defineEmits(['update:modelValue'])

const typed = (v) => {
    const c = v.trim().toLowerCase()
    if (/^#([0-9a-f]{6}|[0-9a-f]{8})$/.test(c) || (c === '' && props.optional)) emit('update:modelValue', c)
}
</script>

<template>
    <div>
        <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">{{ label }}</span>
        <div class="flex items-center gap-1.5">
            <input type="color" :value="(modelValue || '#ffffff').slice(0, 7)" :aria-label="label" class="h-8 w-9 flex-none cursor-pointer rounded border border-slate-300 bg-white p-0.5 dark:border-slate-700 dark:bg-slate-900" @input="emit('update:modelValue', $event.target.value + (modelValue.length === 9 ? modelValue.slice(7) : ''))" />
            <input type="text" :value="modelValue" :placeholder="optional ? 'none' : '#000000'" maxlength="9" :aria-label="label + ' code'" class="h-8 w-full min-w-0 rounded-md border border-slate-300 bg-white px-2 font-mono text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" @change="typed($event.target.value)" />
            <button v-if="optional && modelValue" type="button" class="flex-none text-xs text-slate-500 hover:text-red-600" title="Remove colour" @click="emit('update:modelValue', '')">✕</button>
        </div>
    </div>
</template>
