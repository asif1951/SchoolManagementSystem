<script setup>
import Frame from '@/Components/Library/Frame.vue'
import Picker from '@/Components/Library/Picker.vue'
import { Link, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { input, label, money, panel, plain, primary, select } from '@/library/ui'

const props = defineProps({ kind: String, methods: Array })
const sale = computed(() => props.kind === 'sale')
const party = ref(null)
const lines = ref([])       // {book, qty, price}
const picker = ref(null)
const form = useForm({ party_id: '', trade_date: new Date().toISOString().slice(0, 10), items: [], discount: 0, paid: 0, method_id: props.methods[0]?.id ?? '', note: '' })

const subtotal = computed(() => lines.value.reduce((s, l) => s + l.qty * l.price, 0))
const total = computed(() => Math.max(0, subtotal.value - Number(form.discount || 0)))
const due = computed(() => Math.max(0, total.value - Number(form.paid || 0)))

const add = (b) => {
    if (!b) return
    const have = lines.value.find((l) => l.book.id === b.id)
    if (have) have.qty++
    else lines.value.push({ book: b, qty: 1, price: sale.value ? b.sale_price : b.purchase_price })
    picker.value = null
}
const payAll = () => { form.paid = total.value }
const save = () => {
    form.party_id = party.value?.id ?? ''
    form.items = lines.value.map((l) => ({ book_id: l.book.id, qty: l.qty, price: l.price }))
    form.post(route('lib.trades.store', props.kind), { preserveScroll: true })
}
</script>

<template>
    <Frame scope="business" :title="sale ? 'New sale' : 'New purchase'" :subtitle="sale ? 'Stock goes down when you save.' : 'Stock goes up and the cost price is updated when you save.'">
        <template #actions><Link :href="route('lib.trades', kind)" :class="plain">Back to list</Link></template>
        <form class="grid gap-4 lg:grid-cols-3" @submit.prevent="save">
            <section :class="[panel, 'p-4 lg:col-span-2']">
                <div class="mb-3 grid gap-3 sm:grid-cols-2">
                    <div><span :class="label">{{ sale ? 'Customer (blank = walk-in, paid in full)' : 'Supplier' }}</span><Picker v-model="party" :url="route('lib.search.parties')" :params="{ kind: sale ? 'customer' : 'supplier' }" /></div>
                    <label><span :class="label">Date *</span><input v-model="form.trade_date" type="date" required :max="new Date().toISOString().slice(0, 10)" :class="input" /></label>
                </div>
                <span :class="label">Add a book</span>
                <Picker v-model="picker" :url="route('lib.search.books')" :params="{ scope: 'business' }" placeholder="Type a title, code or ISBN…" @update:model-value="add" />
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-left text-xs text-slate-500"><tr><th class="py-1">Book</th><th class="w-24 py-1">Qty</th><th class="w-32 py-1">{{ sale ? 'Price' : 'Cost' }}</th><th class="w-28 py-1 text-right">Amount</th><th class="w-8"></th></tr></thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <tr v-for="(l, i) in lines" :key="l.book.id">
                                <td class="py-1.5 pr-2"><p class="font-medium">{{ l.book.label }}</p><p v-if="sale" :class="['text-xs', l.qty > l.book.stock ? 'text-red-600' : 'text-slate-500']">{{ l.book.stock }} in stock</p></td>
                                <td class="pr-2"><input v-model.number="l.qty" type="number" min="1" :class="input" /></td><td class="pr-2"><input v-model.number="l.price" type="number" min="0" step="0.01" :class="input" /></td>
                                <td class="text-right tabular-nums">{{ money(l.qty * l.price) }}</td><td class="text-right"><button type="button" class="text-slate-400 hover:text-red-600" aria-label="Remove" @click="lines.splice(i, 1)">×</button></td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="!lines.length" class="py-6 text-center text-sm text-slate-500">No book added yet.</p>
                </div>
                <span v-if="form.errors.items" class="text-xs text-red-600">{{ form.errors.items }}</span>
            </section>

            <section :class="[panel, 'h-fit p-4']">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt>Subtotal</dt><dd class="tabular-nums">{{ money(subtotal) }}</dd></div>
                    <label class="flex items-center justify-between gap-3"><span>Discount</span><input v-model="form.discount" type="number" min="0" step="0.01" :class="[input, 'w-32 text-right']" /></label>
                    <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-semibold dark:border-slate-700"><dt>Total</dt><dd class="tabular-nums">{{ money(total) }}</dd></div>
                    <label class="flex items-center justify-between gap-3"><span>Paid now <button type="button" class="text-xs text-brand-700 underline" @click="payAll">full</button></span><input v-model="form.paid" type="number" min="0" step="0.01" :class="[input, 'w-32 text-right']" /></label>
                    <label v-if="Number(form.paid) > 0" class="flex items-center justify-between gap-3"><span>Method</span><select v-model="form.method_id" :class="[select, 'w-32']"><option v-for="m in methods" :key="m.id" :value="m.id">{{ m.name }}</option></select></label>
                    <div class="flex justify-between font-semibold" :class="due > 0 ? 'text-amber-600' : 'text-emerald-600'"><dt>Due</dt><dd class="tabular-nums">{{ money(due) }}</dd></div>
                </dl>
                <label class="mt-3 block"><span :class="label">Note</span><input v-model="form.note" maxlength="250" :class="input" /></label>
                <button type="submit" :class="[primary, 'mt-4 w-full']" :disabled="form.processing || !lines.length">{{ form.processing ? 'Saving…' : 'Save ' + (sale ? 'sale' : 'purchase') }}</button>
            </section>
        </form>
    </Frame>
</template>
