<script setup>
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
const day = (d) => new Date(`${d}T00:00:00`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' })

const starters = ['Read page ', 'Solve exercise ', 'Write ', 'Learn by heart ']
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

const field = 'rounded-lg border-slate-300 bg-white text-sm text-slate-900 focus:border-brand-600 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100'
</script>

<template>
    <article :class="['flex flex-col rounded-xl border bg-white p-4 shadow-sm dark:bg-slate-900', card.homework ? 'border-green-300 dark:border-green-900' : 'border-slate-200 dark:border-slate-800']">
        <header class="mb-3 flex items-start justify-between gap-2">
            <div class="min-w-0">
                <h2 class="truncate text-base font-semibold text-slate-900 dark:text-white">{{ card.subject }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400">{{ card.class }}</p>
                <p class="text-xs text-slate-400 dark:text-slate-500">{{ [card.periods.join(', '), card.teacher].filter(Boolean).join(' — ') }}</p>
            </div>
            <span :class="['shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold', card.homework ? 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300']">
                {{ card.homework ? '✓ Given' : 'Not given' }}
            </span>
        </header>

        <form v-if="showForm" class="flex flex-1 flex-col gap-2" @submit.prevent="save">
            <p v-if="card.previous" class="line-clamp-2 rounded-md bg-slate-50 px-2 py-1 text-xs text-slate-500 dark:bg-slate-950 dark:text-slate-400" :title="card.previous.body">
                Last ({{ day(card.previous.date) }}): {{ card.previous.body }}
            </p>
            <textarea ref="box" v-model="body" rows="3" maxlength="2000" :aria-label="`Homework of ${card.subject}, ${card.class}`" placeholder="Write the homework…"
                      :class="['w-full flex-1', field]" @keydown.ctrl.enter.prevent="save" @keydown.meta.enter.prevent="save" />
            <div class="flex flex-wrap gap-1">
                <button v-for="s in starters" :key="s" type="button" class="rounded-full border border-slate-200 px-2 py-0.5 text-xs text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800" @click="start(s)">+ {{ s.trim() }}</button>
            </div>
            <label class="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                Due date
                <input v-model="due" type="date" :min="date" :class="['py-1', field]" />
            </label>
            <div v-if="card.sections.length" class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                <span class="text-slate-500 dark:text-slate-400">Give the same to:</span>
                <label v-for="s in card.sections" :key="s.id" class="flex items-center gap-1">
                    <input v-model="also" type="checkbox" :value="s.id" class="rounded border-slate-300 text-brand-700 focus:ring-brand-600 dark:border-slate-700 dark:bg-slate-950" />{{ s.label }}
                </label>
            </div>
            <div class="flex gap-2">
                <button type="submit" :disabled="busy" class="flex-1 rounded-lg bg-brand-700 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-800 disabled:opacity-60">{{ busy ? 'Saving…' : 'Save homework' }}</button>
                <button v-if="card.homework" type="button" class="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700" @click="reset">Cancel</button>
            </div>
        </form>

        <div v-else-if="card.homework" class="flex flex-1 flex-col gap-2">
            <p class="flex-1 whitespace-pre-line break-words text-sm">{{ card.homework.body }}</p>
            <p v-if="card.homework.due_on" class="text-xs text-slate-500 dark:text-slate-400">Due: {{ day(card.homework.due_on) }}</p>
            <div v-if="card.can_write" class="flex gap-2">
                <button type="button" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" @click="editing = true">Edit</button>
                <button type="button" :disabled="busy" class="rounded-lg px-3 py-1.5 text-sm font-medium text-red-600 hover:bg-red-50 dark:hover:bg-red-950" @click="remove">Delete</button>
            </div>
        </div>

        <p v-else class="text-sm text-slate-400">No homework given.</p>
    </article>
</template>
