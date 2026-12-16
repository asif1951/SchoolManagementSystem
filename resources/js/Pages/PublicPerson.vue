<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'

const props = defineProps({ kind: String, person: Object })

const { t, locale } = usePublicLang()
const staff = computed(() => props.kind === 'staff')
const base = computed(() => (staff.value ? '/staff' : '/teachers'))
const heading = computed(() => t(staff.value ? 'Our Staff' : 'Our Teachers'))
const day = (d) => (d ? new Date(`${d}T00:00:00`).toLocaleDateString(locale(), { day: 'numeric', month: 'long', year: 'numeric' }) : null)
const filled = (rows) => rows.filter(([, v]) => v)
const whatsapp = computed(() => {
    let digits = String(props.person.whatsapp ?? '').replace(/\D/g, '')
    if (!digits) return null
    if (digits.startsWith('0')) digits = '88' + digits
    return `https://wa.me/${digits}`
})
const sections = computed(() => {
    const p = props.person
    return [
        { title: t('Professional Information'), rows: filled([[t('Designation'), p.designation], [t('Subject'), p.department], [t('Joining Date'), day(p.joining_date)], [t('Experience'), p.experience]]) },
        { title: t('Personal Information'), rows: filled([[t('Father\'s Name'), p.father_name], [t('Mother\'s Name'), p.mother_name], [t('Date of Birth'), day(p.date_of_birth)], [t('National ID'), p.nid], [t('Mobile'), p.phone], [t('Email'), p.email], [t('Present Address'), p.present_address], [t('Permanent Address'), p.permanent_address]]) },
    ].filter((s) => s.rows.length)
})
const card = 'rounded-2xl border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900'
const contact = 'flex items-center justify-center gap-2 rounded-full px-4 py-2.5 text-sm font-bold text-white transition hover:-translate-y-0.5 hover:shadow-lg'
</script>

<template>
    <Frame :title="person.name" :heading="heading" :href="base">
        <Link :href="base" class="mb-4 inline-block text-sm font-bold text-[#12306b] hover:underline dark:text-[#9dbbf5]">‹ {{ t('Back to list') }}</Link>

        <div class="grid items-start gap-5 lg:grid-cols-[20rem_minmax(0,1fr)]">
            <aside :class="card" class="overflow-hidden text-center lg:sticky lg:top-4">
                <div class="relative h-28 bg-gradient-to-br from-[#0b1f48] to-[#1d448f]"><span class="absolute inset-x-0 bottom-0 h-[3px] bg-[#e8b949]" /></div>
                <div class="relative mx-auto -mt-20 h-40 w-40 overflow-hidden rounded-full border-4 border-white bg-[#e8edf8] shadow-xl ring-2 ring-[#e8b949] dark:border-slate-900 dark:bg-slate-800">
                    <img v-if="person.photo" :src="`/storage/${person.photo}`" :alt="person.name" fetchpriority="high" class="h-full w-full object-cover object-top">
                    <span v-else class="flex h-full items-center justify-center text-6xl font-bold text-[#12306b]/40 dark:text-[#9dbbf5]/40">{{ person.name?.charAt(0) }}</span>
                </div>
                <div class="p-5">
                    <h2 class="break-words text-xl font-extrabold text-slate-900 dark:text-white">{{ person.name }}</h2>
                    <p class="mt-1 text-xs font-bold uppercase tracking-wide text-[#92700f] dark:text-[#e8b949]">{{ person.designation || t(staff ? 'Staff Member' : 'Teacher') }}</p>
                    <div v-if="person.phone || whatsapp || person.email" class="mt-5 grid gap-2">
                        <a v-if="whatsapp" :href="whatsapp" target="_blank" rel="noopener" :class="[contact, 'bg-[#1f9d55]']">💬 WhatsApp</a>
                        <a v-if="person.phone" :href="`tel:${person.phone}`" :class="[contact, 'bg-[#12306b]']">📞 {{ t('Call') }}</a>
                        <a v-if="person.email" :href="`mailto:${person.email}`" :class="[contact, 'bg-[#92700f]']">✉️ {{ t('Email') }}</a>
                    </div>
                </div>
            </aside>

            <div class="min-w-0 space-y-5">
                <section v-if="person.bio" :class="card" class="p-5 sm:p-6">
                    <p class="whitespace-pre-line break-words text-sm leading-7 text-slate-600 dark:text-slate-300">{{ person.bio }}</p>
                </section>

                <section v-for="s in sections" :key="s.title" :class="card" class="p-5 sm:p-6">
                    <h3 class="border-l-4 border-[#e8b949] pl-3 text-base font-extrabold text-[#12306b] dark:text-[#9dbbf5]">{{ s.title }}</h3>
                    <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                        <div v-for="[name, value] in s.rows" :key="name" class="min-w-0 rounded-xl bg-slate-50 px-4 py-3 dark:bg-slate-950/60">
                            <dt class="text-[11px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ name }}</dt>
                            <dd class="mt-1 whitespace-pre-line break-words text-sm font-semibold text-slate-800 dark:text-slate-100">{{ value }}</dd>
                        </div>
                    </dl>
                </section>

                <section v-if="person.education.length" :class="card" class="p-5 sm:p-6">
                    <h3 class="border-l-4 border-[#e8b949] pl-3 text-base font-extrabold text-[#12306b] dark:text-[#9dbbf5]">{{ t('Qualification') }}</h3>
                    <ul class="mt-4 space-y-3">
                        <li v-for="(e, i) in person.education" :key="i" class="flex gap-3 rounded-xl bg-slate-50 px-4 py-3 dark:bg-slate-950/60">
                            <span aria-hidden="true" class="text-xl">🎓</span>
                            <span class="min-w-0 break-words">
                                <b class="block text-sm text-slate-800 dark:text-slate-100">{{ e.degree }}</b>
                                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ [e.institution, e.board, e.year, e.result].filter(Boolean).join(' · ') }}</span>
                            </span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </Frame>
</template>
