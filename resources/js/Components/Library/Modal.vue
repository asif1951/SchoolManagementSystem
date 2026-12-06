<script setup>
import { panel } from '@/library/ui'

defineProps({ title: { type: String, required: true }, wide: { type: Boolean, default: false } })
defineEmits(['close'])
</script>

<template>
    <div class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-black/50 p-3 sm:items-center" @click.self="$emit('close')">
        <div :class="[panel, 'w-full p-5 shadow-2xl', wide ? 'max-w-3xl' : 'max-w-xl']">
            <h2 class="mb-4 text-lg font-semibold">{{ title }}</h2>
            <slot />
        </div>
    </div>
</template>
