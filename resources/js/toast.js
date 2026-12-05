// One toast for the whole system. The server's message after saving, editing or deleting appears by itself;
// a page calls toast() only for something of its own.
import { router } from '@inertiajs/vue3'
import { reactive } from 'vue'

export const toasts = reactive([])
let next = 0

export function dismiss(id) {
    const i = toasts.findIndex((t) => t.id === id)
    if (i >= 0) { clearTimeout(toasts[i].timer); toasts.splice(i, 1) }
}

export function toast(text, type = 'success', undo = null) {
    if (!text) return
    const same = toasts.find((t) => t.text === text)
    if (same) dismiss(same.id)
    const id = ++next
    toasts.push({ id, text, type, undo, timer: setTimeout(() => dismiss(id), type === 'error' || undo ? 9000 : 4000) })
    if (toasts.length > 3) dismiss(toasts[0].id)
}

// a partial reload keeps the old message object: each one is announced once
const seen = new WeakSet()
export function announce(props) {
    const f = props?.flash
    if (!f || typeof f !== 'object' || seen.has(f)) return
    seen.add(f)
    if (f.error) toast(f.error, 'error')
    else if (f.warning) toast(f.warning, 'warning')
    else if (f.success) toast(f.success)
}

export function listen(first) {
    announce(first)
    router.on('success', (e) => announce(e.detail.page.props))
    router.on('error', (e) => toast(Object.values(e.detail.errors)[0], 'error'))
    router.on('exception', () => toast('Could not reach the server. Check the connection and try again.', 'error'))
}
