/** Shared by the attendance screens: status looks, and dates and numbers the way the reader chose them. */
import { digits, label } from '@/lib/calendar'
import { usePage } from '@inertiajs/vue3'
import { ref, watch } from 'vue'

export const STATUSES = ['present', 'absent', 'late', 'leave']
// an icon and a colour for each, so a status is never told by colour alone
export const ICONS = { present: '✓', absent: '✕', late: '◔', leave: '⌂', partial: '◐' }
export const ON = {
    present: 'bg-emerald-600 text-white border-emerald-600', absent: 'bg-rose-600 text-white border-rose-600',
    late: 'bg-amber-400 text-amber-950 border-amber-400', leave: 'bg-slate-600 text-white border-slate-600',
}
export const SOFT = {
    present: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300', absent: 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300',
    late: 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300', leave: 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200',
    partial: 'bg-orange-100 text-orange-800 dark:bg-orange-500/15 dark:text-orange-300',
}
export const STATE = { taken: SOFT.present, submitted: SOFT.present, partial: SOFT.partial, pending: SOFT.late, closed: SOFT.leave, none: SOFT.leave, not_taken: SOFT.absent }

/** the colour of a percentage against the school's low-attendance line */
export const rate = (percent, threshold = 75) => (percent === null || percent === undefined ? 'text-slate-400'
    : percent < threshold ? 'text-rose-600 dark:text-rose-400' : percent < 90 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400')
export const bar = (percent, threshold = 75) => (percent < threshold ? 'bg-rose-500' : percent < 90 ? 'bg-amber-500' : 'bg-emerald-500')

/** does the signed-in person hold the ability, school-wide or for their own classes (the server checks again) */
export function useCan() {
    const page = usePage()

    return (...keys) => { const list = page.props.auth?.abilities ?? []; return list.includes('*') || keys.some((k) => list.includes(k) || list.includes(`${k}:own`)) }
}

/** the filters that go into an address: empty ones are left out, lists become "1,2,3" */
export const clean = (values) => Object.fromEntries(Object.entries(values)
    .map(([k, v]) => [k, Array.isArray(v) ? v.join(',') : v])
    .filter(([, v]) => v !== '' && v !== null && v !== undefined))

const read = () => { try { return localStorage.getItem('calendar.mode') } catch { return null } }
const calendarMode = ref(read() || 'english')
watch(calendarMode, (m) => { try { localStorage.setItem('calendar.mode', m) } catch { /* private window */ } })
export const useCalendarMode = () => calendarMode

export const day = (d, mode = calendarMode.value, withYear = true) => (d ? label(d.slice(0, 10), mode, withYear) : '')
export const num = (v, locale) => (v === null || v === undefined || v === '' ? '—' : locale === 'bn' ? digits(v) : String(v))
export const stamp = (v, locale) => (v ? num(new Date(v.includes('T') ? v : v.replace(' ', 'T') + 'Z').toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }), locale) : '')
