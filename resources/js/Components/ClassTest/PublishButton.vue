<script setup>
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'

// puts a test's marks on the website (Result → Class Test Result), or takes them off
const props = defineProps({ test: { type: Object, required: true }, entered: { type: Number, default: 0 } })
const busy = ref(false)
const press = () => {
    const publish = !props.test.published
    if (!publish && !window.confirm(`Take "${props.test.title}" off the website? Students will not see their marks.`)) return
    router.put(route('class-tests.publish', props.test.id), { published: publish }, {
        preserveScroll: true, preserveState: true, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false },
    })
}
</script>

<template>
    <button type="button" :disabled="busy || (!test.published && !entered)" :title="test.published ? 'Students can see their marks on the website' : entered ? 'Show the marks on the website' : 'Enter the marks first'"
            :class="['h-10 whitespace-nowrap rounded-lg border px-3 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-40', test.published ? 'border-green-600 bg-green-50 text-green-800 hover:bg-green-100 dark:border-green-700 dark:bg-green-950/50 dark:text-green-300' : 'border-brand-700 text-brand-700 hover:bg-brand-50 dark:border-brand-300 dark:text-brand-300 dark:hover:bg-slate-800']"
            @click="press">{{ test.published ? '✓ Published' : 'Publish' }}</button>
</template>
