<script setup>
/** A drop-down where any number can be ticked. The choice is sent when it closes, so the list reloads only once. */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useT } from '@/composables/useT'
import { usePage } from '@inertiajs/vue3'
import { num } from '@/lib/attendance'
import { ChevronDownIcon } from '@heroicons/vue/20/solid'

const props = defineProps({ modelValue: { type: Array, required: true }, options: { type: Array, required: true }, label: { type: String, required: true }, all: { type: String, required: true } })
const emit = defineEmits(['change'])
const t = useT('attendance')
const page = usePage()
const open = ref(false)
const box = ref(null)
const picked = ref([...props.modelValue])
watch(() => props.modelValue, (v) => { picked.value = [...v] })

const close = () => {
    if (!open.value) return
    open.value = false
    if ([...picked.value].sort().join() !== [...props.modelValue].sort().join()) emit('change', [...picked.value])
}
const outside = (e) => { if (box.value && !box.value.contains(e.target)) close() }
const escape = (e) => { if (e.key === 'Escape') close() }
onMounted(() => { document.addEventListener('mousedown', outside); document.addEventListener('keydown', escape) })
onBeforeUnmount(() => { document.removeEventListener('mousedown', outside); document.removeEventListener('keydown', escape) })
</script>

<template>
    <div ref="box" class="relative">
        <span class="field-label">{{ label }}</span>
        <button type="button" class="field flex items-center justify-between gap-2 text-left" :aria-expanded="open" @click="open ? close() : (open = true)">
            <span class="truncate">{{ !picked.length ? all : picked.length === 1 ? options.find((o) => o.id === picked[0])?.label : t('ui.n_selected', { n: num(picked.length, page.props.locale) }) }}</span>
            <ChevronDownIcon class="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
        </button>
        <div v-if="open" class="panel absolute z-30 mt-1 w-full min-w-[14rem] p-1 shadow-lg">
            <button type="button" class="w-full rounded px-2 py-1.5 text-left text-xs font-semibold text-brand-700 hover:bg-slate-100 dark:text-brand-300 dark:hover:bg-slate-800" @click="picked = []">{{ all }}</button>
            <div class="max-h-60 overflow-y-auto">
                <label v-for="o in options" :key="o.id" class="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-sm hover:bg-slate-100 dark:hover:bg-slate-800"><input v-model="picked" type="checkbox" :value="o.id" class="rounded">{{ o.label }}</label>
            </div>
            <button type="button" class="btn btn-primary mt-1 w-full" @click="close">{{ t('confirm') }}</button>
        </div>
    </div>
</template>
