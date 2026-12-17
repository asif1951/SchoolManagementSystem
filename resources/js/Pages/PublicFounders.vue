<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import Pager from '@/Components/Pager.vue'
import { useFilters } from '@/composables/useFilters'
import { usePublicLang } from '@/composables/usePublicLang'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

// the public page of a list of people: founders and donors, and the governing body
const props = defineProps({ list: Object, filters: Object, rows: Object, categories: Object })

const { t, num } = usePublicLang()
const filters = useFilters(props.list.route, props.filters)
const total = computed(() => Object.values(props.categories).reduce((a, b) => a + Number(b), 0))
const chips = computed(() => [['', 'All', total.value], ...Object.entries(props.categories).map(([name, n]) => [name, name, n])])

const person = ref(null)
const close = () => { person.value = null }
const key = (e) => { if (e.key === 'Escape') close() }
watch(() => props.rows, close)
watch(person, (v) => { document.body.style.overflow = v ? 'hidden' : '' })
onMounted(() => window.addEventListener('keydown', key))
onBeforeUnmount(() => { window.removeEventListener('keydown', key); document.body.style.overflow = '' })
</script>

<template>
    <Frame :title="t(list.title)" :heading="t(list.title)" :href="list.url">
        <section class="mb-5 flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4 lg:flex-row lg:items-center lg:justify-between dark:border-slate-800 dark:bg-slate-900">
            <div class="flex min-w-0 gap-2 overflow-x-auto pb-1 lg:flex-wrap lg:pb-0" role="group">
                <button v-for="[value, name, n] in chips" :key="value" type="button" :aria-pressed="filters.category === value" class="shrink-0 rounded-full border px-4 py-2 text-sm font-semibold transition" :class="filters.category === value ? 'border-[#12306b] bg-[#12306b] text-white shadow' : 'border-slate-200 text-slate-600 hover:border-[#e8b949] dark:border-slate-700 dark:text-slate-300'" @click="filters.category = value">
                    {{ t(name) }} <span class="ml-1 text-xs opacity-70">{{ num(n) }}</span>
                </button>
            </div>
            <input v-model="filters.search" type="search" maxlength="100" :placeholder="t('Search by name...')" :aria-label="t('Search by name...')" class="h-10 w-full shrink-0 rounded-lg border-slate-300 bg-slate-50 py-0 text-sm focus:border-[#12306b] focus:ring-[#12306b] lg:w-72 dark:border-slate-700 dark:bg-slate-950">
        </section>

        <div v-if="rows.data.length" class="grid grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 xl:grid-cols-4">
            <button v-for="p in rows.data" :key="p.id" type="button" class="group flex min-w-0 flex-col overflow-hidden rounded-[14px] border border-slate-200 bg-white text-center shadow-[0_3px_14px_rgba(11,31,72,0.07)] transition duration-300 hover:-translate-y-1.5 hover:border-[#e8b949] hover:shadow-[0_14px_34px_rgba(11,31,72,0.18)] dark:border-slate-800 dark:bg-slate-900 dark:hover:border-[#e8b949]" @click="person = p">
                <span class="relative block aspect-square w-full overflow-hidden border-b-[3px] border-[#e8b949] bg-[#12306b]">
                    <img v-if="p.photo" :src="`/storage/${p.photo}`" :alt="p.name" loading="lazy" decoding="async" class="absolute inset-0 h-full w-full object-cover object-top transition duration-500 group-hover:scale-[1.06]">
                    <span v-else class="absolute inset-0 flex items-center justify-center text-6xl font-extrabold text-[#e8b949]" aria-hidden="true">{{ p.name.charAt(0) }}</span>
                    <span class="absolute left-2 top-2 max-w-[90%] truncate rounded-full bg-[#12306b]/90 px-2.5 py-1 text-[11px] font-bold text-white ring-1 ring-white/20">{{ t(p.category) }}</span>
                </span>
                <span class="flex flex-1 flex-col p-3 sm:p-4">
                    <span class="line-clamp-2 break-words text-sm font-bold leading-snug text-[#12306b] sm:text-base dark:text-white">{{ p.name }}</span>
                    <span v-if="p.designation" class="mt-1 line-clamp-2 break-words text-xs font-semibold text-[#92700f] dark:text-[#e8b949]">{{ p.designation }}</span>
                    <span v-if="p.contribution" class="mt-2 line-clamp-2 break-words text-xs leading-5 text-slate-600 dark:text-slate-400">{{ p.contribution }}</span>
                    <span v-if="p.since" class="mt-2 break-words text-xs text-slate-600 dark:text-slate-400"><span aria-hidden="true">📅</span> {{ p.since }}</span>
                    <span class="mt-auto pt-3 text-xs font-bold text-[#1d448f] group-hover:underline dark:text-[#9dbbf5]">{{ t('View details') }} ›</span>
                </span>
            </button>
        </div>
        <p v-else class="rounded-xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900">
            {{ filters.search || filters.category ? t('No one found.') : t('This page will be written soon.') }}
        </p>

        <Pager :page="rows" />

        <div v-if="person" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/75 p-3 sm:p-4" role="dialog" aria-modal="true" :aria-label="person.name" @click.self="close">
            <div class="flex max-h-full w-full max-w-2xl flex-col overflow-hidden rounded-xl bg-white dark:bg-slate-900">
                <header class="flex items-center justify-between gap-3 border-b-2 border-[#e8b949] bg-[#12306b] px-4 py-3 text-white">
                    <h2 class="min-w-0 truncate font-bold">{{ person.name }}</h2>
                    <button type="button" class="h-9 w-9 shrink-0 rounded-full bg-white/15 hover:bg-white/30" :aria-label="t('Close')" @click="close">✕</button>
                </header>
                <div class="min-h-0 overflow-y-auto p-4 sm:p-6">
                    <div class="flex flex-col gap-5 sm:flex-row">
                        <img v-if="person.photo" :src="`/storage/${person.photo}`" :alt="person.name" decoding="async" class="mx-auto aspect-square w-44 shrink-0 self-start rounded-xl object-cover object-top ring-2 ring-[#e8b949] sm:mx-0 sm:w-52">
                        <div class="min-w-0 flex-1">
                            <span class="inline-block rounded-full bg-[#eef1f8] px-3 py-1 text-xs font-bold text-[#12306b] dark:bg-slate-800 dark:text-[#9dbbf5]">{{ t(person.category) }}</span>
                            <h3 class="mt-3 break-words text-xl font-extrabold text-[#12306b] dark:text-white">{{ person.name }}</h3>
                            <p v-if="person.designation" class="mt-1 break-words text-sm font-semibold text-[#92700f] dark:text-[#e8b949]">{{ person.designation }}</p>
                            <p v-if="person.contribution" class="mt-3 break-words text-sm text-slate-700 dark:text-slate-300">🤝 {{ person.contribution }}</p>
                            <p v-if="person.since" class="mt-2 break-words text-sm text-slate-700 dark:text-slate-300">📅 {{ person.since }}</p>
                        </div>
                    </div>
                    <p v-if="person.body" class="mt-5 whitespace-pre-line break-words border-t border-slate-100 pt-4 text-sm leading-7 text-slate-600 dark:border-slate-800 dark:text-slate-300">{{ person.body }}</p>
                </div>
            </div>
        </div>
    </Frame>
</template>
