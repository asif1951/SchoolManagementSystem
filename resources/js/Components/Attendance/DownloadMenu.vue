<script setup>
/**
 * The one way to take attendance away: choose what, then Excel, CSV or print/PDF. The server applies the same filters
 * as the screen and checks the permission for every class; large files are written in the background.
 */
import Dialog from '@/Components/Attendance/Dialog.vue'
import TaskProgress from '@/Components/StudentModule/TaskProgress.vue'
import { computed, ref } from 'vue'
import { useT } from '@/composables/useT'
import { toast } from '@/toast'
import { clean, useCalendarMode, useCan } from '@/lib/attendance'
import { ArrowDownTrayIcon, DocumentTextIcon, PrinterIcon, TableCellsIcon } from '@heroicons/vue/24/outline'

const props = defineProps({
    params: { type: Object, required: true },
    /** what can be downloaded: [{ key, label, params }] — params override the screen's filters */
    choices: { type: Array, default: () => [] },
    title: { type: String, default: '' },
    compact: Boolean,
    primary: Boolean,
})
const t = useT('attendance')
const can = useCan()
const mode = useCalendarMode()
const canExport = computed(() => can('attendance.export') && can('attendance.reports'))
const canPrint = computed(() => can('attendance.reports'))

const open = ref(false)
const choice = ref('')
const busy = ref(false)
const task = ref(null)

const chosen = computed(() => clean({ ...props.params, ...(props.choices.find((c) => c.key === choice.value)?.params ?? {}), cal: mode.value }))
const show = () => { choice.value = props.choices[0]?.key ?? ''; task.value = null; open.value = true }
const print = () => window.open(route('attendance.print.report', chosen.value), '_blank', 'noopener')

const save = async (format) => {
    busy.value = true
    task.value = null
    try {
        const res = await window.axios.get(route('attendance.reports.export'), { params: { ...chosen.value, format }, responseType: 'blob' })
        if (String(res.headers['content-type']).includes('json')) task.value = { id: JSON.parse(await res.data.text()).task, done: false }
        else {
            const a = document.createElement('a')
            a.href = URL.createObjectURL(res.data)
            a.download = /filename="?([^";]+)/.exec(res.headers['content-disposition'] ?? '')?.[1] ?? `attendance.${format}`
            a.click()
            setTimeout(() => URL.revokeObjectURL(a.href), 2000)
            toast(t('ui.download'), 'success')
            open.value = false
        }
    } catch { toast(t('export_failed'), 'error') } finally { busy.value = false }
}
const finished = (s) => { if (s.status === 'done') task.value.done = true; else toast(t('export_failed'), 'error') }
</script>

<template>
    <template v-if="canExport || canPrint">
        <button type="button" class="btn" :class="[primary && 'btn-primary', compact && '!h-8 !px-2']" :title="title || t('ui.download')" :aria-label="title || t('ui.download')" @click="show">
            <ArrowDownTrayIcon class="h-4 w-4" aria-hidden="true" /><span v-if="!compact">{{ t('ui.download') }}</span>
        </button>
        <Teleport to="body">
            <Dialog v-if="open" :title="title || t('ui.download')" @close="open = false">
                <fieldset v-if="choices.length > 1" class="mb-4">
                    <legend class="field-label">{{ t('ui.download_what') }}</legend>
                    <label v-for="c in choices" :key="c.key" class="mb-1.5 flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2" :class="choice === c.key ? 'border-brand-600 bg-brand-50 dark:border-brand-400 dark:bg-brand-500/10' : 'border-slate-200 dark:border-slate-700'">
                        <input v-model="choice" type="radio" :value="c.key"> {{ c.label }}
                    </label>
                </fieldset>
                <div class="grid gap-2" :class="canExport ? 'sm:grid-cols-3' : ''">
                    <template v-if="canExport">
                        <button type="button" class="btn !h-auto flex-col !py-3" :disabled="busy" @click="save('xlsx')"><TableCellsIcon class="h-6 w-6 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />{{ t('ui.as_excel') }}</button>
                        <button type="button" class="btn !h-auto flex-col !py-3" :disabled="busy" @click="save('csv')"><DocumentTextIcon class="h-6 w-6 text-slate-500" aria-hidden="true" />{{ t('ui.as_csv') }}</button>
                    </template>
                    <button v-if="canPrint" type="button" class="btn !h-auto flex-col !whitespace-normal !py-3" @click="print"><PrinterIcon class="h-6 w-6 text-brand-600 dark:text-brand-300" aria-hidden="true" />{{ t('ui.as_pdf') }}</button>
                </div>
                <p v-if="busy" class="mt-3 text-slate-500">{{ t('preparing') }}</p>
                <div v-if="task" class="mt-3">
                    <TaskProgress :key="task.id" :task-id="task.id" route-name="attendance.reports.task" @finished="finished" />
                    <a v-if="task.done" class="btn btn-primary mt-2" :href="route('attendance.reports.download', task.id)">{{ t('download') }}</a>
                </div>
            </Dialog>
        </Teleport>
    </template>
</template>
