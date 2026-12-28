<script setup>
// "Download PDF" and "Print" of a public page. `make` gets the sheet maker and gives back the sheet; the maker's code is
// fetched only when a button is pressed.
import { usePublicLang } from '@/composables/usePublicLang'
import { toast } from '@/toast'
import { ref } from 'vue'

const props = defineProps({ make: { type: Function, required: true }, name: { type: String, required: true }, onDark: Boolean })

const { t } = usePublicLang()
const busy = ref(false)
const run = async (action) => {
    if (busy.value) return
    busy.value = true
    try {
        const paper = await import('@/lib/paper')
        await paper[action](await props.make(paper), props.name)
    } catch {
        toast(t('Could not make the file. Please try again.'), 'error')
    } finally {
        busy.value = false
    }
}
const button = 'inline-flex h-10 flex-1 items-center justify-center gap-2 whitespace-nowrap rounded-lg px-4 text-sm font-bold transition disabled:opacity-60 sm:flex-none'
</script>

<template>
    <div class="flex shrink-0 gap-2">
        <button type="button" :disabled="busy" :class="[button, 'bg-[#e8b949] text-[#0b1f48] hover:bg-[#f2cb68]']" @click="run('download')"><span aria-hidden="true">⬇️</span> {{ t('Download PDF') }}</button>
        <button type="button" :disabled="busy" :class="[button, onDark ? 'bg-white/15 text-white ring-1 ring-inset ring-white/30 hover:bg-white/25' : 'border border-slate-300 bg-white text-slate-700 hover:border-[#e8b949] dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200']" @click="run('print')"><span aria-hidden="true">🖨️</span> {{ t('Print') }}</button>
    </div>
</template>
