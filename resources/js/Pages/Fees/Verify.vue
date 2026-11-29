<script setup>
import { Head } from '@inertiajs/vue3'
defineProps({ receipt: Object, school: String })
</script>

<template>
    <Head title="Receipt check" />
    <main class="flex min-h-screen items-center justify-center bg-slate-100 p-4 text-slate-800">
        <section class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 text-center shadow">
            <h1 class="text-lg font-semibold">{{ school }}</h1>
            <p class="mb-4 text-sm text-slate-500">Money receipt check</p>
            <template v-if="receipt">
                <p class="mb-4 rounded-lg px-4 py-3 text-base font-semibold" :class="receipt.cancelled ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-900'" role="status">{{ receipt.cancelled ? '✕ This receipt was cancelled' : '✓ Genuine receipt' }}</p>
                <dl class="grid grid-cols-2 gap-y-2 text-left text-sm">
                    <dt class="text-slate-500">Receipt number</dt><dd class="font-semibold">{{ receipt.number }}</dd>
                    <dt class="text-slate-500">Student</dt><dd class="font-semibold">{{ receipt.student }}</dd>
                    <dt class="text-slate-500">Amount</dt><dd class="font-semibold">৳ {{ receipt.amount }}</dd>
                    <dt class="text-slate-500">Date</dt><dd class="font-semibold">{{ receipt.date }}</dd>
                </dl>
            </template>
            <p v-else class="rounded-lg bg-red-100 px-4 py-3 font-semibold text-red-800" role="alert">No receipt matches this code.</p>
        </section>
    </main>
</template>
