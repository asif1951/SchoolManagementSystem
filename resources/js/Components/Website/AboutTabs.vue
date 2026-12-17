<script setup>
import { button } from '@/lib/ui'
import { Link } from '@inertiajs/vue3'

defineProps({ active: { type: String, required: true } })

const tabs = [
    { key: 'content', label: 'Main Content', route: 'website-management.about-us' },
    { key: 'sections', label: 'Extra Sections', route: 'website-management.about-us.sections' },
]
</script>

<template>
    <header class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-bold text-slate-900 dark:text-white">About Us</h1>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Everything on the About Us page of your website is managed here.</p>
            </div>
            <a href="/about" target="_blank" rel="noopener" :class="[button, 'inline-flex items-center']">View page</a>
        </div>
        <nav class="flex gap-1 border-b border-slate-200 dark:border-slate-800" aria-label="About Us">
            <Link v-for="tab in tabs" :key="tab.key" :href="route(tab.route)" :aria-current="active === tab.key ? 'page' : undefined"
                  class="-mb-px flex-1 border-b-2 px-4 py-2.5 text-center text-sm font-semibold transition-colors sm:flex-none"
                  :class="active === tab.key ? 'border-brand-700 text-brand-700 dark:border-brand-400 dark:text-brand-400' : 'border-transparent text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200'">
                {{ tab.label }}
            </Link>
        </nav>
    </header>
</template>
