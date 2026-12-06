<script setup>
import Frame from '@/Components/Library/Frame.vue'
import Modal from '@/Components/Library/Modal.vue'
import Pager from '@/Components/Pager.vue'
import { useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { act, useLibFilters } from '@/library/filters'
import { input, label, panel, plain, primary, small } from '@/library/ui'

const props = defineProps({ kind: String, kinds: Object, terms: Object, filters: Object, can: Object })
const f = useLibFilters('lib.terms', {}, props.filters)
const editing = ref(null)
const form = useForm({ kind: props.kind, name: '', is_active: true })
const tabs = computed(() => Object.entries(props.kinds).map(([k, n]) => ({ label: n, href: route('lib.terms', { kind: k }), active: k === props.kind })))

const open = (t = null) => { form.clearErrors(); Object.assign(form, { kind: props.kind, name: t?.name ?? '', is_active: t?.is_active ?? true }); editing.value = t || {} }
const save = () => {
    const done = { preserveScroll: true, onSuccess: () => { editing.value = null } }
    editing.value.id ? form.put(route('lib.terms.update', editing.value.id), done) : form.post(route('lib.terms.store'), done)
}
const toggle = (t) => act('put', route('lib.terms.update', t.id), { name: t.name, is_active: !t.is_active })
const remove = (t) => { if (confirm(`Delete "${t.name}"?`)) act('delete', route('lib.terms.destroy', t.id)) }
</script>

<template>
    <Frame scope="school" title="Library Setup" subtitle="Categories, book types, income and expense heads and payment methods used by both libraries." :tabs="tabs">
        <template #actions><button v-if="can.setup" type="button" :class="primary" @click="open()">+ Add</button></template>
        <section :class="[panel, 'mb-3 p-4']"><label :class="label" for="ts">Search</label><input id="ts" v-model="f.search" type="search" :class="[input, 'sm:max-w-xs']" /></section>
        <div :class="[panel, 'divide-y divide-slate-100 dark:divide-slate-800']">
            <div v-for="t in terms.data" :key="t.id" :class="['flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm', t.is_active ? '' : 'opacity-60']">
                <div><span class="font-medium">{{ t.name }}</span> <span class="ml-2 text-xs text-slate-500">{{ t.used }} in use</span></div>
                <div v-if="can.setup" class="flex gap-1.5">
                    <button type="button" :class="small" @click="toggle(t)">{{ t.is_active ? 'Switch off' : 'Switch on' }}</button><button type="button" :class="small" @click="open(t)">Rename</button><button v-if="!t.used" type="button" :class="[small, 'text-red-700']" @click="remove(t)">Delete</button>
                </div>
            </div>
            <p v-if="!terms.data.length" class="px-4 py-10 text-center text-sm text-slate-500">Nothing here yet.</p>
        </div>
        <Pager :page="terms" />
        <Modal v-if="editing" :title="editing.id ? 'Rename' : 'Add to ' + kinds[kind]" @close="editing = null">
            <form @submit.prevent="save">
                <label><span :class="label">Name *</span><input v-model="form.name" required maxlength="100" :class="input" /><span v-if="form.errors.name" class="text-xs text-red-600">{{ form.errors.name }}</span></label>
                <div class="mt-5 flex justify-end gap-2"><button type="button" :class="plain" @click="editing = null">Cancel</button><button type="submit" :class="primary" :disabled="form.processing">Save</button></div>
            </form>
        </Modal>
    </Frame>
</template>
