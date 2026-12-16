<script setup>
import Frame from '@/Components/Achievements/Frame.vue'
import { usePublicLang } from '@/composables/usePublicLang'
import { router, usePage } from '@inertiajs/vue3'
import { computed, reactive, ref } from 'vue'

const props = defineProps({
    contact: { type: Object, default: null },
})

const page = usePage()
const { t, num } = usePublicLang()

// what Contact Info says; where it is empty, what the school settings say (the same as the header shows)
const info = computed(() => {
    const school = page.props.school ?? {}
    const c = props.contact ?? {}
    return {
        address: c.address || school.address,
        phones: [c.phone || school.phone, c.alternative_phone].filter(Boolean),
        emails: [c.email || school.email, c.alternative_email].filter(Boolean),
        hours: c.office_hours || t('Saturday - Thursday\n9:00 AM - 3:00 PM'),
        map: c.google_maps_url,
    }
})

const tel = (phone) => `tel:${String(phone).replace(/[^\d+]/g, '')}`
const whatsapp = computed(() => {
    let digits = String(info.value.phones[0] ?? '').replace(/\D/g, '')
    if (!digits) return null
    if (digits.startsWith('00')) digits = digits.slice(2)
    if (digits.startsWith('0')) digits = '88' + digits
    return `https://wa.me/${digits}`
})

const mapLink = computed(() => {
    if (info.value.map && !info.value.map.includes('/embed')) return info.value.map
    return info.value.address ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(info.value.address)}` : null
})
const mapFrame = computed(() => {
    if (info.value.map?.includes('/embed')) return info.value.map
    return info.value.address ? `https://maps.google.com/maps?q=${encodeURIComponent(info.value.address)}&output=embed` : null
})

const cards = computed(() => [
    { title: 'Our Address', lines: info.value.address ? [{ text: info.value.address, href: mapLink.value, external: true }] : [], icon: 'M17.657 16.657L13.414 20.9a2 2 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0zM15 11a3 3 0 11-6 0 3 3 0 016 0z' },
    { title: 'Phone', lines: info.value.phones.map((p) => ({ text: num(p), href: tel(p) })), icon: 'M3 5a2 2 0 012-2h3.3a1 1 0 011 .7l1.5 4.5a1 1 0 01-.5 1.2l-2.3 1.1a11 11 0 005.5 5.5l1.1-2.3a1 1 0 011.2-.5l4.5 1.5a1 1 0 01.7 1V19a2 2 0 01-2 2h-1C9.7 21 3 14.3 3 6V5z' },
    { title: 'Email', lines: info.value.emails.map((e) => ({ text: e, href: `mailto:${e}` })), icon: 'M3 8l9 6 9-6M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z' },
    { title: 'Office Hours', lines: [{ text: info.value.hours }], icon: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z' },
])

const subjects = ['General Inquiry', 'Admission', 'Academic / Result', 'Fees & Payment', 'Complaint', 'Other']
const blank = () => ({ name: '', email: '', phone: '', subject: '', message: '' })
const form = reactive(blank())
const sending = ref(false)
const sent = ref(false)
const error = ref('')

const submit = () => {
    error.value = ''
    sent.value = false
    if (!form.name.trim() || !form.email.trim() || !form.message.trim()) {
        error.value = t('Please fill in your name, email and message.')
        return
    }
    sending.value = true
    router.post(route('contact.store'), { ...form }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            sent.value = true
            Object.assign(form, blank())
        },
        onError: (errors) => { error.value = Object.values(errors)[0] || t('Could not send your message. Please try again.') },
        onFinish: () => { sending.value = false },
    })
}

const card = 'rounded-2xl border border-slate-200 bg-white shadow-[0_3px_14px_rgba(11,31,72,0.07)] dark:border-slate-800 dark:bg-slate-900 dark:shadow-none'
const label = 'mb-1.5 block text-xs font-semibold text-slate-600 dark:text-slate-300'
const field = 'w-full rounded-lg border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#12306b] focus:bg-white focus:ring-[#12306b] dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-[#e8b949] dark:focus:ring-[#e8b949]'
</script>

<template>
    <Frame :title="t('Contact Us')" :heading="t('Contact Us')" href="/contact">
        <div class="mx-auto max-w-[1280px] space-y-6 lg:space-y-8">
            <header class="text-center">
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#92700f] dark:text-[#e8b949]">{{ t('Get in Touch') }}</p>
                <h2 class="mt-2 text-2xl font-extrabold text-[#12306b] sm:text-3xl dark:text-white">{{ t('Our Contact Information') }}</h2>
                <span class="mx-auto mt-3 block h-1 w-14 rounded-full bg-[#e8b949]" aria-hidden="true" />
                <p class="mx-auto mt-3 max-w-xl text-sm text-slate-600 dark:text-slate-400">{{ t('We are always here to help. Feel free to reach out') }} {{ t('for any queries, suggestions or support.') }}</p>
            </header>

            <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <li v-for="c in cards" :key="c.title" :class="card" class="min-w-0 border-t-[3px] !border-t-[#e8b949] p-5 text-center">
                    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#12306b] text-[#e8b949] dark:bg-slate-800">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path :d="c.icon" /></svg>
                    </span>
                    <h3 class="mt-3 text-sm font-bold text-[#12306b] dark:text-white">{{ t(c.title) }}</h3>
                    <template v-for="line in c.lines" :key="line.text">
                        <a v-if="line.href" :href="line.href" :target="line.external ? '_blank' : undefined" rel="noopener" class="mt-1.5 block break-words text-sm text-slate-600 transition-colors [overflow-wrap:anywhere] hover:text-[#12306b] hover:underline dark:text-slate-300 dark:hover:text-[#e8b949]">{{ line.text }}</a>
                        <p v-else class="mt-1.5 whitespace-pre-line break-words text-sm text-slate-600 dark:text-slate-300">{{ line.text }}</p>
                    </template>
                    <p v-if="!c.lines.length" class="mt-1.5 text-sm text-slate-400">—</p>
                </li>
            </ul>

            <div class="grid gap-6 lg:grid-cols-12">
                <section :class="card" class="overflow-hidden lg:col-span-7">
                    <header class="border-b-[3px] border-[#e8b949] bg-gradient-to-r from-[#0b1f48] to-[#1d448f] px-5 py-4 text-white sm:px-7">
                        <h3 class="text-lg font-bold">{{ t('Send Us a Message') }}</h3>
                        <p class="mt-1 text-xs text-white/75">{{ t('Have a question or need assistance? Fill out the form below') }} {{ t("and we'll get back to you as soon as possible.") }}</p>
                    </header>

                    <form class="space-y-4 p-5 sm:p-7" novalidate @submit.prevent="submit">
                        <div v-if="sent" class="rounded-lg border border-green-200 bg-green-50 p-3.5 dark:border-green-800 dark:bg-green-900/20" role="status">
                            <p class="text-sm font-bold text-green-800 dark:text-green-300">✓ {{ t('Message sent successfully!') }}</p>
                            <p class="mt-0.5 text-xs text-green-700 dark:text-green-400">{{ t("We'll get back to you within 24 hours.") }}</p>
                        </div>
                        <p v-if="error" class="rounded-lg border border-red-200 bg-red-50 p-3.5 text-sm font-semibold text-red-700 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300" role="alert">{{ error }}</p>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <label><span :class="label">{{ t('Your Name *') }}</span><input v-model="form.name" type="text" autocomplete="name" :class="field"></label>
                            <label><span :class="label">{{ t('Your Email *') }}</span><input v-model="form.email" type="email" autocomplete="email" :class="field"></label>
                            <label><span :class="label">{{ t('Phone') }}</span><input v-model="form.phone" type="tel" autocomplete="tel" :class="field"></label>
                            <label><span :class="label">{{ t('Subject') }}</span>
                                <select v-model="form.subject" :class="field">
                                    <option value="">—</option>
                                    <option v-for="s in subjects" :key="s" :value="s">{{ t(s) }}</option>
                                </select>
                            </label>
                        </div>
                        <label class="block"><span :class="label">{{ t('Your Message *') }}</span><textarea v-model="form.message" rows="6" :class="[field, 'resize-y']" /></label>

                        <button type="submit" :disabled="sending" class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-[#12306b] px-7 py-3 text-sm font-bold text-white shadow-md transition-colors hover:bg-[#e8b949] hover:text-[#0b1f48] disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto dark:bg-[#e8b949] dark:text-[#0b1f48] dark:hover:bg-[#f2c95f]">
                            {{ t(sending ? 'Sending…' : 'Send Message') }} <span aria-hidden="true">→</span>
                        </button>
                    </form>
                </section>

                <aside class="flex flex-col gap-6 lg:col-span-5">
                    <div :class="card" class="flex flex-1 flex-col overflow-hidden">
                        <iframe v-if="mapFrame" :src="mapFrame" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="School location on Google Maps" class="min-h-64 w-full flex-1 border-0" />
                        <div v-else class="flex min-h-64 flex-1 flex-col items-center justify-center p-6 text-center">
                            <span class="text-5xl" aria-hidden="true">🗺️</span>
                            <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">{{ t('Map will appear here once added.') }}</p>
                        </div>
                        <a v-if="mapLink" :href="mapLink" target="_blank" rel="noopener" class="border-t border-slate-200 px-5 py-3 text-center text-sm font-bold text-[#12306b] hover:underline dark:border-slate-800 dark:text-[#e8b949]">{{ t('View larger map') }} →</a>
                    </div>

                    <div v-if="info.phones.length" class="rounded-2xl bg-gradient-to-br from-[#0b1f48] to-[#1d448f] p-6 text-white dark:ring-1 dark:ring-slate-800">
                        <h3 class="text-base font-bold text-[#e8b949]">{{ t('Need immediate help?') }}</h3>
                        <p class="mt-1 text-sm text-white/80">{{ t('Call us at') }} <b>{{ num(info.phones[0]) }}</b> {{ t('during office hours.') }}</p>
                        <div class="mt-4 flex flex-wrap gap-3">
                            <a :href="tel(info.phones[0])" class="inline-flex flex-1 items-center justify-center rounded-lg bg-[#e8b949] px-4 py-2.5 text-sm font-bold text-[#0b1f48] transition-colors hover:bg-[#f2c95f]">📞 {{ t('Call now') }}</a>
                            <a v-if="whatsapp" :href="whatsapp" target="_blank" rel="noopener" class="inline-flex flex-1 items-center justify-center rounded-lg bg-[#1fa855] px-4 py-2.5 text-sm font-bold text-white transition-colors hover:bg-[#178a45]">💬 WhatsApp</a>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    </Frame>
</template>
