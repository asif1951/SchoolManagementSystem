<script setup>
import { InboxIcon } from '@heroicons/vue/24/outline'

defineProps({ text: { type: String, required: true } })
</script>

<template>
    <div class="panel flex flex-col items-center gap-2 !rounded-xl !border-dashed px-4 py-12 text-center">
        <InboxIcon class="h-8 w-8 text-slate-300 dark:text-slate-600" aria-hidden="true" />
        <p class="text-sm text-slate-500 dark:text-slate-400">{{ text }}</p>
        <slot />
    </div>
</template>
