<script setup>
import Frame from '@/Components/Sms/Frame.vue'
import Modal from '@/Components/Library/Modal.vue'
import Pager from '@/Components/Pager.vue'
import { router, useForm } from '@inertiajs/vue3'
import { computed, nextTick, ref } from 'vue'
import { useLibFilters } from '@/library/filters'
import { count } from '@/sms/text'
import { area, input, label, panel, plain, primary, select, small } from '@/library/ui'

const props = defineProps({ tab: String, rows: Object, filters: Object, variables: Object, categories: Array, can: Object })
const f = useLibFilters('sms.templates.index', {}, props.filters)
const tabs = computed(() => [{ label: 'Templates', href: route('sms.templates.index'), active: props.tab === 'templates' }, { label: 'Categories', href: route('sms.templates.index', { tab: 'categories' }), active: props.tab === 'categories' }])

const editing = ref(null)
const box = ref(null)
const form = useForm({ name: '', category_id: '', body: '', is_active: true })
const stats = computed(() => count(form.body))
const open = (t = null) => { form.clearErrors(); Object.assign(form, { name: t?.name ?? '', category_id: t?.category_id ?? '', body: t?.body ?? '', is_active: t?.is_active ?? true }); editing.value = t || {} }
const put = async (key) => {
    const el = box.value; const at = el.selectionStart ?? form.body.length
    form.body = form.body.slice(0, at) + `{${key}}` + form.body.slice(el.selectionEnd ?? at)
    await nextTick(); el.focus(); el.selectionStart = el.selectionEnd = at + key.length + 2
}
const save = () => {
    const done = { preserveScroll: true, onSuccess: () => { editing.value = null } }
    editing.value.id ? form.put(route('sms.templates.update', editing.value.id), done) : form.post(route('sms.templates.store'), done)
}
const toggle = (t) => router.put(route('sms.templates.update', t.id), { name: t.name, category_id: t.category_id, body: t.body, is_active: !t.is_active }, { preserveScroll: true, preserveState: true })
const remove = (t) => { if (confirm(`Delete the template "${t.name}"?`)) router.delete(route('sms.templates.destroy', t.id), { preserveScroll: true, preserveState: true }) }

// categories
const cat = ref(null)
const catForm = useForm({ name: '', is_active: true })
const openCat = (c = null) => { catForm.clearErrors(); Object.assign(catForm, { name: c?.name ?? '', is_active: c?.is_active ?? true }); cat.value = c || {} }
const saveCat = () => {
    const done = { preserveScroll: true, onSuccess: () => { cat.value = null } }
    cat.value.id ? catForm.put(route('sms.templates.categories.update', cat.value.id), done) : catForm.post(route('sms.templates.categories.store'), done)
}
const toggleCat = (c) => router.put(route('sms.templates.categories.update', c.id), { name: c.name, is_active: !c.is_active }, { preserveScroll: true, preserveState: true })
const removeCat = (c) => { if (confirm(`Delete the category "${c.name}"?`)) router.delete(route('sms.templates.categories.destroy', c.id), { preserveScroll: true, preserveState: true }) }
</script>

<template>
    <Frame title="SMS List" subtitle="Reusable messages with details that fill in by themselves, and the categories they belong to." :tabs="tabs">
        <template #actions>
            <button v-if="tab === 'templates' && can.templates" type="button" :class="primary" @click="open()">+ New template</button>
            <button v-if="tab === 'categories' && can.templates" type="button" :class="primary" @click="openCat()">+ New category</button>
        </template>

        <section :class="[panel, 'mb-3 grid grid-cols-2 gap-3 p-4 md:grid-cols-4']">
            <div class="col-span-2"><label :class="label" for="ts">Search</label><input id="ts" v-model="f.search" type="search" :class="input" /></div>
            <div v-if="tab === 'templates'"><label :class="label" for="tc">Category</label><select id="tc" v-model="f.category" :class="select"><option value="">All</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select></div>
            <div><label :class="label" for="tst">Status</label><select id="tst" v-model="f.status" :class="select"><option value="">All</option><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
        </section>

        <div v-if="tab === 'templates'" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <article v-for="t in rows.data" :key="t.id" :class="[panel, 'flex flex-col p-4', t.is_active ? '' : 'opacity-60']">
                <div class="flex items-start justify-between gap-2"><div class="min-w-0"><h2 class="font-semibold">{{ t.name }}</h2><p class="text-xs text-slate-500">{{ t.category || 'No category' }}</p></div>
                    <button v-if="can.templates" type="button" :class="['flex-none rounded-full px-2.5 py-1 text-xs font-semibold', t.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600']" @click="toggle(t)">{{ t.is_active ? 'Active' : 'Off' }}</button></div>
                <p class="mt-2 flex-1 whitespace-pre-wrap break-words text-sm text-slate-600 dark:text-slate-300">{{ t.body }}</p>
                <p class="mt-2 text-xs text-slate-500">{{ t.segments }} SMS part(s) before the details fill in</p>
                <div v-if="can.templates" class="mt-3 flex gap-1.5"><button type="button" :class="small" @click="open(t)">Edit</button><button type="button" :class="[small, 'ml-auto text-red-700']" @click="remove(t)">Delete</button></div>
            </article>
            <p v-if="!rows.data.length" class="rounded-lg border border-dashed border-slate-300 px-4 py-10 text-center text-sm text-slate-500 sm:col-span-2 lg:col-span-3 dark:border-slate-700">No template matches.</p>
        </div>

        <div v-else :class="[panel, 'divide-y divide-slate-100 dark:divide-slate-800']">
            <div v-for="c in rows.data" :key="c.id" :class="['flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm', c.is_active ? '' : 'opacity-60']">
                <div><span class="font-medium">{{ c.name }}</span> <span class="ml-2 text-xs text-slate-500">{{ c.templates }} template(s)</span></div>
                <div v-if="can.templates" class="flex gap-1.5"><button type="button" :class="small" @click="toggleCat(c)">{{ c.is_active ? 'Switch off' : 'Switch on' }}</button><button type="button" :class="small" @click="openCat(c)">Rename</button><button type="button" :class="[small, 'text-red-700']" @click="removeCat(c)">Delete</button></div>
            </div>
            <p v-if="!rows.data.length" class="px-4 py-10 text-center text-sm text-slate-500">No category matches.</p>
        </div>
        <Pager :page="rows" />

        <Modal v-if="editing" :title="editing.id ? 'Edit template' : 'New template'" wide @close="editing = null">
            <form @submit.prevent="save">
                <div class="grid gap-3 sm:grid-cols-2">
                    <label><span :class="label">Name *</span><input v-model="form.name" required maxlength="100" :class="input" /><span v-if="form.errors.name" class="text-xs text-red-600">{{ form.errors.name }}</span></label>
                    <label><span :class="label">Category</span><select v-model="form.category_id" :class="select"><option value="">—</option><option v-for="c in categories.filter((x) => x.is_active || x.id === form.category_id)" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
                </div>
                <label class="mt-3 block"><span :class="label">Message *</span><textarea ref="box" v-model="form.body" rows="5" maxlength="1000" required :class="area"></textarea><span v-if="form.errors.body" class="text-xs text-red-600">{{ form.errors.body }}</span></label>
                <p class="mt-1 text-xs" :class="stats.segments > 1 ? 'text-amber-600' : 'text-slate-500'">{{ stats.chars }} characters · {{ stats.segments }} SMS part(s) · {{ stats.unicode ? 'Bangla / special letters: 70 per part (67 when long)' : 'English: 160 per part (153 when long)' }}. Details are counted as typed; the real length depends on the name filled in.</p>
                <p :class="[label, 'mt-3']">Click to put a detail where the cursor is</p>
                <div class="flex flex-wrap gap-1"><button v-for="(n, k) in variables" :key="k" type="button" :class="small" @click="put(k)">{{ n }}</button></div>
                <label class="mt-3 flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" /> Active</label>
                <div class="mt-5 flex justify-end gap-2"><button type="button" :class="plain" @click="editing = null">Cancel</button><button type="submit" :class="primary" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Save' }}</button></div>
            </form>
        </Modal>
        <Modal v-if="cat" :title="cat.id ? 'Rename category' : 'New category'" @close="cat = null">
            <form @submit.prevent="saveCat"><label><span :class="label">Name *</span><input v-model="catForm.name" required maxlength="80" :class="input" /><span v-if="catForm.errors.name" class="text-xs text-red-600">{{ catForm.errors.name }}</span></label>
                <div class="mt-5 flex justify-end gap-2"><button type="button" :class="plain" @click="cat = null">Cancel</button><button type="submit" :class="primary" :disabled="catForm.processing">Save</button></div></form>
        </Modal>
    </Frame>
</template>
