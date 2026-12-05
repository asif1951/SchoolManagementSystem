<script setup>
import Frame from '@/Components/Certificates/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, nextTick, ref } from 'vue'
import { useFilters } from '@/composables/useFilters'
import { wordingFields } from '@/certificates/core'
import { area, input, label, panel, plain, primary, select, small } from '@/certificates/ui'

const props = defineProps({ types: { type: Object, required: true }, filters: { type: Object, required: true }, audiences: { type: Object, required: true } })

const filters = useFilters('certs.types.index', props.filters)
const editing = ref(null)                 // the type being changed, {} for a new one
const form = useForm({ name: '', code: '', audience: 'student', title: '', body: '', is_active: true })
const wording = ref(null)
const words = computed(() => wordingFields(form.audience))

const open = (t = null) => {
    form.clearErrors()
    Object.assign(form, t ? { name: t.name, code: t.code, audience: t.audience, title: t.title, body: t.body, is_active: t.is_active } : { name: '', code: '', audience: 'student', title: '', body: 'This is to certify that {name} ', is_active: true })
    editing.value = t || {}
}
const put = async (key) => {
    const box = wording.value
    const at = box.selectionStart ?? form.body.length
    form.body = form.body.slice(0, at) + `{${key}}` + form.body.slice(box.selectionEnd ?? at)
    await nextTick()
    box.focus()
    box.selectionStart = box.selectionEnd = at + key.length + 2
}
const save = () => {
    const done = { preserveScroll: true, onSuccess: () => { editing.value = null } }
    editing.value.id ? form.put(route('certs.types.update', editing.value.id), done) : form.post(route('certs.types.store'), done)
}
const toggle = (t) => router.put(route('certs.types.update', t.id), { name: t.name, code: t.code, audience: t.audience, title: t.title, body: t.body, is_active: !t.is_active }, { preserveScroll: true, preserveState: true })
const remove = (t) => { if (confirm(`Delete the type "${t.name}"? Its saved templates go with it.`)) router.delete(route('certs.types.destroy', t.id), { preserveScroll: true, preserveState: true }) }
</script>

<template>
    <Frame title="Certificate Type Setup" subtitle="The kinds of certificate your school gives, each with its usual wording.">
        <template #actions><button type="button" :class="primary" @click="open()">+ New type</button></template>

        <section :class="[panel, 'mb-3 grid grid-cols-1 gap-3 p-4 sm:grid-cols-3']">
            <div><label :class="label" for="ts">Search name or code</label><input id="ts" v-model="filters.search" type="search" :class="input" /></div>
            <div><label :class="label" for="ta">Given to</label><select id="ta" v-model="filters.audience" :class="select"><option value="">Everyone</option><option v-for="(n, k) in audiences" :key="k" :value="k">{{ n }}</option></select></div>
            <div><label :class="label" for="tst">Status</label><select id="tst" v-model="filters.status" :class="select"><option value="">All</option><option value="active">Active</option><option value="inactive">Switched off</option></select></div>
        </section>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <article v-for="t in types.data" :key="t.id" :class="[panel, 'flex flex-col p-4', t.is_active ? '' : 'opacity-60']">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0"><h2 class="font-semibold">{{ t.name }}</h2><p class="text-xs text-slate-500"><span class="font-mono">{{ t.code }}</span> · {{ audiences[t.audience] }}</p></div>
                    <button type="button" :class="['flex-none rounded-full px-2.5 py-1 text-xs font-semibold', t.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600']" @click="toggle(t)">{{ t.is_active ? 'Active' : 'Off' }}</button>
                </div>
                <p class="mt-2 line-clamp-3 flex-1 text-sm text-slate-500">{{ t.body }}</p>
                <p class="mt-2 text-xs text-slate-500">{{ t.issues_count }} issued · {{ t.templates_count }} template(s)</p>
                <div class="mt-3 flex flex-wrap gap-1.5">
                    <button type="button" :class="small" @click="open(t)">Edit</button>
                    <Link :href="route('certs.templates.index', { type: t.id })" :class="small">Templates</Link>
                    <Link v-if="t.is_active" :href="route('certs.issue.create', { type: t.id })" :class="small">Issue</Link>
                    <button v-if="!t.issues_count" type="button" :class="[small, 'ml-auto text-red-700']" @click="remove(t)">Delete</button>
                </div>
            </article>
        </div>
        <p v-if="!types.data.length" class="rounded-lg border border-dashed border-slate-300 px-4 py-10 text-center text-sm text-slate-500 dark:border-slate-700">No certificate type matches.</p>
        <Pager :page="types" />

        <div v-if="editing" class="fixed inset-0 z-50 flex items-start justify-center overflow-auto bg-black/50 p-3 sm:items-center" @click.self="editing = null">
            <form :class="[panel, 'w-full max-w-2xl p-5 shadow-2xl']" @submit.prevent="save">
                <h2 class="mb-4 text-lg font-semibold">{{ editing.id ? 'Edit type' : 'New certificate type' }}</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label><span :class="label">Name *</span><input v-model="form.name" type="text" maxlength="100" required :class="input" /><span v-if="form.errors.name" class="text-xs text-red-600">{{ form.errors.name }}</span></label>
                    <label><span :class="label">Code (starts every number) *</span><input v-model="form.code" type="text" maxlength="6" required placeholder="TST" :disabled="editing.issues_count > 0" :class="[input, 'uppercase disabled:opacity-60']" /><span v-if="form.errors.code" class="text-xs text-red-600">{{ form.errors.code }}</span></label>
                    <label><span :class="label">Given to *</span><select v-model="form.audience" :disabled="editing.issues_count > 0" :class="[select, 'disabled:opacity-60']"><option v-for="(n, k) in audiences" :key="k" :value="k">{{ n }}</option></select></label>
                    <label><span :class="label">Heading on the certificate *</span><input v-model="form.title" type="text" maxlength="150" required :class="input" /></label>
                </div>
                <label class="mt-3 block"><span :class="label">Wording *</span><textarea ref="wording" v-model="form.body" rows="6" maxlength="2000" required :class="area"></textarea><span v-if="form.errors.body" class="text-xs text-red-600">{{ form.errors.body }}</span></label>
                <p :class="label">Click to put a detail where the cursor is; it is filled in for each person.</p>
                <div class="flex max-h-28 flex-wrap gap-1 overflow-auto"><button v-for="[k, n] in words" :key="k" type="button" :class="small" @click="put(k)">{{ n }}</button></div>
                <label class="mt-3 flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" /> Active (can be issued)</label>
                <div class="mt-5 flex justify-end gap-2"><button type="button" :class="plain" @click="editing = null">Cancel</button><button type="submit" :class="primary" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Save' }}</button></div>
            </form>
        </div>
    </Frame>
</template>
