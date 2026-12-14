<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link } from '@inertiajs/vue3'

defineProps({ tab: { type: String, required: true } })
</script>

<template>
    <Head title="Homework" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <!-- the page title is the layout's; content starts at the same left gap as on every page -->
            <div class="max-w-[1500px] px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <nav class="mb-4 grid grid-cols-2 gap-1 rounded-xl border border-slate-200 bg-white p-1 text-center text-sm font-semibold sm:inline-grid dark:border-slate-800 dark:bg-slate-900">
                    <Link v-for="t in [['day', 'homework', 'Give Homework'], ['list', 'homework.list', 'All Homework']]" :key="t[0]" :href="route(t[1])" :aria-current="tab === t[0] ? 'page' : undefined"
                          :class="['rounded-lg px-5 py-2', tab === t[0] ? 'bg-brand-700 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800']">{{ t[2] }}</Link>
                </nav>
                <slot />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
