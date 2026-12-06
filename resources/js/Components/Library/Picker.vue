<script setup>
import { onBeforeUnmount, ref } from 'vue'
import { input } from '@/library/ui'

/** type to find one record on the server (never loads a whole table); v-model is the chosen {id, label, ...} */
const props = defineProps({ modelValue: { type: Object, default: null }, url: { type: String, required: true }, params: { type: Object, default: () => ({}) }, placeholder: { type: String, default: 'Type to search…' } })
const emit = defineEmits(['update:modelValue'])

const q = ref('')
const rows = ref([])
const open = ref(false)
let timer = null
let seq = 0

const load = async () => {
    const n = ++seq
    const qs = new URLSearchParams({ ...props.params, q: q.value }).toString()
    const res = await fetch(`${props.url}?${qs}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
    if (n === seq && res.ok) rows.value = await res.json()
}
const type = () => { open.value = true; clearTimeout(timer); timer = setTimeout(load, 250) }
const focus = () => { open.value = true; load() }
const pick = (r) => { emit('update:modelValue', r); open.value = false; q.value = '' }
const close = () => setTimeout(() => { open.value = false }, 150)
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
    <div class="relative">
        <div v-if="modelValue && !open" class="flex h-9 items-center justify-between rounded-md border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-900">
            <span class="truncate">{{ modelValue.label }}</span>
            <button type="button" class="ml-2 text-slate-400 hover:text-slate-700" aria-label="Change" @click="emit('update:modelValue', null); focus()">×</button>
        </div>
        <input v-else v-model="q" type="search" :placeholder="placeholder" autocomplete="off" :class="input" @input="type" @focus="focus" @blur="close" />
        <ul v-if="open && rows.length" class="absolute z-30 mt-1 max-h-64 w-full overflow-auto rounded-md border border-slate-200 bg-white text-sm shadow-lg dark:border-slate-700 dark:bg-slate-900">
            <li v-for="r in rows" :key="r.id"><button type="button" class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left hover:bg-slate-100 dark:hover:bg-slate-800" @mousedown.prevent="pick(r)">
                <span class="min-w-0"><span class="block truncate">{{ r.label }}</span><span v-if="r.sub" class="block truncate text-xs text-slate-500">{{ r.sub }}</span></span>
                <span v-if="r.stock !== undefined" :class="['flex-none text-xs', r.stock ? 'text-slate-500' : 'text-red-600']">{{ r.stock }} in stock</span>
            </button></li>
        </ul>
    </div>
</template>
