// Filters of a library list live in the address; the server filters and pages. `params` are the route's own parameters.
import { router } from '@inertiajs/vue3'
import { onBeforeUnmount, reactive, watch } from 'vue'

export function useLibFilters(name, params, initial, typed = ['search']) {
    const filters = reactive({ ...initial })
    let timer = null
    const load = () => {
        clearTimeout(timer)
        const query = Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v !== null))
        router.get(window.route(name, params), query, { preserveState: true, preserveScroll: true, replace: true })
    }
    for (const key of Object.keys(initial)) {
        watch(() => filters[key], () => {
            clearTimeout(timer)
            if (typed.includes(key)) timer = setTimeout(load, 350)
            else load()
        })
    }
    onBeforeUnmount(() => clearTimeout(timer))
    return filters
}

/** delete / small actions: a toast comes back from the server */
export const act = (method, url, data = {}) => router[method](url, data, { preserveScroll: true, preserveState: true })
