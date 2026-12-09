<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head } from '@inertiajs/vue3'
import { FONT_HREF } from '@/idcards/core'

/** the heading every certificate page shares */
defineProps({ title: { type: String, required: true }, subtitle: { type: String, default: '' } })
</script>

<template>
    <Head :title="title"><link rel="stylesheet" :href="FONT_HREF" /></Head>
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="mx-auto max-w-[1500px] px-3 py-5 sm:px-6 lg:px-8 lg:py-7">
                <nav class="mb-2 text-xs text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">Certificates / <span class="font-medium text-slate-700 dark:text-slate-200">{{ title }}</span></nav>
                <header class="mb-4 flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                    <div class="min-w-0">
                        <h1 class="text-xl font-semibold text-slate-900 dark:text-white">{{ title }}</h1>
                        <p v-if="subtitle" class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ subtitle }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2"><slot name="actions" /></div>
                </header>
                <slot />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
