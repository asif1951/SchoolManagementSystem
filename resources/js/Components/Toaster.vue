<script setup>
import { dismiss, toasts } from '@/toast'

const style = { success: ['border-l-green-600', 'text-green-600', '✓'], warning: ['border-l-amber-500', 'text-amber-600', '!'], error: ['border-l-red-600', 'text-red-600', '⚠'], info: ['border-l-blue-600', 'text-blue-600', 'i'] }
const of = (t) => style[t.type] ?? style.success
const undo = (t) => { dismiss(t.id); t.undo() }
</script>

<template>
    <TransitionGroup tag="div" class="toaster pointer-events-none fixed right-3 top-[4.5rem] left-3 z-[100] flex flex-col items-stretch gap-2 sm:left-auto sm:right-6 sm:items-end print:hidden" aria-live="polite"
                     enter-from-class="-translate-y-2 opacity-0 sm:translate-x-4 sm:translate-y-0" enter-active-class="transition duration-200" leave-to-class="opacity-0" leave-active-class="transition duration-150">
        <div v-for="t in toasts" :key="t.id" :role="t.type === 'error' ? 'alert' : 'status'"
             :class="['pointer-events-auto flex items-start gap-3 rounded-xl border border-l-4 border-slate-200 bg-white px-4 py-3 text-sm shadow-xl sm:w-96 dark:border-slate-700 dark:bg-slate-900', of(t)[0]]">
            <span aria-hidden="true" :class="['font-bold', of(t)[1]]">{{ of(t)[2] }}</span>
            <span class="min-w-0 flex-1 break-words text-slate-800 dark:text-slate-100">{{ t.text }}</span>
            <button v-if="t.undo" type="button" class="font-semibold text-brand-700 hover:underline dark:text-brand-300" @click="undo(t)">Undo</button>
            <button type="button" class="text-lg leading-none text-slate-400 hover:text-slate-700 dark:hover:text-slate-200" aria-label="Dismiss" @click="dismiss(t.id)">×</button>
        </div>
    </TransitionGroup>
</template>
