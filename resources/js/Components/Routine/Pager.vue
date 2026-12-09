<script setup>
/** The page links of a Laravel paginator. Every page is asked from the server, filters kept in the links. */
import { Link } from '@inertiajs/vue3'

defineProps({ page: { type: Object, required: true } })
</script>

<template>
    <div v-if="page.total" class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 px-4 py-3 sm:flex-row dark:border-slate-800">
        <p class="text-sm text-slate-600 dark:text-slate-400">Showing {{ page.from }}–{{ page.to }} of {{ page.total }}</p>
        <nav v-if="page.last_page > 1" class="flex flex-wrap items-center justify-center gap-1" aria-label="Pages">
            <template v-for="(link, i) in page.links" :key="i">
                <span v-if="link.url === null" class="rounded-md border border-slate-200 px-3 py-1.5 text-sm text-slate-300 dark:border-slate-800 dark:text-slate-600" v-html="link.label"></span>
                <Link v-else :href="link.url" preserve-scroll preserve-state :aria-current="link.active ? 'page' : undefined"
                      :class="['rounded-md border px-3 py-1.5 text-sm font-medium', link.active ? 'border-blue-700 bg-blue-700 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800']"
                      v-html="link.label" />
            </template>
        </nav>
    </div>
</template>
