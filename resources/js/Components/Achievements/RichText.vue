<script setup>
import { computed } from 'vue'

// What the office types, shown as text, never as HTML: **bold**, and lines with | between columns as a table.
const props = defineProps({ text: { type: String, default: '' } })

const bold = (s) => s.split(/\*\*(.+?)\*\*/)          // every second piece was between the stars
const cells = (line) => line.trim().replace(/^\||\|$/g, '').split('|').map((c) => c.trim())

const blocks = computed(() => {
    const out = []
    for (const line of props.text.replace(/\r/g, '').split('\n')) {
        const kind = line.includes('|') ? 'table' : line.trim() ? 'text' : null
        if (!kind) { out.push(null); continue }
        const last = out[out.length - 1]
        if (last?.kind === kind) last.lines.push(line)
        else out.push({ kind, lines: [line] })
    }
    return out.filter(Boolean)
})
</script>

<template>
    <div class="space-y-3">
        <template v-for="(block, i) in blocks" :key="i">
            <div v-if="block.kind === 'table'" class="overflow-x-auto">
                <table class="min-w-[min(100%,28rem)] text-left text-sm sm:text-[15px]">
                    <tbody>
                        <tr v-for="(line, r) in block.lines" :key="r" class="border-b border-slate-300 dark:border-slate-700" :class="r === 0 && 'font-bold text-slate-900 dark:text-white'">
                            <component :is="r === 0 ? 'th' : 'td'" v-for="(cell, c) in cells(line)" :key="c" class="py-1.5 pr-4 align-top last:pr-0">
                                <template v-for="(piece, p) in bold(cell)" :key="p"><strong v-if="p % 2">{{ piece }}</strong><template v-else>{{ piece }}</template></template>
                            </component>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="whitespace-pre-line break-words text-justify"><template v-for="(piece, p) in bold(block.lines.join('\n'))" :key="p"><strong v-if="p % 2" class="text-slate-900 dark:text-white">{{ piece }}</strong><template v-else>{{ piece }}</template></template></p>
        </template>
    </div>
</template>
