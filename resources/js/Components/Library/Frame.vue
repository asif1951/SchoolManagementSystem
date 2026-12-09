<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link } from '@inertiajs/vue3'
import { SCOPE } from '@/library/ui'

/** the heading every library page shares; `tabs` are links [{label, href, active}] */
defineProps({ title: { type: String, required: true }, subtitle: { type: String, default: '' }, scope: { type: String, default: 'school' }, tabs: { type: Array, default: () => [] } })
</script>

<template>
    <Head :title="title" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="mx-auto max-w-[1500px] px-3 py-5 sm:px-6 lg:px-8 lg:py-7">
                <header class="mb-4 flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                    <div class="min-w-0">
                        <span :class="['mb-1 inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold', SCOPE[scope].badge]">{{ SCOPE[scope].name }}</span>
                        <h1 class="text-xl font-semibold text-slate-900 dark:text-white">{{ title }}</h1>
                        <p v-if="subtitle" class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ subtitle }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2"><slot name="actions" /></div>
                </header>
                <nav v-if="tabs.length" class="mb-4 flex flex-wrap gap-1 border-b border-slate-200 dark:border-slate-800">
                    <Link v-for="t in tabs" :key="t.label" :href="t.href" preserve-scroll :class="['-mb-px border-b-2 px-3 py-2 text-sm font-medium', t.active ? 'border-brand-700 text-brand-700 dark:text-brand-300' : 'border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200']">{{ t.label }}</Link>
                </nav>
                <slot />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
