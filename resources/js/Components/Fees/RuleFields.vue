<script setup>
/** The fields of one group of fee rules; edits the given object. */
defineProps({ group: String, rules: Object, heads: Array, roles: Array, special: Boolean })
</script>

<template>
    <div class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
        <template v-if="group === 'late'">
            <label class="flex items-center gap-2 sm:col-span-2 lg:col-span-3"><input v-model="rules.enabled" type="checkbox"> Charge a late fee</label>
            <label><span class="field-label">How it is charged</span><select v-model="rules.type" class="field"><option value="fixed_once">A fixed amount once</option><option value="per_day">A fixed amount per day late</option><option value="per_month">A fixed amount per month late</option><option value="percent">A percentage of the due</option></select></label>
            <label><span class="field-label">{{ rules.type === 'percent' ? 'Percentage' : 'Amount (৳)' }}</span><input v-model="rules.value" type="number" min="0" step="0.01" class="field"></label>
            <label><span class="field-label">Grace days after the due date</span><input v-model="rules.grace_days" type="number" min="0" max="365" class="field"></label>
            <label><span class="field-label">Largest late fee (0 = no limit)</span><input v-model="rules.max" type="number" min="0" step="0.01" class="field"></label>
            <label class="flex items-end gap-2 pb-2"><input v-model="rules.can_waive" type="checkbox"> Authorised users may waive it (with a reason)</label>
            <fieldset v-if="!special" class="sm:col-span-2 lg:col-span-3"><legend class="field-label">Only on these fee heads (none ticked = all)</legend><label v-for="h in heads" :key="h.id" class="mr-4 inline-flex items-center gap-1.5"><input v-model="rules.heads" type="checkbox" :value="h.id"> {{ h.name_en }}</label></fieldset>
        </template>
        <template v-else-if="group === 'partial'">
            <label class="flex items-center gap-2 sm:col-span-2 lg:col-span-3"><input v-model="rules.allow" type="checkbox"> Part payment is allowed</label>
            <label><span class="field-label">Smallest payment</span><select v-model="rules.min_type" class="field"><option value="none">No minimum</option><option value="fixed">A fixed amount</option><option value="percent">A percentage of the chosen dues</option></select></label>
            <label v-if="rules.min_type !== 'none'"><span class="field-label">{{ rules.min_type === 'percent' ? 'Percentage' : 'Amount (৳)' }}</span><input v-model="rules.min_value" type="number" min="0" step="0.01" class="field"></label>
            <label><span class="field-label">A part payment is shared</span><select v-model="rules.order" class="field"><option value="oldest">Oldest due first</option><option value="priority">By fee head order</option><option value="manual">As the cashier enters it</option></select></label>
            <label class="flex items-end gap-2 pb-2"><input v-model="rules.late_first" type="checkbox"> Late fee is paid first</label>
        </template>
        <template v-else-if="group === 'advance'">
            <label class="flex items-end gap-2 pb-2"><input v-model="rules.allow" type="checkbox"> Advance payment is allowed</label>
            <label><span class="field-label">At most this many months ahead</span><input v-model="rules.max_months" type="number" min="1" max="36" class="field"></label>
        </template>
        <template v-else-if="group === 'discount'">
            <label class="flex items-center gap-2 sm:col-span-2 lg:col-span-3"><input v-model="rules.allow" type="checkbox"> A discount may be given at collection</label>
            <label><span class="field-label">Limit</span><select v-model="rules.max_type" class="field"><option value="percent">A percentage of the dues</option><option value="amount">An amount</option></select></label>
            <label><span class="field-label">{{ rules.max_type === 'percent' ? 'Largest percentage' : 'Largest amount (৳)' }}</span><input v-model="rules.max_value" type="number" min="0" step="0.01" class="field"></label>
            <label class="flex items-end gap-2 pb-2"><input v-model="rules.reason_required" type="checkbox"> A reason is required</label>
            <fieldset class="sm:col-span-2 lg:col-span-3"><legend class="field-label">Only these roles (none ticked = everyone with the discount permission)</legend><label v-for="r in roles" :key="r.slug" class="mr-4 inline-flex items-center gap-1.5"><input v-model="rules.roles" type="checkbox" :value="r.slug"> {{ r.name }}</label></fieldset>
        </template>
        <template v-else>
            <label><span class="field-label">Rounding of charges and late fees</span><select v-model.number="rules.rounding" class="field"><option :value="0">None</option><option :value="1">Nearest ৳1</option><option :value="5">Nearest ৳5</option><option :value="10">Nearest ৳10</option></select></label>
            <label><span class="field-label">Collecting a later month while earlier ones are due</span><select v-model="rules.later_month" class="field"><option value="allow">Allow</option><option value="warn">Warn the cashier</option><option value="block">Block</option></select></label>
        </template>
    </div>
</template>
