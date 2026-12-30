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
    // not on the result pages: when a result is published everyone opens them at once, and only the result matters then
    if (typeof window === 'undefined' || Date.now() - asked < 60000 || /^\/(academic-|class-test-)?result$/.test(window.location.pathname)) return
    asked = Date.now()

    const idle = () => (window.requestIdleCallback ? window.requestIdleCallback(ask, { timeout: 2500 }) : setTimeout(ask, 300))
    if (document.readyState === 'complete') idle()
    else window.addEventListener('load', idle, { once: true })
}

export function useVisitors() {
    return visitors
}
