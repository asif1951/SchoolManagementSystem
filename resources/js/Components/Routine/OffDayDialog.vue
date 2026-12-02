<script setup>
/**
 * Add or change an off day (holiday, vacation, closure) or an extra school day (make-up day).
 * Saved as an Academic Calendar entry, so the routine, attendance and the teaching plan all follow it.
 */
import { useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const props = defineProps({
    entry: { type: Object, default: null },          // null = a new one
    preset: { type: Object, default: () => ({}) },   // values for a new one, e.g. { starts_on, class_ids }
    types: { type: Object, required: true },         // { holiday: 'Holiday', … }
    classes: { type: Array, default: () => [] },     // [{ id, label }]
    days: { type: Array, default: () => [] },        // [{ id, en }]
})
const emit = defineEmits(['close', 'saved', 'failed'])

const e = props.entry
const p = props.preset
const form = useForm({
    type: e?.type ?? p.type ?? 'holiday',
    title: e?.title ?? p.title ?? '',
    title_bn: e?.title_bn ?? '',
    starts_on: e?.starts_on ?? p.starts_on ?? '',
    ends_on: e?.ends_on ?? p.ends_on ?? p.starts_on ?? '',
    audience: e?.audience ?? (p.class_ids?.length ? 'classes' : 'all'),
    class_ids: [...(e?.class_ids ?? p.class_ids ?? [])],
    repeat: e?.repeat ?? 'none',
    follows_day: e?.follows_day ?? null,
    note: e?.note ?? '',
})

const makeup = computed(() => form.type === 'makeup')
const canRepeat = computed(() => ['holiday', 'vacation'].includes(form.type) && form.audience === 'all')
const classSearch = ref('')
const shownClasses = computed(() => {
    const q = classSearch.value.trim().toLowerCase()
    return q ? props.classes.filter((c) => c.label.toLowerCase().includes(q)) : props.classes
})

const toggleAll = (on) => {
    const ids = shownClasses.value.map((c) => c.id)
    form.class_ids = on ? [...new Set([...form.class_ids, ...ids])] : form.class_ids.filter((id) => !ids.includes(id))
}

const submit = () => {
    if (!form.ends_on || form.ends_on < form.starts_on) form.ends_on = form.starts_on
    if (!canRepeat.value) form.repeat = 'none'
    if (!makeup.value) form.follows_day = null

    const opts = {
        preserveScroll: true,
        onSuccess: () => emit('saved'),
        onError: (errors) => emit('failed', Object.values(errors)[0]),
    }

    e ? form.put(route('routine.off-days.update', e.id), opts) : form.post(route('routine.off-days.store'), opts)
}
</script>

<template>
    <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4 sm:p-8" @mousedown.self="emit('close')">
        <form class="w-full max-w-lg rounded-lg bg-white shadow-xl dark:bg-slate-900" role="dialog" aria-modal="true" aria-labelledby="offday-title" @submit.prevent="submit">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <h2 id="offday-title" class="text-base font-semibold text-slate-900 dark:text-white">{{ e ? 'Change' : 'Add' }} {{ makeup ? 'an extra school day' : 'an off day' }}</h2>
                <button type="button" class="text-xl leading-none text-slate-400 hover:text-slate-700" aria-label="Close" @click="emit('close')">×</button>
            </div>

            <div class="space-y-4 px-5 py-5 text-sm">
                <div>
                    <label class="field-label" for="od-type">Kind</label>
                    <select id="od-type" v-model="form.type" class="field">
                        <option v-for="(label, key) in types" :key="key" :value="key">{{ label }}{{ key === 'makeup' ? ' (extra school day)' : '' }}</option>
                    </select>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        {{ makeup ? 'The school opens on a day that would be off; choose which weekday’s routine runs.' : 'No classes on these dates: the routine skips them.' }}
                    </p>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="field-label" for="od-title">Title</label>
                        <input id="od-title" v-model="form.title" class="field" maxlength="150" required placeholder="e.g. Victory Day" />
                        <p v-if="form.errors.title" class="mt-1 text-xs text-red-600">{{ form.errors.title }}</p>
                    </div>
                    <div>
                        <label class="field-label" for="od-title-bn">Title (Bangla, optional)</label>
                        <input id="od-title-bn" v-model="form.title_bn" class="field" maxlength="150" lang="bn" />
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="field-label" for="od-from">From</label>
                        <input id="od-from" v-model="form.starts_on" type="date" class="field" required />
                        <p v-if="form.errors.starts_on" class="mt-1 text-xs text-red-600">{{ form.errors.starts_on }}</p>
                    </div>
                    <div>
                        <label class="field-label" for="od-to">To</label>
                        <input id="od-to" v-model="form.ends_on" type="date" class="field" :min="form.starts_on" />
                        <p v-if="form.errors.ends_on" class="mt-1 text-xs text-red-600">{{ form.errors.ends_on }}</p>
                    </div>
                </div>

                <div v-if="makeup">
                    <label class="field-label" for="od-follows">Routine of</label>
                    <select id="od-follows" v-model="form.follows_day" class="field">
                        <option :value="null">The same weekday</option>
                        <option v-for="d in days" :key="d.id" :value="d.id">{{ d.en }}</option>
                    </select>
                    <p v-if="form.errors.follows_day" class="mt-1 text-xs text-red-600">{{ form.errors.follows_day }}</p>
                </div>

                <fieldset>
                    <legend class="field-label">For</legend>
                    <div class="flex gap-4">
                        <label class="inline-flex items-center gap-2"><input v-model="form.audience" type="radio" value="all" /> The whole school</label>
                        <label class="inline-flex items-center gap-2"><input v-model="form.audience" type="radio" value="classes" /> Chosen classes</label>
                    </div>
                </fieldset>

                <div v-if="form.audience === 'classes'" class="rounded-md border border-slate-200 p-3 dark:border-slate-700">
                    <div class="mb-2 flex items-center gap-2">
                        <input v-model="classSearch" type="search" class="field !h-8" placeholder="Find a class" aria-label="Find a class" />
                        <button type="button" class="btn !h-8 shrink-0" @click="toggleAll(true)">All</button>
                        <button type="button" class="btn !h-8 shrink-0" @click="toggleAll(false)">None</button>
                    </div>
                    <div class="grid max-h-48 grid-cols-1 gap-1 overflow-y-auto sm:grid-cols-2">
                        <label v-for="c in shownClasses" :key="c.id" class="inline-flex items-center gap-2 rounded px-1 py-0.5 hover:bg-slate-50 dark:hover:bg-slate-800">
                            <input v-model="form.class_ids" type="checkbox" :value="c.id" /> {{ c.label }}
                        </label>
                    </div>
                    <p class="mt-2 text-xs text-slate-500">{{ form.class_ids.length }} chosen</p>
                    <p v-if="form.errors.class_ids" class="mt-1 text-xs text-red-600">{{ form.errors.class_ids }}</p>
                </div>

                <label v-if="canRepeat" class="inline-flex items-center gap-2">
                    <input v-model="form.repeat" type="checkbox" true-value="english" false-value="none" /> Every year on the same date
                </label>
                <p v-if="form.errors.repeat" class="text-xs text-red-600">{{ form.errors.repeat }}</p>

                <div>
                    <label class="field-label" for="od-note">Note (optional)</label>
                    <textarea id="od-note" v-model="form.note" class="field !h-auto py-2" rows="2" maxlength="500"></textarea>
                </div>

                <p v-if="form.errors.calendar" class="text-xs text-red-600">{{ form.errors.calendar }}</p>
            </div>

            <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                <button type="button" class="btn" @click="emit('close')">Cancel</button>
                <button type="submit" class="btn btn-primary" :disabled="form.processing">{{ form.processing ? 'Saving…' : (e ? 'Save changes' : 'Add') }}</button>
            </div>
        </form>
    </div>
</template>
