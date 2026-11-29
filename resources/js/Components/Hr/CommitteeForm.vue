<script setup>
/** Create or edit a committee. An empty term end is worked out from the type's term length. */
import { useForm } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({ types: Array, committee: { type: Object, default: null } })
const emit = defineEmits(['close'])
const c = props.committee ?? {}
const form = useForm({ type_id: c.type_id ?? '', formed_on: c.formed_on ?? '', term_starts_on: c.term_starts_on ?? '', term_ends_on: c.term_ends_on ?? '', memo_no: c.memo_no ?? '', note: c.note ?? '', status: c.status ?? 'active', dissolved_on: c.dissolved_on ?? '', approval_document: null })
const months = computed(() => props.types.find((t) => t.id === form.type_id)?.term_months)
const save = () => form.transform((d) => ({ ...d, term_ends_on: d.term_ends_on || null, ...(props.committee ? { _method: 'put' } : {}) }))
    .post(props.committee ? route('hr.committees.update', props.committee.id) : route('hr.committees.store'), { forceFormData: true, preserveScroll: true, onSuccess: () => emit('close') })
</script>

<template>
    <form class="grid gap-3 rounded-lg border-2 border-brand-600 bg-white p-4 text-slate-800 sm:grid-cols-2 lg:grid-cols-3 dark:bg-slate-900 dark:text-slate-200" @submit.prevent="save">
        <h2 class="font-semibold sm:col-span-2 lg:col-span-3">{{ committee ? 'Edit committee' : 'New committee' }}</h2>
        <label><span class="field-label">Type *</span><select v-model="form.type_id" class="field" required><option value="" disabled>Choose</option><option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
        <label><span class="field-label">Formation date *</span><input v-model="form.formed_on" type="date" class="field" required></label>
        <label><span class="field-label">Term starts *</span><input v-model="form.term_starts_on" type="date" class="field" required></label>
        <label><span class="field-label">Term ends{{ months ? ` (empty = ${months} months)` : '' }}</span><input v-model="form.term_ends_on" type="date" class="field" :min="form.term_starts_on"></label>
        <label><span class="field-label">Approval memo / board reference</span><input v-model="form.memo_no" class="field" maxlength="150"></label>
        <label><span class="field-label">Approval document {{ committee?.document ? '(choose to replace)' : '' }}</span><input type="file" accept=".pdf,.jpg,.jpeg,.png" class="field !h-auto py-1.5" @change="form.approval_document = $event.target.files[0] || null"></label>
        <label><span class="field-label">Status</span><select v-model="form.status" class="field"><option value="active">Active</option><option value="expired">Expired</option><option value="dissolved">Dissolved</option></select></label>
        <label v-if="form.status === 'dissolved'"><span class="field-label">Dissolved on *</span><input v-model="form.dissolved_on" type="date" class="field" required></label>
        <label class="sm:col-span-2 lg:col-span-3"><span class="field-label">Note</span><input v-model="form.note" class="field" maxlength="500"></label>
        <p v-for="(e, k) in form.errors" :key="k" class="text-sm text-red-700 sm:col-span-2 lg:col-span-3">{{ e }}</p>
        <div class="flex gap-2 sm:col-span-2 lg:col-span-3"><button type="submit" class="btn btn-primary" :disabled="form.processing">Save</button><button type="button" class="btn" @click="emit('close')">Cancel</button></div>
    </form>
</template>
