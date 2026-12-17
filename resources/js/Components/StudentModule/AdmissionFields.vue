<script setup>
/**
 * The admission form's student fields, as the school set them up (shown / required), for the office screen and
 * the public landing page alike. `form` is an Inertia useForm; `optional` turns every field optional (an update).
 */
import { useT } from '@/composables/useT'

defineProps({
    form: { type: Object, required: true },
    fields: { type: Array, default: () => [] },
    optional: { type: Boolean, default: false },
    brnHint: { type: String, default: '' },
})

const t = useT()
const today = new Date().toISOString().slice(0, 10)
const wide = ['name_en', 'present_address', 'permanent_address', 'previous_school']
const optionLabel = (key, o) => (key === 'gender' ? t(o.toLowerCase()) : o)

const input = 'h-11 w-full rounded-lg border bg-slate-50 px-3 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 dark:bg-slate-950 dark:text-slate-100'
const ok = 'border-slate-300 focus:border-[#12306b] focus:ring-[#12306b]/20 dark:border-slate-700'
const bad = 'border-red-400 focus:border-red-500 focus:ring-red-500/20'
const label = 'mb-1 block text-xs font-bold text-slate-700 dark:text-slate-300'
</script>

<template>
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <div v-for="f in fields" :key="f.key" :class="wide.includes(f.key) ? 'sm:col-span-2' : ''">
            <label :class="label" :for="`af_${f.key}`">{{ t(`fields.${f.key}`) }}<span v-if="f.required && !optional" class="text-red-600"> *</span></label>

            <select v-if="f.type === 'select'" :id="`af_${f.key}`" v-model="form[f.key]" :required="f.required && !optional"
                    :class="[input, form.errors[f.key] ? bad : ok]">
                <option value="">{{ t('select') }}</option>
                <option v-for="o in f.options" :key="o" :value="o">{{ optionLabel(f.key, o) }}</option>
            </select>
            <textarea v-else-if="f.type === 'textarea'" :id="`af_${f.key}`" v-model="form[f.key]" rows="2" maxlength="1000"
                      :required="f.required && !optional" :class="[input, 'h-auto min-h-[5rem] py-2', form.errors[f.key] ? bad : ok]"></textarea>
            <input v-else-if="f.type === 'date'" :id="`af_${f.key}`" v-model="form[f.key]" type="date" :max="today"
                   :required="f.required && !optional" :class="[input, form.errors[f.key] ? bad : ok]" />
            <input v-else :id="`af_${f.key}`" v-model="form[f.key]" :type="f.type === 'tel' ? 'tel' : 'text'"
                   :inputmode="f.type === 'tel' || f.key === 'brn' ? 'numeric' : undefined"
                   :placeholder="f.type === 'tel' ? '01XXXXXXXXX' : undefined" :maxlength="f.key === 'brn' ? 40 : 255"
                   :autocomplete="f.key === 'brn' ? 'off' : undefined"
                   :required="f.required && !optional" :class="[input, form.errors[f.key] ? bad : ok]" />

            <p v-if="form.errors[f.key]" class="mt-1 text-xs text-red-600" role="alert">{{ form.errors[f.key] }}</p>
            <p v-else-if="f.key === 'brn' && brnHint" class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ brnHint }}</p>
        </div>
    </div>
</template>
