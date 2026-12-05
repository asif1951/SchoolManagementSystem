import { ref, watch } from 'vue'

const KEY = 'fee.copies'

/** which copies of a slip or receipt are printed; the choice is remembered on this computer */
export function useCopies(usual) {
    let kept = null
    try { kept = JSON.parse(localStorage.getItem(KEY)) } catch { /* nothing kept */ }
    const copies = ref(Array.isArray(kept) && kept.length ? kept : [...usual])
    watch(copies, (v) => { if (v.length) try { localStorage.setItem(KEY, JSON.stringify(v)) } catch { /* private window */ } })

    return copies
}
