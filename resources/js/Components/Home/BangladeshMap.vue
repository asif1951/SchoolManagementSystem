<script setup>
import { usePublicLang } from '@/composables/usePublicLang'
import { divisions, height, project, width } from '@/lib/bangladesh'
import { usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'

const page = usePage()
const { lang, t } = usePublicLang()
const school = computed(() => page.props.school ?? {})
const schoolName = computed(() => (lang.value === 'bn' && school.value.name_bn) || school.value.name || 'School')
const place = computed(() => school.value.address || t('Zakiganj, Sylhet'))
const maps = computed(() => `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${school.value.name ?? ''} ${school.value.address || 'Zakiganj, Sylhet'} Bangladesh`)}`)

// the names as they are written now (the boundary file keeps the old spellings)
const names = {
    Chittagong: ['Chattogram', 'চট্টগ্রাম'], Dhaka: ['Dhaka', 'ঢাকা'], Mymensingh: ['Mymensingh', 'ময়মনসিংহ'], Rajshani: ['Rajshahi', 'রাজশাহী'],
    Rangpur: ['Rangpur', 'রংপুর'], Sylhet: ['Sylhet', 'সিলেট'], Khulna: ['Khulna', 'খুলনা'], Barisal: ['Barishal', 'বরিশাল'],
}
const label = (d) => names[d.name]?.[lang.value === 'bn' ? 1 : 0] ?? d.name
const fills = ['#12306b', '#1d448f', '#2a57a8', '#163a7d', '#244c9b', '#2f62b8', '#1a3f86', '#3a6cbf']
const active = ref(null)
</script>

<template>
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <header class="border-b-2 border-[#e8b949] bg-[#12306b] px-4 py-3">
            <h2 class="text-base font-bold text-white">{{ t('Bangladesh') }}</h2>
        </header>

        <div class="grid items-center gap-6 p-4 sm:p-6 lg:grid-cols-12">
            <div class="min-w-0 lg:col-span-7">
                <svg :viewBox="`-10 -10 ${width + 20} ${height + 20}`" class="mx-auto block h-auto max-h-[34rem] w-full" role="img" :aria-label="t('Map of Bangladesh')">
                    <path v-for="(d, i) in divisions" :key="d.name" :d="d.d" :fill="active === d.name ? '#e8b949' : fills[i % fills.length]"
                          class="cursor-pointer stroke-white transition-colors duration-200 dark:stroke-slate-900" stroke-width="1.5" stroke-linejoin="round"
                          @mouseenter="active = d.name" @mouseleave="active = null" @click="active = d.name">
                        <title>{{ label(d) }}</title>
                    </path>
                    <text v-for="d in divisions" :key="`t-${d.name}`" :x="d.name === 'Chittagong' ? d.x + 28 : d.x" :y="d.y" text-anchor="middle" class="pointer-events-none select-none font-bold"
                          :fill="active === d.name ? '#0b1f48' : '#ffffff'" font-size="17">{{ label(d) }}</text>

                    <!-- the school -->
                    <g :transform="`translate(${project.x} ${project.y})`" class="pointer-events-none">
                        <circle r="9" fill="#e8b949" opacity="0.45" class="pulse" />
                        <path d="M0 0C-4 -9 -11 -13 -11 -21a11 11 0 0 1 22 0C11 -13 4 -9 0 0Z" fill="#dc2626" stroke="#ffffff" stroke-width="2" />
                        <circle cy="-21" r="4" fill="#ffffff" />
                    </g>
                </svg>
            </div>

            <div class="min-w-0 space-y-4 lg:col-span-5">
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/60">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#92700f] dark:text-[#e8b949]">📍 {{ t('We are here') }}</p>
                    <p class="mt-1 break-words text-lg font-bold text-[#12306b] dark:text-white">{{ schoolName }}</p>
                    <p class="mt-1 break-words text-sm text-slate-600 dark:text-slate-300">{{ place }}</p>
                    <a :href="maps" target="_blank" rel="noopener" class="mt-3 inline-block rounded-full bg-[#12306b] px-4 py-2 text-xs font-bold text-white transition hover:bg-[#1d448f]">{{ t('Open in Google Maps') }} →</a>
                </div>

                <ul class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-2">
                    <li v-for="d in divisions" :key="d.name">
                        <button type="button" class="w-full rounded-lg border px-3 py-2 text-sm font-semibold transition" :class="active === d.name ? 'border-[#e8b949] bg-[#e8b949] text-[#0b1f48]' : 'border-slate-200 text-slate-700 hover:border-[#e8b949] dark:border-slate-700 dark:text-slate-200'"
                                @mouseenter="active = d.name" @mouseleave="active = null" @focus="active = d.name" @blur="active = null">{{ label(d) }}</button>
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>

<style scoped>
.pulse { animation: pulse 1.8s ease-out infinite; }
@keyframes pulse { from { r: 5; opacity: 0.7; } to { r: 26; opacity: 0; } }
@media (prefers-reduced-motion: reduce) { .pulse { animation: none; } }
</style>
