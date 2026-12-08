<script setup>
/** The pages of a list the server cut: where you are, the pages around it and how many rows to a page. */
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useT } from '@/composables/useT'
import { num } from '@/lib/attendance'

const props = defineProps({
    page: { type: Number, required: true }, pages: { type: Number, required: true }, total: { type: Number, required: true },
    perPage: { type: Number, required: true }, sizes: { type: Array, default: () => [10, 25, 50, 100] },
})
const emit = defineEmits(['go', 'size'])
const t = useT('attendance')
const shared = usePage()
const n = (v) => num(v, shared.props.locale)
const sizeList = computed(() => [...new Set([...props.sizes, props.perPage])].sort((a, b) => a - b))
// first, last and the two around the current one; null stands for the gap
const numbers = computed(() => {
    const list = [...new Set([1, props.page - 1, props.page, props.page + 1, props.pages])].filter((p) => p >= 1 && p <= props.pages).sort((a, b) => a - b)

    return list.flatMap((p, i) => (i && p - list[i - 1] > 1 ? [null, p] : [p]))
})
const from = computed(() => (props.total ? (props.page - 1) * props.perPage + 1 : 0))
const to = computed(() => Math.min(props.total, props.page * props.perPage))
</script>

<template>
    <nav v-if="total" class="mt-3 flex flex-wrap items-center justify-between gap-3 text-sm">
        <div class="flex items-center gap-3 text-slate-500 dark:text-slate-400">
            <span class="tabular-nums">{{ t('ui.showing', { total: n(total), from: n(from), to: n(to) }) }}</span>
            <label class="flex items-center gap-1.5 text-xs">{{ t('ui.per_page') }}
                <select class="field !h-8 !w-auto text-xs" :value="perPage" @change="emit('size', Number($event.target.value))"><option v-for="s in sizeList" :key="s" :value="s">{{ n(s) }}</option></select>
            </label>
        </div>
        <div v-if="pages > 1" class="flex items-center gap-1">
            <button type="button" class="btn !h-8 !px-2.5" :disabled="page <= 1" :aria-label="t('previous')" @click="emit('go', page - 1)">‹</button>
            <template v-for="(p, i) in numbers" :key="i">
                <span v-if="p === null" class="px-1 text-slate-400">…</span>
                <button v-else type="button" class="btn !h-8 min-w-[2rem] !px-2 tabular-nums" :class="p === page && 'btn-primary'" :aria-current="p === page ? 'page' : undefined" @click="emit('go', p)">{{ n(p) }}</button>
            </template>
            <button type="button" class="btn !h-8 !px-2.5" :disabled="page >= pages" :aria-label="t('next')" @click="emit('go', page + 1)">›</button>
        </div>
    </nav>
</template>
