<script setup>
import AchievementCard from '@/Components/Achievements/Card.vue'
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'
import { onMounted, ref } from 'vue'

const props = defineProps({ filters: Object, rows: Object, years: Array })

const { t, num } = usePublicLang()
const filters = useFilters('achievements', props.filters)

// grid or list is the visitor's own choice, remembered
const view = ref('grid')
onMounted(() => { view.value = window.localStorage.getItem('achievementView') === 'list' ? 'list' : 'grid' })
const show = (v) => { view.value = v; window.localStorage.setItem('achievementView', v) }
const control = 'h-10 rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950'
</script>

<template>
    <Frame :title="t('Achievements')">
        <section class="mb-5 flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 md:flex-row md:items-center md:justify-between dark:border-slate-800 dark:bg-slate-900">
            <div class="flex w-full flex-col gap-3 sm:flex-row md:max-w-2xl">
                <input v-model="filters.search" type="search" maxlength="100" :placeholder="t('Search achievements...')" :aria-label="t('Search achievements...')" :class="[control, 'w-full sm:flex-1']">
                <select v-model="filters.year" :aria-label="t('All years')" :class="[control, 'w-full sm:w-40']">
                    <option value="">{{ t('All years') }}</option>
                    <option v-for="y in years" :key="y" :value="String(y)">{{ num(y) }}</option>
                </select>
            </div>
            <div class="flex items-center justify-between gap-4">
                <p class="whitespace-nowrap text-sm text-slate-500 dark:text-slate-400">{{ t('Showing') }} <b class="text-slate-900 dark:text-white">{{ num(rows.data.length) }}</b> {{ t('of') }} <b class="text-slate-900 dark:text-white">{{ num(rows.total) }}</b></p>
                <div class="inline-flex rounded-lg bg-slate-100 p-1 dark:bg-slate-800" role="group">
                    <button v-for="[key, label] in [['grid', 'Grid'], ['list', 'List']]" :key="key" type="button" :aria-pressed="view === key" class="rounded-md px-3 py-1.5 text-sm font-semibold" :class="view === key ? 'bg-[#12306b] text-white shadow' : 'text-slate-500 dark:text-slate-400'" @click="show(key)">{{ t(label) }}</button>
                </div>
            </div>
        </section>

        <div v-if="rows.data.length" class="grid gap-4 sm:gap-6" :class="view === 'grid' ? 'sm:grid-cols-2 xl:grid-cols-3' : 'lg:grid-cols-2'">
            <AchievementCard v-for="a in rows.data" :key="a.id" :item="a" :list="view === 'list'" />
        </div>
        <p v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900">
            {{ filters.search || filters.year ? t('No achievement found.') : t('No achievement has been added yet.') }}
        </p>

        <Pager :page="rows" />
    </Frame>
</template>
