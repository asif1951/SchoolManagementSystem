<script setup>
/**
 * A small message in the corner after saving, editing or deleting. It shows the server's flash message
 * (success or error) after every visit by itself; a page can also call show() for its own messages.
 */
import { usePage } from '@inertiajs/vue3'
import { onBeforeUnmount, ref, watch } from 'vue'

const page = usePage()
const toast = ref(null)            // { type: 'success' | 'error', text }
let timer = null

const show = (type, text) => {
    if (!text) return
    toast.value = { type, text }
    clearTimeout(timer)
    timer = setTimeout(() => { toast.value = null }, type === 'error' ? 8000 : 4000)
}

watch(() => page.props.flash, (f) => {
    if (f?.error) show('error', f.error)
    else if (f?.success) show('success', f.success)
}, { immediate: true })

onBeforeUnmount(() => clearTimeout(timer))

defineExpose({ show })
</script>

<template>
    <Transition enter-from-class="translate-y-2 opacity-0" enter-active-class="transition duration-200" leave-to-class="opacity-0" leave-active-class="transition duration-150">
        <div v-if="toast" class="fixed bottom-4 right-4 z-[70] flex max-w-sm items-start gap-3 rounded-md border border-l-4 border-slate-200 bg-white px-4 py-3 text-sm shadow-lg dark:border-slate-700 dark:bg-slate-900"
             :class="toast.type === 'error' ? 'border-l-red-600' : 'border-l-green-600'" :role="toast.type === 'error' ? 'alert' : 'status'" aria-live="polite">
            <span aria-hidden="true" :class="toast.type === 'error' ? 'text-red-600' : 'text-green-600'">{{ toast.type === 'error' ? '⚠' : '✓' }}</span>
            <span class="flex-1 text-slate-800 dark:text-slate-200">{{ toast.text }}</span>
            <button type="button" class="text-lg leading-none text-slate-400 hover:text-slate-700 dark:hover:text-slate-200" aria-label="Dismiss" @click="toast = null">×</button>
        </div>
    </Transition>
</template>
