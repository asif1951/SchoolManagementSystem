<script setup>
import { field } from '@/Components/Homework/ui'
import { toast } from '@/toast'
import { computed, nextTick, ref, watch } from 'vue'

const props = defineProps({ card: { type: Object, required: true }, date: { type: String, required: true } })
const emit = defineEmits(['saved', 'deleted'])

const editing = ref(false)
const busy = ref(false)
const body = ref('')
const due = ref('')
const also = ref([])
const box = ref(null)

const reset = () => {
    body.value = props.card.homework?.body ?? ''
    // the usual due date is the next class of the subject
    due.value = props.card.homework ? props.card.homework.due_on ?? '' : props.card.next_class ?? ''
    also.value = []
    editing.value = false
}
watch(() => `${props.date}|${props.card.key}|${props.card.homework?.id}|${props.card.homework?.body}|${props.card.homework?.due_on}`, reset, { immediate: true })

const showForm = computed(() => props.card.can_write && (editing.value || !props.card.homework))
const where = computed(() => [props.card.periods.join(', '), props.card.teacher].filter(Boolean).join(' — '))
const day = (d) => new Date(`${d}T00:00:00`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' })

const starters = [['Read page', 'Read page '], ['Exercise', 'Solve exercise '], ['Write', 'Write '], ['Memorise', 'Learn by heart ']]
const start = async (text) => {
    body.value = body.value ? `${body.value.replace(/\s*$/, '')}\n${text}` : text
    await nextTick()
    box.value?.focus()
}

const message = (e) => Object.values(e.response?.data?.errors ?? {})[0]?.[0] ?? e.response?.data?.message ?? 'Could not reach the server. Check the connection and try again.'

const save = async () => {
    if (busy.value) return
    if (!body.value.trim()) { toast('Write the homework first.', 'error'); box.value?.focus(); return }
    busy.value = true
    try {
        const { data } = await window.axios.put(route('homework.save'), {
            date: props.date, class_id: props.card.class_id, subject_id: props.card.subject_id, body: body.value, due_on: due.value || null, also: also.value,
        })
        editing.value = false
        emit('saved', data.saved)
        const n = Object.keys(data.saved).length
        toast(n > 1 ? `Homework saved for ${n} sections.` : 'Homework saved.')
    } catch (e) {
        toast(message(e), 'error')
    } finally {
        busy.value = false
    }
}

const remove = async () => {
    if (busy.value || !window.confirm(`Delete the ${props.card.subject} homework of ${props.card.class}?`)) return
    busy.value = true
    try {
        await window.axios.delete(route('homework.destroy', props.card.homework.id))
        emit('deleted', props.card.key)
        toast('Homework deleted.')
    } catch (e) {
        toast(message(e), 'error')
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <article :class="['flex h-full min-w-0 flex-col overflow-hidden rounded-xl border bg-white shadow-sm dark:bg-slate-900', card.homework ? 'border-green-300 dark:border-green-900' : 'border-slate-200 dark:border-slate-800']">
        <header :class="['flex items-center gap-3 border-b px-4 py-3', card.homework ? 'border-green-100 bg-green-50 dark:border-green-950 dark:bg-green-950/40' : 'border-slate-100 bg-slate-50 dark:border-slate-800 dark:bg-slate-800/40']">
            <span aria-hidden="true" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-100 text-base font-bold text-brand-800 dark:bg-brand-900/60 dark:text-brand-200">{{ card.subject.charAt(0) }}</span>
            <div class="min-w-0 flex-1">
                <h2 class="truncate text-sm font-semibold text-slate-900 dark:text-white" :title="card.subject">{{ card.subject }}</h2>
                <p class="truncate text-xs text-slate-600 dark:text-slate-300" :title="card.class">{{ card.class }}</p>
                <p class="truncate text-xs text-slate-400 dark:text-slate-500" :title="where">{{ where || '—' }}</p>
            </div>
            <span :class="['shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold', card.homework ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300']">
                {{ card.homework ? '✓ Given' : 'Pending' }}
            </span>
        </header>

        <!-- the writing box starts at the same height on every card; what differs sits above the buttons at the bottom -->
        <form v-if="showForm" class="flex flex-1 flex-col gap-2 p-4" @submit.prevent="save">
            <textarea ref="box" v-model="body" rows="4" maxlength="2000" :aria-label="`Homework of ${card.subject}, ${card.class}`" placeholder="Write the homework…"
                      class="w-full flex-1 resize-none rounded-lg border-slate-300 bg-white text-sm text-slate-900 focus:border-brand-600 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                      @keydown.ctrl.enter.prevent="save" @keydown.meta.enter.prevent="save" />
            <div class="grid grid-cols-4 gap-1">
                <button v-for="[name, text] in starters" :key="name" type="button" class="truncate rounded-md border border-slate-200 px-1 py-1 text-xs text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800" @click="start(text)">{{ name }}</button>
            </div>
            <p v-if="card.previous" class="truncate text-xs text-slate-500 dark:text-slate-400" :title="card.previous.body">
                <span class="font-semibold">Last ({{ day(card.previous.date) }}):</span> {{ card.previous.body }}
            </p>
            <div v-if="card.sections.length" class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                <span class="font-semibold text-slate-500 dark:text-slate-400">Also give to:</span>
                <label v-for="s in card.sections" :key="s.id" class="flex cursor-pointer items-center gap-1">
                    <input v-model="also" type="checkbox" :value="s.id" class="rounded border-slate-300 text-brand-700 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950" />{{ s.label }}
                </label>
            </div>
            <label class="flex items-center gap-2 text-xs font-semibold text-slate-500 dark:text-slate-400">
                <span class="w-14 shrink-0">Due date</span>
                <input v-model="due" type="date" :min="date" :class="field" />
            </label>
            <div class="flex gap-2">
                <button type="submit" :disabled="busy" class="h-10 flex-1 rounded-lg bg-brand-700 px-3 text-sm font-semibold text-white hover:bg-brand-800 disabled:opacity-60">{{ busy ? 'Saving…' : 'Save homework' }}</button>
                <button v-if="card.homework" type="button" class="h-10 rounded-lg border border-slate-300 px-4 text-sm font-medium dark:border-slate-700" @click="reset">Cancel</button>
            </div>
        </form>

        <div v-else class="flex flex-1 flex-col gap-3 p-4">
            <p :class="['flex-1 whitespace-pre-line break-words text-sm', card.homework ? '' : 'text-slate-400']">{{ card.homework?.body ?? 'No homework given.' }}</p>
            <template v-if="card.homework">
                <p v-if="card.homework.due_on" class="text-xs font-semibold text-slate-500 dark:text-slate-400">Due: {{ day(card.homework.due_on) }}</p>
                <div v-if="card.can_write" class="grid grid-cols-2 gap-2">
                    <button type="button" class="h-10 rounded-lg border border-slate-300 text-sm font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" @click="editing = true">Edit</button>
                    <button type="button" :disabled="busy" class="h-10 rounded-lg border border-red-200 text-sm font-medium text-red-600 hover:bg-red-50 dark:border-red-900 dark:text-red-400 dark:hover:bg-red-950" @click="remove">Delete</button>
                </div>
            </template>
        </div>
    </article>
</template>
