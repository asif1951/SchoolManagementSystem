// An A4 certificate on screen and on paper: shown smaller on a narrow screen, printed edge to edge.
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import './paper.css'

export function usePaper(dims) {
    // 1 mm is 96/25.4 CSS pixels
    const width = computed(() => (dims.value ? (dims.value.mmW * 96) / 25.4 : 0))
    const scale = computed(() => (dims.value ? width.value / dims.value.w : 1))
    const sheet = computed(() => (dims.value ? { width: dims.value.mmW + 'mm', height: dims.value.mmH + 'mm', overflow: 'hidden' } : {}))
    const view = ref(1)
    let style = null
    const fit = () => { view.value = width.value ? Math.min(1, (document.documentElement.clientWidth - 24) / width.value) : 1 }
    const page = () => { if (style && dims.value) style.textContent = `@page { size: ${dims.value.mmW}mm ${dims.value.mmH}mm; margin: 0; }` }

    onMounted(() => { style = document.head.appendChild(document.createElement('style')); page(); fit(); window.addEventListener('resize', fit) })
    onBeforeUnmount(() => { style?.remove(); window.removeEventListener('resize', fit) })
    watch(dims, () => { page(); fit() })

    return { view, scale, sheet }
}
