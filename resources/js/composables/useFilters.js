// The filters of a list live in the address: changing one asks the server for the first page of the result.
import { router } from '@inertiajs/vue3'
import { onBeforeUnmount, reactive, watch } from 'vue'

export function useFilters(name, initial, typed = ['search'], params = undefined) {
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
