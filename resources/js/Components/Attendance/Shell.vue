<script setup>
import { toast as say } from '@/toast'
/** The frame every attendance screen shares: heading, the pages of the module, language and calendar, messages. */
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useT } from '@/composables/useT'
import { useCalendarMode, useCan } from '@/lib/attendance'
import { BookOpenIcon, CalendarDaysIcon, ChartBarIcon, CheckBadgeIcon, ClipboardDocumentCheckIcon, Cog6ToothIcon, QueueListIcon } from '@heroicons/vue/24/outline'

defineProps({ title: { type: String, required: true }, subtitle: { type: String, default: '' } })

const t = useT('attendance')
const page = usePage()
const mode = useCalendarMode()
const can = useCan()
const locale = computed(() => page.props.locale)
const path = computed(() => page.url.split('?')[0].replace(/\/$/, ''))
const tabs = computed(() => [
    ['take', 'attendance.index', '/attendance', CheckBadgeIcon, can('attendance.take', 'attendance.view')],
    ['records', 'attendance.records', '/attendance/records', QueueListIcon, can('attendance.view')],
    ['register', 'attendance.register', '/attendance/register', BookOpenIcon, can('attendance.view')],
    ['leave', 'attendance.leave', '/attendance/leave', CalendarDaysIcon, can('attendance.leave', 'attendance.leave_approve')],
    ['reports', 'attendance.reports', '/attendance/reports', ChartBarIcon, can('attendance.reports')],
    ['settings', 'attendance.settings', '/attendance/settings', Cog6ToothIcon, can('attendance.settings')],
].filter((x) => x[4]))

const notify = (text, type = 'success') => say(text, type)
const setLocale = (l) => router.post(route('locale'), { locale: l }, { preserveScroll: true })
defineExpose({ notify })
</script>

<template>
    <Head :title="title" />
    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="mx-auto max-w-[1500px] px-3 py-4 sm:px-6 lg:px-8 lg:py-6">
                <header class="panel mb-4 overflow-hidden !rounded-xl">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t-4 border-brand-700 px-4 py-4 sm:px-5 dark:border-brand-500">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="hidden h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 sm:flex dark:bg-brand-500/15 dark:text-brand-300"><ClipboardDocumentCheckIcon class="h-6 w-6" aria-hidden="true" /></span>
                            <div class="min-w-0">
                                <p class="text-[0.6875rem] font-semibold uppercase tracking-wider text-brand-700 dark:text-brand-300">{{ t('ui.kicker') }}</p>
                                <h1 class="truncate text-xl font-bold text-slate-900 dark:text-white">{{ title }}</h1>
                                <p v-if="subtitle" class="text-sm text-slate-500 dark:text-slate-400">{{ subtitle }}</p>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <slot name="actions" />
                            <select v-model="mode" class="field !w-auto" :aria-label="t('dates_in')">
                                <option v-for="c in ['english', 'bangla', 'both']" :key="c" :value="c">{{ t(`cal.${c}`) }}</option>
                            </select>
                            <span class="flex h-9 items-center gap-0.5 rounded-md border border-slate-200 p-0.5 text-xs font-semibold dark:border-slate-700" role="group" :aria-label="t('language')">
                                <button v-for="l in [['en', 'EN'], ['bn', 'বাংলা']]" :key="l[0]" type="button" class="h-full rounded px-2" :class="locale === l[0] ? 'bg-brand-700 text-white dark:bg-brand-600' : 'text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800'" @click="setLocale(l[0])">{{ l[1] }}</button>
                            </span>
                        </div>
                    </div>
                    <nav class="flex gap-1 overflow-x-auto border-t border-slate-100 px-2 sm:px-3 dark:border-slate-800" :aria-label="t('module')">
                        <Link v-for="x in tabs" :key="x[0]" :href="route(x[1])" class="flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm font-semibold transition-colors"
                              :class="path === x[2] ? 'border-brand-700 text-brand-800 dark:border-brand-400 dark:text-brand-300' : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-800 dark:text-slate-400 dark:hover:border-slate-600 dark:hover:text-slate-100'"
                              :aria-current="path === x[2] ? 'page' : undefined">
                            <component :is="x[3]" class="h-4 w-4" aria-hidden="true" />{{ t(`menu.${x[0]}`) }}
                        </Link>
                    </nav>
                </header>
                <slot />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
