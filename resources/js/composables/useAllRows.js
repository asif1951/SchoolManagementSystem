// Every row of a paged public list, for its PDF: the page itself when it holds them all, else asked of the server once.
import { router } from '@inertiajs/vue3'

export const allRows = (page) => (page.last_page <= 1 ? Promise.resolve(page.data) : new Promise((resolve, reject) => {
    router.reload({ only: ['all'], onSuccess: (p) => resolve(p.props.all), onFinish: () => reject(new Error('no answer')) })
}))
