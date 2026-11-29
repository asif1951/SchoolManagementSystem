<script setup>
import RuleFields from '@/Components/Fees/RuleFields.vue'
import Shell from '@/Components/Exams/Shell.vue'
import { router } from '@inertiajs/vue3'
import { reactive, ref } from 'vue'

const props = defineProps({ rules: Object, defaults: Object, headGroups: Array, heads: Array, classNames: Array, roles: Array, overrides: Array })
const titles = { late: 'Late fee', partial: 'Part payment', advance: 'Advance payment', discount: 'Discount at collection', general: 'Rounding and month order' }
const copy = (o) => JSON.parse(JSON.stringify(o))
const global = reactive(copy(props.rules))
const busy = ref(false)
const keep = { preserveScroll: true, preserveState: true, onStart: () => { busy.value = true }, onFinish: () => { busy.value = false } }
const save = () => router.put(route('fee.rules.save'), { rules: global }, keep)

const special = reactive({ open: false, class_name: '', fee_head_id: '', groups: [], rules: copy(props.defaults) })
const add = () => Object.assign(special, { open: true, class_name: '', fee_head_id: '', groups: [], rules: copy(global) })
const edit = (o) => { Object.assign(special, { open: true, class_name: o.class_name, fee_head_id: o.fee_head_id || '', groups: Object.keys(o.rules), rules: { ...copy(global), ...copy(o.rules) } }) }
const saveSpecial = () => router.post(route('fee.rules.special'), { class_name: special.class_name || null, fee_head_id: special.fee_head_id || null, groups: special.groups, rules: Object.fromEntries(special.groups.map((g) => [g, special.rules[g]])) }, { ...keep, onSuccess: () => { special.open = false } })
const remove = (o) => { if (window.confirm('Remove these special rules?')) router.delete(route('fee.rules.special.destroy', o.id), keep) }
</script>

<template>
    <Shell title="Fee Rules" subtitle="The school's rules, with special rules for a class or a fee head where they differ.">
        <form class="space-y-3" @submit.prevent="save">
            <section v-for="(title, g) in titles" :key="g" class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900"><h2 class="mb-2 font-semibold">{{ title }}</h2><RuleFields :group="g" :rules="global[g]" :heads="heads" :roles="roles" /></section>
            <div class="flex justify-end"><button type="submit" class="btn btn-primary" :disabled="busy">Save school rules</button></div>
        </form>
        <section class="mt-8">
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Special rules for a class or fee head</h2><button type="button" class="btn" @click="add">+ Add special rules</button></div>
            <form v-if="special.open" class="mb-3 space-y-3 rounded-lg border-2 border-brand-600 bg-white p-4 dark:bg-slate-900" @submit.prevent="saveSpecial">
                <div class="grid gap-3 text-sm sm:grid-cols-2">
                    <label><span class="field-label">Class</span><select v-model="special.class_name" class="field"><option value="">Every class</option><option v-for="c in classNames" :key="c">{{ c }}</option></select></label>
                    <label><span class="field-label">Fee head</span><select v-model="special.fee_head_id" class="field" @change="special.fee_head_id && (special.groups = special.groups.filter((g) => headGroups.includes(g)))"><option value="">Every fee head</option><option v-for="h in heads" :key="h.id" :value="h.id">{{ h.name_en }}</option></select></label>
                </div>
                <fieldset class="text-sm"><legend class="field-label">Which rules differ</legend><label v-for="(title, g) in titles" :key="g" class="mr-4 inline-flex items-center gap-1.5" :class="special.fee_head_id && !headGroups.includes(g) && 'opacity-40'"><input v-model="special.groups" type="checkbox" :value="g" :disabled="!!special.fee_head_id && !headGroups.includes(g)"> {{ title }}</label></fieldset>
                <div v-for="g in special.groups" :key="g" class="rounded-md border border-slate-200 p-3 dark:border-slate-700"><h3 class="mb-2 text-sm font-semibold">{{ titles[g] }}</h3><RuleFields :group="g" :rules="special.rules[g]" :heads="heads" :roles="roles" special /></div>
                <div class="flex gap-2"><button type="submit" class="btn btn-primary" :disabled="busy || !special.groups.length || (!special.class_name && !special.fee_head_id)">Save special rules</button><button type="button" class="btn" @click="special.open = false">Cancel</button></div>
            </form>
            <p v-if="!overrides.length" class="text-sm text-slate-500">None: the school rules apply everywhere.</p>
            <article v-for="o in overrides" :key="o.id" class="mb-2 flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-900">
                <b>{{ o.class_name || 'Every class' }} · {{ o.head || 'Every fee head' }}</b><span class="text-slate-500">{{ Object.keys(o.rules).map((g) => titles[g]).join(', ') }}</span><span class="flex-1" />
                <button type="button" class="font-medium text-brand-700 hover:underline" @click="edit(o)">Edit</button><button type="button" class="text-red-700 hover:underline" @click="remove(o)">Remove</button></article>
        </section>
    </Shell>
</template>
