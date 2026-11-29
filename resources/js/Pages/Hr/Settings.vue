<script setup>
import Shell from '@/Components/Exams/Shell.vue'
import { router } from '@inertiajs/vue3'
import { computed, reactive, ref } from 'vue'

const props = defineProps({ groups: Object, options: Object })
const group = ref(Object.keys(props.groups)[0])
const list = computed(() => props.options[group.value] ?? [])
const blank = () => ({ id: null, name: '', sort_order: '', is_active: true, term_months: 24, remind_days: 90, is_single: false, links_teacher: false, is_head: false })
const form = reactive(blank())
const pick = (g) => { group.value = g; Object.assign(form, blank()) }
const edit = (o) => Object.assign(form, { ...blank(), ...o, term_months: o.term_months ?? 24, remind_days: o.remind_days ?? 90 })
const keep = { preserveScroll: true, preserveState: true }
const save = () => {
    const data = { ...form, group: group.value, sort_order: form.sort_order === '' ? null : form.sort_order }
    const done = { ...keep, onSuccess: () => Object.assign(form, blank()) }
    form.id ? router.put(route('hr.settings.update', form.id), data, done) : router.post(route('hr.settings.store'), data, done)
}
const remove = (o) => { if (window.confirm(`Delete "${o.name}"?`)) router.delete(route('hr.settings.destroy', o.id), keep) }
</script>

<template>
    <Shell title="HR Setup" subtitle="Designations, training organizers, and committee types, positions and categories.">
        <div class="grid gap-4 lg:grid-cols-[16rem_1fr]">
            <nav class="self-start rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900">
                <button v-for="(label, k) in groups" :key="k" type="button" class="block w-full rounded-md px-3 py-2 text-left text-sm font-medium" :class="group === k ? 'bg-brand-700 text-white' : 'hover:bg-slate-100 dark:hover:bg-slate-800'" @click="pick(k)">{{ label }}</button>
            </nav>
            <section class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
                <h2 class="mb-2 font-semibold">{{ groups[group] }}</h2>
                <ul><li v-for="o in list" :key="o.id" class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 py-2 dark:border-slate-800">
                    <span :class="!o.is_active && 'text-slate-400 line-through'">{{ o.name }}<span v-if="group === 'committee_type'" class="text-slate-500"> · term {{ o.term_months }} months · remind {{ o.remind_days }} days before</span><span v-if="o.is_single" class="badge ml-1 bg-brand-100 text-brand-900">one only</span><span v-if="o.links_teacher" class="badge ml-1 bg-brand-100 text-brand-900">links teachers</span><span v-if="o.is_head" class="badge ml-1 bg-green-100 text-green-900">{{ group === 'position' ? 'approves head\'s leave' : 'head of school' }}</span></span>
                    <span class="flex gap-3"><button type="button" class="font-medium text-brand-700 hover:underline" @click="edit(o)">Edit</button><button type="button" class="text-red-700 hover:underline" @click="remove(o)">Delete</button></span></li></ul>
                <form class="mt-3 grid gap-3 border-t pt-3 sm:grid-cols-2" @submit.prevent="save">
                    <label><span class="field-label">Name</span><input v-model="form.name" class="field" maxlength="120" required></label>
                    <label><span class="field-label">Order in lists</span><input v-model="form.sort_order" type="number" min="0" class="field" placeholder="Last"></label>
                    <template v-if="group === 'committee_type'"><label><span class="field-label">Term length (months)</span><input v-model="form.term_months" type="number" min="1" max="120" class="field" required></label><label><span class="field-label">Remind before the term ends (days)</span><input v-model="form.remind_days" type="number" min="1" max="365" class="field" required></label></template>
                    <label v-if="group === 'position'" class="flex items-center gap-2"><input v-model="form.is_single" type="checkbox"> Only one member may hold it</label>
                    <label v-if="group === 'teacher_designation'" class="flex items-center gap-2"><input v-model="form.is_head" type="checkbox"> This is the head of the school</label>
                    <label v-if="group === 'position'" class="flex items-center gap-2"><input v-model="form.is_head" type="checkbox"> Approves the head teacher's leave (President)</label>
                    <label v-if="group === 'member_category'" class="flex items-center gap-2"><input v-model="form.links_teacher" type="checkbox"> Members can be linked to teacher records</label>
                    <label class="flex items-center gap-2"><input v-model="form.is_active" type="checkbox"> In use</label>
                    <div class="flex gap-2 sm:col-span-2"><button type="submit" class="btn btn-primary">{{ form.id ? 'Save' : 'Add' }}</button><button v-if="form.id" type="button" class="btn" @click="Object.assign(form, blank())">Cancel</button></div>
                </form>
            </section>
        </div>
    </Shell>
</template>
