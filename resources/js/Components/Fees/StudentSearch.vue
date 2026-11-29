<script setup>
/** Find a student by ID, name or roll (and class), then pick one. The page reloads with ?student= or the choice is emitted. */
import { router } from '@inertiajs/vue3'
import { ref, watch } from 'vue'

const props = defineProps({ q: { type: String, default: '' }, found: { type: Array, default: () => [] }, classes: Array, classId: Number, only: { type: Array, default: () => ['found', 'q', 'filters'] } })
const emit = defineEmits(['pick'])
const text = ref(props.q)
const cls = ref(props.classId ?? '')
let timer = null
const find = () => {
    clearTimeout(timer)
    timer = setTimeout(() => router.get(window.location.pathname, Object.fromEntries(Object.entries({ q: text.value.trim(), class_id: cls.value }).filter(([, v]) => v)),
        { preserveState: true, preserveScroll: true, replace: true, only: props.only }), 350)
}
watch([text, cls], find)
</script>

<template>
    <div>
        <div class="flex flex-wrap gap-2">
            <input v-model="text" type="search" class="field !w-72 max-w-full" placeholder="Student ID, name or roll" aria-label="Search students">
            <select v-if="classes" v-model="cls" class="field !w-56" aria-label="Class"><option value="">Any class</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.label }}</option></select>
        </div>
        <ul v-if="found.length" class="mt-2 max-h-96 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200 bg-white text-sm dark:divide-slate-800 dark:border-slate-700 dark:bg-slate-900">
            <li v-for="s in found" :key="s.id"><button type="button" class="flex w-full flex-wrap items-center gap-x-3 px-3 py-2 text-left hover:bg-brand-50 dark:hover:bg-slate-800" @click="emit('pick', s)">
                <b>{{ s.name }}</b><span class="text-slate-500">{{ s.code }}</span><span>{{ s.class }}<template v-if="s.roll">, roll {{ s.roll }}</template></span><span class="text-slate-500">{{ s.session }}</span><span v-if="s.status !== 'active'" class="badge bg-slate-200 text-slate-700">{{ s.status }}</span></button></li>
        </ul>
        <p v-else-if="text.trim() || cls" class="mt-2 text-sm text-slate-500">No student found.</p>
    </div>
</template>
