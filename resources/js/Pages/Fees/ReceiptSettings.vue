<script setup>
import ReceiptSheet from '@/Components/Fees/ReceiptSheet.vue'
import Shell from '@/Components/Exams/Shell.vue'
import { router, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({ settings: Object, frame: Object, sample: Object, options: Object })
const form = useForm(JSON.parse(JSON.stringify(props.settings)))
const preview = computed(() => ({ ...props.frame, settings: form.data() }))
const number = computed(() => form.format.replace('{PREFIX}', form.prefix).replace('{YEAR}', props.sample.date.slice(0, 4)).replace(/\{SEQ(?::(\d))?\}/, (m, n) => '1'.padStart(Number(n || 1), '0')))
const sample = computed(() => ({ ...props.sample, number: number.value }))
const upload = (who, event) => { const image = event.target.files[0]; if (image) router.post(route('fee.receipt-settings.signature'), { who, image }, { forceFormData: true, preserveScroll: true, preserveState: true }); event.target.value = '' }
const removeImage = (who) => router.post(route('fee.receipt-settings.signature'), { who }, { preserveScroll: true, preserveState: true })
</script>

<template>
    <Shell title="Receipt Settings" subtitle="How the money receipt looks. The preview changes as you do.">
        <div class="grid gap-4 xl:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]">
            <form class="space-y-3 text-sm" @submit.prevent="form.put(route('fee.receipt-settings.save'), { preserveScroll: true, preserveState: true })">
                <fieldset class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900"><legend class="px-1 font-semibold">Paper and copies</legend>
                    <label class="block"><span class="field-label">Paper</span><select v-model="form.paper" class="field"><option v-for="(l, k) in options.papers" :key="k" :value="k">{{ l }}</option></select></label>
                    <div class="mt-2"><label v-for="(l, k) in options.copies" :key="k" class="mr-4 inline-flex items-center gap-1.5"><input v-model="form.copies" type="checkbox" :value="k"> {{ l }}</label></div>
                    <div v-if="form.paper === 'custom'" class="mt-2 grid grid-cols-2 gap-2"><label><span class="field-label">Width (mm)</span><input v-model.number="form.custom_w" type="number" min="50" max="420" class="field"></label><label><span class="field-label">Height (mm)</span><input v-model.number="form.custom_h" type="number" min="50" max="600" class="field"></label></div>
                    <label class="mt-2 flex items-center gap-1.5"><input v-model="form.separate" type="checkbox"> Each copy on its own page</label>
                    <div class="mt-2 grid grid-cols-2 gap-2"><label><span class="field-label">Language</span><select v-model="form.language" class="field"><option value="en">English</option><option value="bn">বাংলা</option><option value="both">Both</option></select></label>
                        <label><span class="field-label">Amount in words</span><select v-model="form.words" class="field"><option value="none">Not shown</option><option value="en">English</option><option value="bn">বাংলা</option><option value="both">Both</option></select></label></div>
                </fieldset>
                <fieldset class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900"><legend class="px-1 font-semibold">Look</legend>
                    <div class="grid grid-cols-2 gap-2"><label><span class="field-label">Font size (px)</span><input v-model.number="form.font" type="number" min="8" max="18" class="field"></label>
                        <label><span class="field-label">Border</span><select v-model="form.border" class="field"><option v-for="(l, k) in options.borders" :key="k" :value="k">{{ l }}</option></select></label>
                        <label><span class="field-label">Amount column width (%)</span><input v-model.number="form.col_amount" type="number" min="10" max="40" class="field"></label>
                        <label><span class="field-label">Period column width (%)</span><input v-model.number="form.col_period" type="number" min="10" max="40" class="field"></label></div>
                    <div class="mt-2 grid grid-cols-3 gap-2"><label v-for="(l, k) in options.copies" :key="k"><span class="field-label">Title: {{ l }}</span><input v-model="form.titles[k]" class="field" maxlength="30"></label></div>
                </fieldset>
                <fieldset class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900"><legend class="px-1 font-semibold">Header</legend>
                    <div class="grid grid-cols-2 gap-1"><label v-for="(l, k) in options.header" :key="k" class="flex items-center gap-1.5"><input v-model="form.header[k]" type="checkbox"> {{ l }}</label></div>
                    <label class="mt-2 block"><span class="field-label">EIIN</span><input v-model="form.eiin" class="field" maxlength="20"></label>
                    <label class="mt-2 block"><span class="field-label">Custom header text</span><input v-model="form.header_text" class="field" maxlength="200"></label>
                    <p class="mt-2 text-xs text-slate-500">Name, logo, address, phone and email come from the school settings.</p>
                </fieldset>
                <fieldset class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900"><legend class="px-1 font-semibold">Fields shown</legend>
                    <div class="grid grid-cols-2 gap-1"><label v-for="(l, k) in options.fields" :key="k" class="flex items-center gap-1.5"><input v-model="form.fields[k]" type="checkbox"> {{ l }}</label></div></fieldset>
                <fieldset class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900"><legend class="px-1 font-semibold">Footer</legend>
                    <label class="block"><span class="field-label">Note or terms</span><textarea v-model="form.footer" class="field !h-auto" rows="2" maxlength="500" /></label>
                    <div v-for="(l, who) in options.signatures" :key="who" class="mt-2 flex flex-wrap items-center gap-2"><label class="flex w-40 items-center gap-1.5"><input v-model="form.signatures[who]" type="checkbox"> {{ l }} signs</label>
                        <label class="cursor-pointer font-medium text-brand-700 hover:underline">{{ frame.signatures[who] ? 'Change picture' : 'Upload picture' }}<input type="file" accept="image/png,image/jpeg" class="sr-only" @change="upload(who, $event)"></label>
                        <button v-if="frame.signatures[who]" type="button" class="text-red-700 hover:underline" @click="removeImage(who)">Remove</button></div>
                    <label class="mt-2 flex items-center gap-1.5"><input v-model="form.qr" type="checkbox"> QR code to check the receipt online</label>
                </fieldset>
                <fieldset class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900"><legend class="px-1 font-semibold">Receipt number</legend>
                    <div class="grid grid-cols-2 gap-2"><label><span class="field-label">Prefix</span><input v-model="form.prefix" class="field font-mono" maxlength="8" required></label><label><span class="field-label">Format</span><input v-model="form.format" class="field font-mono" maxlength="30" required></label></div>
                    <p class="mt-1">Example: <b class="font-mono">{{ number }}</b></p></fieldset>
                <p v-for="(e, k) in form.errors" :key="k" class="text-red-700">{{ e }}</p>
                <button type="submit" class="btn btn-primary" :disabled="form.processing || !form.copies.length">Save receipt settings</button>
            </form>
            <div class="min-w-0 overflow-auto rounded-lg border border-slate-200 bg-slate-200 p-3 xl:sticky xl:top-4 xl:max-h-[85vh] xl:self-start dark:border-slate-700 dark:bg-slate-800" aria-label="Preview">
                <div class="origin-top-left" style="zoom: 0.8"><ReceiptSheet :data="sample" :frame="preview" /></div>
            </div>
        </div>
    </Shell>
</template>
