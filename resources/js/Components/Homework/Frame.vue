<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link } from '@inertiajs/vue3'

defineProps({ tab: { type: String, required: true } })
</script>

<template>
    <Head title="Homework" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="mx-auto max-w-6xl px-3 py-4 sm:px-6 lg:py-6">
                <header class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h1 class="text-xl font-semibold text-slate-900 dark:text-white">Homework</h1>
                    <nav class="flex gap-1 rounded-lg border border-slate-200 bg-white p-1 text-sm font-semibold dark:border-slate-800 dark:bg-slate-900">
                        <Link v-for="t in [['day', 'homework', 'Give Homework'], ['list', 'homework.list', 'All Homework']]" :key="t[0]" :href="route(t[1])"
                              :class="['rounded-md px-3 py-1.5', tab === t[0] ? 'bg-brand-700 text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800']">{{ t[2] }}</Link>
                    </nav>
                </header>
                <slot />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
