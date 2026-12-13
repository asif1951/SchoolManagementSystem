<script setup>
import { computed } from 'vue'

// a list that rolls from the bottom to the top and stops while the pointer is on it
const props = defineProps({ items: { type: Array, required: true }, height: { type: String, default: '18rem' } })
const rolls = computed(() => props.items.length > 3)
const lists = computed(() => (rolls.value ? [props.items, props.items] : [props.items]))
</script>

<template>
    <div class="ticker overflow-hidden" :style="{ height }">
        <div :class="rolls && 'roll'" :style="{ animationDuration: `${items.length * 3.5}s` }">
            <ul v-for="(list, copy) in lists" :key="copy" :aria-hidden="copy === 1 || undefined">
                <li v-for="(item, i) in list" :key="i" class="border-b border-slate-100 dark:border-slate-800"><slot :item="item" /></li>
            </ul>
        </div>
    </div>
</template>

<style scoped>
.roll { animation: roll linear infinite; }
.ticker:hover .roll, .ticker:focus-within .roll { animation-play-state: paused; }
@keyframes roll { to { transform: translateY(-50%); } }
@media (prefers-reduced-motion: reduce) {
    .roll { animation: none; }
    .ticker { overflow-y: auto; }
}
</style>
