<script setup>
import Frame from '@/Components/Library/Frame.vue'
import Modal from '@/Components/Library/Modal.vue'
import Pager from '@/Components/Pager.vue'
import { useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { act, useLibFilters } from '@/library/filters'
import { input, label, money, panel, plain, primary, select, small } from '@/library/ui'

const props = defineProps({ scope: String, books: Object, filters: Object, categories: Array, types: Array, classNames: Array, subjects: Array, groups: Array, can: Object })
const school = computed(() => props.scope === 'school')
const f = useLibFilters('lib.books', { scope: props.scope }, props.filters)
const editing = ref(null)
const blank = () => ({ code: '', title: '', author: '', publisher: '', isbn: '', edition: '', category_id: '', type_id: '', class_name: '', subject_id: '', study_group_id: '', purchase_price: 0, sale_price: 0, low_stock: 5, in_school: school.value, in_business: !school.value, is_active: true, is_public: false })
const form = useForm(blank())

const open = (b = null) => {
    form.clearErrors()
    const src = b ? Object.fromEntries(Object.keys(blank()).map((k) => [k, b[k] ?? (typeof blank()[k] === 'string' ? '' : blank()[k])])) : blank()
    Object.assign(form, src)
    editing.value = b || {}
}
const save = () => {
    const done = { preserveScroll: true, onSuccess: () => { editing.value = null } }
    editing.value.id ? form.put(route('lib.books.update', { scope: props.scope, book: editing.value.id }), done) : form.post(route('lib.books.store', props.scope), done)
}
const remove = (b) => { if (confirm(`Delete "${b.title}"?`)) act('delete', route('lib.books.destroy', { scope: props.scope, book: b.id })) }
const sort = (k) => { if (f.sort === k) f.dir = f.dir === 'asc' ? 'desc' : 'asc'; else { f.sort = k; f.dir = 'asc' } }
</script>

<template>
    <Frame :scope="scope" title="Books & Catalogue" :subtitle="school ? 'The books the school gives out free.' : 'The books the shop buys and sells, with prices.'">
        <template #actions><button v-if="can.setup" type="button" :class="primary" @click="open()">+ New book</button></template>

        <section :class="[panel, 'mb-3 grid grid-cols-2 gap-3 p-4 md:grid-cols-6']">
            <div class="col-span-2"><label :class="label" for="bs">Search title, code, ISBN, author</label><input id="bs" v-model="f.search" type="search" :class="input" /></div>
            <div><label :class="label" for="bc">Category</label><select id="bc" v-model="f.category" :class="select"><option value="">All</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select></div>
            <div><label :class="label" for="bt">Type</label><select id="bt" v-model="f.type" :class="select"><option value="">All</option><option v-for="c in types" :key="c.id" :value="c.id">{{ c.name }}</option></select></div>
            <div><label :class="label" for="bcl">Class</label><select id="bcl" v-model="f.class" :class="select"><option value="">All</option><option v-for="c in classNames" :key="c" :value="c">{{ c }}</option></select></div>
            <div><label :class="label" for="bst">Stock</label><select id="bst" v-model="f.stock" :class="select"><option value="">All</option><option value="in">In stock</option><option value="low">Low</option><option value="out">Out</option></select></div>
        </section>

        <div :class="[panel, 'overflow-x-auto']">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500 dark:bg-slate-800/50"><tr>
                    <th class="px-3 py-2">Code</th><th class="cursor-pointer px-3 py-2" @click="sort('title')">Book {{ f.sort === 'title' ? (f.dir === 'asc' ? '↑' : '↓') : '' }}</th><th class="px-3 py-2">Class / subject</th><th class="px-3 py-2">Category</th>
                    <th v-if="!school" class="cursor-pointer px-3 py-2 text-right" @click="sort('price')">Cost</th><th v-if="!school" class="px-3 py-2 text-right">Price</th>
                    <th class="cursor-pointer px-3 py-2 text-right" @click="sort('stock')">Stock {{ f.sort === 'stock' ? (f.dir === 'asc' ? '↑' : '↓') : '' }}</th><th class="px-3 py-2"></th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <tr v-for="b in books.data" :key="b.id" :class="b.is_active ? '' : 'opacity-50'">
                        <td class="whitespace-nowrap px-3 py-2 font-mono text-xs">{{ b.code }}</td>
                        <td class="px-3 py-2"><p class="font-medium">{{ b.title }} <button v-if="can.setup" type="button" :title="b.is_public ? 'Shown on the website: click to hide' : 'Click to show on the website'" :class="['ml-1 rounded-full px-2 py-0.5 align-middle text-[10px] font-semibold', b.is_public ? 'bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400']" @click="act('post', route('lib.books.public', { scope, book: b.id }))">{{ b.is_public ? '● Public' : '○ Hidden' }}</button></p><p class="text-xs text-slate-500">{{ [b.author, b.edition, b.type].filter(Boolean).join(' · ') }}</p></td>
                        <td class="px-3 py-2 text-xs">{{ [b.class_name, b.subject].filter(Boolean).join(' · ') || '—' }}</td><td class="px-3 py-2 text-xs">{{ b.category || '—' }}</td>
                        <td v-if="!school" class="px-3 py-2 text-right tabular-nums">{{ money(b.purchase_price) }}</td><td v-if="!school" class="px-3 py-2 text-right tabular-nums">{{ money(b.sale_price) }}</td>
                        <td class="px-3 py-2 text-right"><span :class="['rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums', b.stock === 0 ? 'bg-red-100 text-red-700' : b.stock <= b.low_stock ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700']">{{ b.stock }}</span></td>
                        <td class="whitespace-nowrap px-3 py-2 text-right"><template v-if="can.setup"><button type="button" :class="small" @click="open(b)">Edit</button> <button type="button" :class="[small, 'text-red-700']" @click="remove(b)">Delete</button></template></td>
                    </tr>
                </tbody>
            </table>
            <p v-if="!books.data.length" class="px-4 py-10 text-center text-sm text-slate-500">No book matches.</p>
        </div>
        <Pager :page="books" />

        <Modal v-if="editing" :title="editing.id ? 'Edit book' : 'New book'" wide @close="editing = null">
            <form @submit.prevent="save">
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="sm:col-span-2"><span :class="label">Title *</span><input v-model="form.title" required maxlength="200" :class="input" /><span v-if="form.errors.title" class="text-xs text-red-600">{{ form.errors.title }}</span></label>
                    <label><span :class="label">Code (blank = automatic)</span><input v-model="form.code" maxlength="20" :class="input" /><span v-if="form.errors.code" class="text-xs text-red-600">{{ form.errors.code }}</span></label>
                    <label><span :class="label">ISBN</span><input v-model="form.isbn" maxlength="30" :class="input" /></label>
                    <label><span :class="label">Author</span><input v-model="form.author" maxlength="150" :class="input" /></label>
                    <label><span :class="label">Publisher</span><input v-model="form.publisher" maxlength="150" :class="input" /></label>
                    <label><span :class="label">Category</span><select v-model="form.category_id" :class="select"><option value="">—</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
                    <label><span :class="label">Type</span><select v-model="form.type_id" :class="select"><option value="">—</option><option v-for="c in types" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
                    <label><span :class="label">Class</span><select v-model="form.class_name" :class="select"><option value="">—</option><option v-for="c in classNames" :key="c" :value="c">{{ c }}</option></select></label>
                    <label><span :class="label">Subject</span><select v-model="form.subject_id" :class="select"><option value="">—</option><option v-for="c in subjects" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
                    <label><span :class="label">Group</span><select v-model="form.study_group_id" :class="select"><option value="">—</option><option v-for="c in groups" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
                    <label><span :class="label">Edition</span><input v-model="form.edition" maxlength="30" :class="input" /></label>
                    <label><span :class="label">Cost price</span><input v-model="form.purchase_price" type="number" min="0" step="0.01" required :class="input" /></label>
                    <label><span :class="label">Selling price</span><input v-model="form.sale_price" type="number" min="0" step="0.01" required :class="input" /></label>
                    <label><span :class="label">Warn when stock is at or below</span><input v-model="form.low_stock" type="number" min="0" required :class="input" /></label>
                </div>
                <div class="mt-3 flex flex-wrap gap-4 text-sm">
                    <label class="flex items-center gap-2"><input v-model="form.in_school" type="checkbox" class="rounded border-slate-300" /> School Book Library</label>
                    <label class="flex items-center gap-2"><input v-model="form.in_business" type="checkbox" class="rounded border-slate-300" /> Business Library</label>
                    <label class="flex items-center gap-2"><input v-model="form.is_public" type="checkbox" class="rounded border-slate-300" /> Show on the public website (Facilities → Library)</label>
                    <label class="flex items-center gap-2"><input v-model="form.is_active" type="checkbox" class="rounded border-slate-300" /> Active</label>
                </div>
                <div class="mt-5 flex justify-end gap-2"><button type="button" :class="plain" @click="editing = null">Cancel</button><button type="submit" :class="primary" :disabled="form.processing">{{ form.processing ? 'Saving…' : 'Save' }}</button></div>
            </form>
        </Modal>
    </Frame>
</template>
