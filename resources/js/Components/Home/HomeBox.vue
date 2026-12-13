<script setup>
defineProps({ title: { type: String, required: true }, icon: { type: String, default: '' } })
</script>

<template>
    <section class="flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <header class="flex items-center gap-2.5 border-b-2 border-[#e8b949] bg-[#12306b] px-4 py-2.5 text-white dark:bg-[#0b1f48]">
            <svg v-if="icon" class="h-4 w-4 shrink-0 text-[#e8b949]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path :d="icon" /></svg>
            <h2 class="truncate text-sm font-bold">{{ title }}</h2>
        </header>
        <slot />
    </section>
</template>
