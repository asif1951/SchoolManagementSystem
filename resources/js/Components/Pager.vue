<script setup>
import { Link } from '@inertiajs/vue3'

defineProps({ page: { type: Object, required: true } })
</script>

<template>
    <nav v-if="page.total" class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm" aria-label="Pages">
        <span class="text-slate-500 dark:text-slate-400">{{ page.from }}–{{ page.to }} of {{ page.total }}</span>
        <span v-if="page.last_page > 1" class="flex flex-wrap gap-1">
            <template v-for="(link, i) in page.links" :key="i">
                <span v-if="link.url === null" class="rounded-md border border-slate-200 px-3 py-1.5 text-slate-300 dark:border-slate-800 dark:text-slate-600" v-html="link.label" />
                <Link v-else :href="link.url" preserve-scroll preserve-state :class="['rounded-md border px-3 py-1.5 font-medium', link.active ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800']" v-html="link.label" />
            </template>
        </span>
    </nav>
</template>
