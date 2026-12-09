<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { ClockIcon, LanguageIcon, PencilSquareIcon, PlusIcon, TrashIcon, XMarkIcon } from '@heroicons/vue/24/outline';

const props = defineProps({
    shifts:  { type: Array,  default: () => [] },
    mediums: { type: Array,  default: () => [] },
    flash:   { type: Object, default: () => ({}) },
});

// one layout drives both lists
const sections = computed(() => [
    { kind: 'shifts', title: 'Shifts', one: 'shift', icon: ClockIcon, hint: 'When the class runs, for example Morning and Day.', example: 'e.g. Morning', rows: props.shifts },
    { kind: 'mediums', title: 'Mediums', one: 'medium', icon: LanguageIcon, hint: 'The language of instruction, for example Bangla and English.', example: 'e.g. English Version', rows: props.mediums },
]);

const editing = ref(null);          // { kind, one, example, row|null }
const nameInput = ref(null);
const form = useForm({ name: '', sort_order: '', is_active: true });

// every field is set by hand: after a save the form keeps what was just sent as its starting values,
// so reset() would bring the last name back into the next "Add"
const open = (s, row = null) => {
    editing.value = { kind: s.kind, one: s.one, example: s.example, row };
    form.clearErrors();
    form.name = row?.name ?? '';
    form.sort_order = row?.sort_order ?? '';
    form.is_active = row?.is_active ?? true;
    nextTick(() => nameInput.value?.focus());
};
const close = () => { editing.value = null; };

const submit = () => {
    const { kind, row } = editing.value;
    const options = { preserveScroll: true, onSuccess: (page) => { if (!page.props.flash?.error) close(); } };

    row
        ? form.put(route('class-settings.update', { kind, id: row.id }), options)
        : form.post(route('class-settings.store', { kind }), options);
};

const toggleActive = (s, row) => {
    router.put(route('class-settings.update', { kind: s.kind, id: row.id }), {
        name: row.name, sort_order: row.sort_order, is_active: !row.is_active,
    }, { preserveScroll: true });
};

const remove = (s, row) => {
    if (confirm(`Delete the ${s.one} "${row.name}"?`)) {
        router.delete(route('class-settings.destroy', { kind: s.kind, id: row.id }), { preserveScroll: true });
    }
};

const escape = (e) => { if (e.key === 'Escape') close(); };
onMounted(() => document.addEventListener('keydown', escape));
onBeforeUnmount(() => document.removeEventListener('keydown', escape));
</script>

<template>
    <Head title="Shifts & Mediums" />

    <AuthenticatedLayout>
        <div class="mx-auto max-w-[1500px] p-3 sm:p-6 lg:p-8">

            <header class="panel mb-6 border-t-4 !border-t-brand-700 p-5 dark:!border-t-brand-500">
                <p class="text-xs font-semibold uppercase tracking-wider text-brand-700 dark:text-brand-300">Academic setup</p>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Shifts &amp; Mediums</h1>
                <p class="mt-1 max-w-3xl text-sm text-slate-500 dark:text-slate-400">
                    Every class belongs to one shift and one medium, so "Class 6 A · Morning · Bangla" and
                    "Class 6 A · Day · English" are separate classes with their own students, marks and results.
                    One that classes use can be switched off but not deleted.
                </p>
            </header>

            <div class="grid items-start gap-5 lg:grid-cols-2">
                <section v-for="s in sections" :key="s.kind" class="panel min-w-0 overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4 dark:border-slate-800">
                        <div class="flex min-w-[14rem] flex-1 items-center gap-3">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 dark:bg-brand-500/15 dark:text-brand-300"><component :is="s.icon" class="h-5 w-5" aria-hidden="true" /></span>
                            <div class="min-w-0">
                                <h2 class="flex items-center gap-2 text-base font-bold text-slate-900 dark:text-white">{{ s.title }}<span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ s.rows.length }}</span></h2>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ s.hint }}</p>
                            </div>
                        </div>
                        <button type="button" class="btn btn-primary shrink-0" @click="open(s)"><PlusIcon class="h-4 w-4" aria-hidden="true" />Add {{ s.one }}</button>
                    </div>

                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        <li v-for="row in s.rows" :key="row.id" class="flex flex-wrap items-center gap-3 px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/50">
                            <div class="min-w-0 flex-1" :class="!row.is_active && 'opacity-60'">
                                <p class="truncate font-semibold text-slate-900 dark:text-white">{{ row.name }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ row.classes_count }} {{ row.classes_count === 1 ? 'class' : 'classes' }} · order {{ row.sort_order }}</p>
                            </div>
                            <button type="button" role="switch" :aria-checked="row.is_active" :aria-label="`${row.name}: active`" class="flex items-center gap-2" @click="toggleActive(s, row)">
                                <span class="relative h-5 w-9 rounded-full transition-colors" :class="row.is_active ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600'">
                                    <span class="absolute left-0.5 top-0.5 h-4 w-4 rounded-full bg-white shadow transition-transform" :class="row.is_active && 'translate-x-4'" />
                                </span>
                                <span class="w-14 text-left text-xs font-semibold" :class="row.is_active ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400'">{{ row.is_active ? 'Active' : 'Inactive' }}</span>
                            </button>
                            <span class="flex gap-1">
                                <button type="button" class="btn !h-8 !px-2" :title="`Edit ${row.name}`" :aria-label="`Edit ${row.name}`" @click="open(s, row)"><PencilSquareIcon class="h-4 w-4" aria-hidden="true" /></button>
                                <button type="button" class="btn !h-8 !px-2 !text-rose-600 dark:!text-rose-400" :title="row.classes_count ? 'Used by classes: switch it off instead' : `Delete ${row.name}`" :aria-label="`Delete ${row.name}`" :disabled="row.classes_count > 0" @click="remove(s, row)"><TrashIcon class="h-4 w-4" aria-hidden="true" /></button>
                            </span>
                        </li>
                        <li v-if="!s.rows.length" class="px-4 py-10 text-center text-sm text-slate-500 dark:text-slate-400">No {{ s.one }} yet. Add the first one.</li>
                    </ul>
                </section>
            </div>
        </div>

        <div v-if="editing" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/60 p-4" @mousedown.self="close">
            <form class="panel w-full max-w-sm shadow-2xl" role="dialog" aria-modal="true" @submit.prevent="submit">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3 dark:border-slate-800">
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ editing.row ? 'Edit' : 'Add' }} {{ editing.one }}</h2>
                    <button type="button" class="text-slate-400 hover:text-slate-700 dark:hover:text-white" aria-label="Close" @click="close"><XMarkIcon class="h-5 w-5" aria-hidden="true" /></button>
                </div>
                <div class="space-y-4 p-5">
                    <label class="block">
                        <span class="field-label">Name *</span>
                        <input ref="nameInput" v-model="form.name" type="text" maxlength="60" required class="field" :placeholder="editing.example" />
                        <span v-if="form.errors.name" class="mt-1 block text-xs text-rose-600 dark:text-rose-400">{{ form.errors.name }}</span>
                    </label>
                    <label class="block">
                        <span class="field-label">Order in lists</span>
                        <input v-model="form.sort_order" type="number" min="0" class="field" placeholder="Leave empty to put it last" />
                        <span v-if="form.errors.sort_order" class="mt-1 block text-xs text-rose-600 dark:text-rose-400">{{ form.errors.sort_order }}</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                        <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-slate-300 dark:border-slate-600 dark:bg-slate-800" /> Active: new classes can pick it
                    </label>
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-100 px-5 py-3 dark:border-slate-800">
                    <button type="button" class="btn" @click="close">Cancel</button>
                    <button type="submit" :disabled="form.processing || !String(form.name).trim()" class="btn btn-primary">{{ form.processing ? 'Saving…' : 'Save' }}</button>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
