// The visitor counter's numbers, shared by the public pages. Asked for after the page has loaded, at most once a minute.
import { ref } from 'vue'

const visitors = ref(null)
let asked = 0

const ask = () => {
    window.axios.post(window.route('visit'))
        .then(({ data }) => { visitors.value = data })
        .catch(() => { asked = 0 })
}

export function trackVisit() {
    if (typeof window === 'undefined' || Date.now() - asked < 60000) return
    asked = Date.now()

    const idle = () => (window.requestIdleCallback ? window.requestIdleCallback(ask, { timeout: 2500 }) : setTimeout(ask, 300))
    if (document.readyState === 'complete') idle()
    else window.addEventListener('load', idle, { once: true })
}

export function useVisitors() {
    return visitors
}
