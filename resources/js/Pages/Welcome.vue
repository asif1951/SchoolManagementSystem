<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3'
import { computed, defineAsyncComponent, onMounted, onBeforeUnmount, ref } from 'vue'
import PublicNavbar from '@/Components/PublicNavbar.vue'
import PublicFooter from '@/Components/PublicFooter.vue'
import HomeBox from '@/Components/Home/HomeBox.vue'
import AchievementCard from '@/Components/Achievements/Card.vue'
import VerticalTicker from '@/Components/Home/VerticalTicker.vue'
import { useTheme } from '@/composables/useTheme'
import { usePublicLang } from '@/composables/usePublicLang'

// the map behind the statistics is its own small file, so the home page does not wait for it
const BangladeshMap = defineAsyncComponent(() => import('@/Components/Home/BangladeshMap.vue'))

const props = defineProps({
    leaders: { type: Object, default: () => ({}) },
    reasons: { type: Array, default: () => [] },
    canLogin:       { type: Boolean, default: false },
    canRegister:    { type: Boolean, default: false },
    laravelVersion: { type: String,  required: true },
    phpVersion:     { type: String,  required: true },
    hero:           { type: Object, default: null },
    about:          { type: Object, default: null },
    notices:        { type: Object, default: () => ({ data: [], meta: {} }) },
    events:         { type: Object, default: () => ({ data: [], meta: {} }) },
    teachers:       { type: Array,  default: () => [] },
    teachersCount:  { type: Number, default: 0 },
    stats:          { type: Object, default: () => ({}) },
    galleries:      { type: Object, default: () => ({ data: [], meta: {} }) },
    achievements:   { type: Array,  default: () => [] },
})

const page = usePage()
const { lang, t, num, locale } = usePublicLang()
const school = computed(() => page.props.school ?? {})
const schoolName = computed(() => (lang.value === 'bn' && school.value.name_bn) || school.value.name || 'School')
const logo = computed(() => (school.value.logo ? `/storage/${school.value.logo}` : null))
const { initTheme } = useTheme()

const storage = (path) => (path?.startsWith('http') ? path : `/storage/${String(path).replace(/^\/+/, '')}`)
const formatDate = (d) => (d ? new Date(d).toLocaleDateString(locale(), { day: '2-digit', month: 'short', year: 'numeric' }) : '')
const day = (d) => (d ? num(String(new Date(d).getDate()).padStart(2, '0')) : '--')
const month = (d) => (d ? new Date(d).toLocaleDateString(locale(), { month: 'short' }).toUpperCase() : '')

const notices = computed(() => (props.notices?.data ?? []).filter((n) => n?.title))
const events = computed(() => (props.events?.data ?? []).filter((e) => e?.title).slice(0, 3))
const galleryImages = computed(() => (props.galleries?.data ?? []).filter((g) => g?.image)
    .map((g) => ({ id: g.id, src: storage(g.image), title: g.title || 'Gallery image' })))

const upcoming = computed(() => (props.events?.data ?? []).filter((e) => e?.title))

// ---- the photo slider ------------------------------------------------------------------------------
const slides = computed(() => [
    ...(props.hero?.image ? [{ src: storage(props.hero.image), title: props.hero.title }] : []),
    ...galleryImages.value.slice(0, 5),
])
const slide = ref(0)
const sliderPaused = ref(false)
const step = (by) => { const n = slides.value.length; if (n) slide.value = (slide.value + by + n) % n }
let slideTimer = null

// the gallery strip: the photos twice, so that it can run from right to left without an end
const strip = computed(() => {
    if (!galleryImages.value.length) return []
    let list = galleryImages.value.map((image, index) => ({ ...image, index }))
    while (list.length < 6) list = list.concat(list)
    return list
})

// ---- blocks whose own data is not built yet --------------------------------------------------------
// the places visitors look for most, one press away
const quickLinks = [
    { label: 'Online Admission', href: '/admission', icon: '🎓' },
    { label: 'Check Result', href: '/result', icon: '📊' },
    { label: 'Notices', href: '/notices', icon: '🔔' },
    { label: 'Achievements', href: '/achievements', icon: '🏆' },
    { label: 'Our Teachers', href: '/teachers', icon: '👩‍🏫' },
    { label: 'Campus Tour', href: '/campus-tour', icon: '🏫' },
    { label: 'Our Vision & Mission', href: '/vision-mission', icon: '🎯' },
    { label: 'Contact', href: '/contact', icon: '✉️' },
]
// what the office wrote in Website Management → Settings and Contact Information; a line with nothing written is left out
const contactLines = computed(() => [
    { label: 'Address', value: school.value.address, icon: '📍' },
    { label: 'Phone', value: school.value.phone, href: school.value.phone && `tel:${String(school.value.phone).replace(/\s+/g, '')}`, icon: '📞' },
    { label: 'Email', value: school.value.email, href: school.value.email && `mailto:${school.value.email}`, icon: '✉️' },
    { label: 'Office Hours', value: school.value.office_hours, icon: '🕘' },
].filter((l) => l.value))
const messages = [{ heading: "Chairman's Message", role: 'Chairman', key: 'chairman', href: '/honorable-chairman' }, { heading: "Principal's Message", role: 'Principal', key: 'principal', href: '/our-principal' }]
const visitors = ['Today', 'This Week', 'This Month', 'This Year', 'Total']

const figures = computed(() => [
    ['Students', props.stats?.students ?? 0],
    ['Teachers', props.stats?.teachers ?? 0],
    ['Classes', props.stats?.classes ?? 0],
    ['Years', props.stats?.yearsOfExcellence ?? 0],
])

// the figures count up from zero each time the page is opened, once they come into view
const statsBox = ref(null)
const counted = ref(0)           // how far the counting has come, 0 to 1
let watcher = null
let frame = 0
const countUp = () => {
    const start = performance.now()
    const tick = (now) => {
        const p = Math.min(1, (now - start) / 2000)
        counted.value = 1 - (1 - p) ** 2      // quick at first, gently at the end
        if (p < 1) frame = requestAnimationFrame(tick)
    }
    frame = requestAnimationFrame(tick)
}
onMounted(() => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) {
        counted.value = 1
        return
    }
    watcher = new IntersectionObserver(([entry]) => {
        if (!entry.isIntersecting) return
        watcher.disconnect()
        countUp()
    }, { threshold: 0.3 })
    watcher.observe(statsBox.value)
})
onBeforeUnmount(() => {
    watcher?.disconnect()
    cancelAnimationFrame(frame)
})

const facebook = computed(() => (school.value.facebook_url
    ? `https://www.facebook.com/plugins/page.php?href=${encodeURIComponent(school.value.facebook_url)}&tabs=timeline&width=380&height=360&small_header=true&adapt_container_width=true`
    : null))

const whatsappLink = (phone) => {
    let digits = String(phone ?? '').replace(/[^\d]/g, '')
    if (!digits) return null
    if (digits.startsWith('00')) digits = digits.slice(2)
    if (digits.startsWith('0')) digits = '88' + digits
    return `https://wa.me/${digits}`
}

const eventImages = (event) => {
    if (!event) return []
    if (Array.isArray(event.event_images) && event.event_images.length) return event.event_images.filter(Boolean).map(storage)
    return event.event_image ? [storage(event.event_image)] : []
}
const eventCover = (event) => eventImages(event)[0] || null

// ---- popups ----------------------------------------------------------------------------------------
const lightbox = ref(null)
const openLightbox = (i) => { lightbox.value = i }
const closeLightbox = () => { lightbox.value = null }
const stepLightbox = (dir) => {
    const len = galleryImages.value.length
    if (lightbox.value !== null && len) lightbox.value = (lightbox.value + dir + len) % len
}

const eventLightbox = ref(null)

const openEventLightbox = (event, startIndex = 0) => {
    const imgs = eventImages(event)
    if (!imgs.length) return
    eventLightbox.value = {
        images: imgs,
        index: Math.max(0, Math.min(startIndex, imgs.length - 1)),
        title: event?.title || 'Event',
    }
}
const closeEventLightbox = () => { eventLightbox.value = null }
const stepEventLightbox = (dir) => {
    if (!eventLightbox.value) return
    const len = eventLightbox.value.images.length
    if (!len) return
    eventLightbox.value.index = (eventLightbox.value.index + dir + len) % len
}
const setEventLightbox = (i) => {
    if (!eventLightbox.value) return
    const len = eventLightbox.value.images.length
    if (!len) return
    eventLightbox.value.index = (i + len) % len
}

// ===== EVENT MODAL =====
const eventModal = ref(null)
const openEventModal = (event) => {
    if (!event) return
    eventModal.value = event
}
const closeEventModal = () => { eventModal.value = null }
const onEventModalBackdropClick = (e) => {
    if (e.target === e.currentTarget) closeEventModal()
}

// ===== NOTICE MODAL =====
const noticeModal = ref(null)
const openNoticeModal = (notice) => {
    if (!notice) return
    noticeModal.value = notice
}
const closeNoticeModal = () => { noticeModal.value = null }
const onNoticeBackdropClick = (e) => {
    if (e.target === e.currentTarget) closeNoticeModal()
}

const onEventBackdropClick = (e) => {
    if (e.target === e.currentTarget) {
        closeEventLightbox()
    }
}
const onGalleryBackdropClick = (e) => {
    if (e.target === e.currentTarget) {
        closeLightbox()
    }
}

const onKey = (e) => {
    if (noticeModal.value) {
        if (e.key === 'Escape') closeNoticeModal()
        return
    }
    if (eventModal.value) {
        if (e.key === 'Escape') closeEventModal()
        return
    }
    if (eventLightbox.value) {
        if (e.key === 'Escape') closeEventLightbox()
        if (e.key === 'ArrowRight') stepEventLightbox(1)
        if (e.key === 'ArrowLeft') stepEventLightbox(-1)
        return
    }
    if (lightbox.value === null) return
    if (e.key === 'Escape') closeLightbox()
    if (e.key === 'ArrowRight') stepLightbox(1)
    if (e.key === 'ArrowLeft') stepLightbox(-1)
}

onMounted(() => {
    initTheme()
    window.addEventListener('keydown', onKey)
    slideTimer = setInterval(() => { if (!sliderPaused.value) step(1) }, 5000)

    if (!logo.value) return
    let link = document.querySelector("link[rel~='icon']")
    if (!link) {
        link = document.createElement('link')
        link.rel = 'icon'
        document.head.appendChild(link)
    }
    link.type = 'image/png'
    link.href = logo.value
})

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey)
    clearInterval(slideTimer)
})

const card = 'overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900'
const more = 'inline-flex items-center gap-1 text-xs font-bold text-[#12306b] hover:underline dark:text-[#9dbbf5]'
const action = 'rounded-full bg-[#12306b] px-4 py-1.5 text-xs font-bold text-white transition hover:bg-[#1d448f]'
const heading = 'mb-3 flex items-center justify-between border-b-2 border-slate-300 pb-1.5 dark:border-slate-700'
const headingText = 'text-lg font-bold text-[#12306b] dark:text-[#9dbbf5]'
</script>

<template>
    <Head :title="`${schoolName} — ${t('Home')}`" />

    <div class="school-page min-h-screen overflow-x-clip bg-[#eef1f8] text-slate-800 transition-colors duration-300 dark:bg-slate-950 dark:text-slate-100">
        <PublicNavbar />

        <main class="mx-auto w-full space-y-4 px-3 py-4 sm:px-6 lg:px-[50px]">

            <!-- slider and messages -->
            <div class="grid gap-4 lg:grid-cols-12">
                <div :class="card" class="relative aspect-[4/3] sm:aspect-[16/9] lg:col-span-8 lg:aspect-auto lg:h-[39rem]" @mouseenter="sliderPaused = true" @mouseleave="sliderPaused = false">
                    <template v-if="slides.length">
                        <img v-for="(s, i) in slides" :key="s.src + i" :src="s.src" :alt="s.title || schoolName" :loading="i ? 'lazy' : 'eager'" class="absolute inset-0 h-full w-full object-cover transition-opacity duration-700" :class="i === slide % slides.length ? 'opacity-100' : 'opacity-0'">
                        <p v-if="slides[slide % slides.length]?.title" class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/75 to-transparent truncate px-4 pb-3 pt-10 text-sm font-semibold text-white sm:text-base">{{ slides[slide % slides.length].title }}</p>
                        <button type="button" class="absolute left-3 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full bg-[#12306b]/80 text-xl text-white transition hover:bg-[#12306b]" aria-label="Previous photo" @click="step(-1)">‹</button>
                        <button type="button" class="absolute right-3 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full bg-[#12306b]/80 text-xl text-white transition hover:bg-[#12306b]" aria-label="Next photo" @click="step(1)">›</button>
                    </template>
                    <div v-else class="flex h-full items-center justify-center bg-gradient-to-br from-[#12306b] to-[#1d448f] p-6 text-center text-2xl font-bold text-white">{{ hero?.title || schoolName }}</div>
                </div>

                <div class="grid content-start gap-4 sm:grid-cols-2 lg:col-span-4 lg:flex lg:flex-col">
                    <HomeBox v-for="m in messages" :key="m.role" :title="t(m.heading)">
                        <!-- what the office has written for this leader -->
                        <div v-if="leaders[m.key]" class="flex gap-3 p-3">
                            <img v-if="leaders[m.key].photo" :src="storage(leaders[m.key].photo)" :alt="leaders[m.key].name" loading="lazy" decoding="async" class="h-20 w-16 shrink-0 rounded-md border-2 border-[#e8b949] object-cover">
                            <div class="min-w-0">
                                <p class="break-words text-sm font-bold text-slate-900 dark:text-white">{{ leaders[m.key].name }}</p>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-[#92700f] dark:text-[#e8b949]">{{ t(m.role) }}</p>
                                <p v-if="leaders[m.key].excerpt" class="mt-1 line-clamp-3 break-words border-l-2 border-[#e8b949] pl-2 text-xs italic text-slate-600 dark:text-slate-300">{{ leaders[m.key].excerpt }}</p>
                                <Link :href="m.href" :class="more" class="mt-1 inline-block">{{ t('Read More') }} →</Link>
                            </div>
                        </div>
                        <div v-else class="flex gap-3 p-3">
                            <span class="flex h-20 w-16 shrink-0 items-center justify-center rounded-md border-2 border-[#e8b949] bg-slate-100 text-slate-400 dark:bg-slate-800">
                                <svg class="h-8 w-8" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                            </span>
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-slate-900 dark:text-white">{{ t(`${m.role}'s name`) }}</p>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-[#92700f] dark:text-[#e8b949]">{{ t(m.role) }}</p>
                                <p class="mt-1 border-l-2 border-[#e8b949] pl-2 text-xs italic text-slate-600 dark:text-slate-300">{{ t(`The ${m.role.toLowerCase()}'s message will be added here.`) }}</p>
                                <Link :href="m.href" :class="more" class="mt-1 inline-block">{{ t('Read More') }} →</Link>
                            </div>
                        </div>
                    </HomeBox>
                    <HomeBox :title="t('Why Study Here')" class="sm:col-span-2 lg:flex-1">
                        <div class="flex items-center gap-3 p-3">
                            <img v-if="logo" :src="logo" alt="" class="h-14 w-14 shrink-0 object-contain">
                            <ul v-if="reasons.length" class="min-w-0 space-y-1 text-xs text-slate-600 dark:text-slate-300">
                                <li v-for="(r, i) in reasons" :key="i" class="flex gap-1.5"><span class="text-[#12306b] dark:text-[#9dbbf5]">✓</span><span class="min-w-0 break-words">{{ r }}</span></li>
                            </ul>
                            <p v-else class="text-xs italic text-slate-500 dark:text-slate-400">{{ t('Why Study Here') }}</p>
                        </div>
                    </HomeBox>
                </div>
            </div>

            <!-- welcome and notices -->
            <div class="grid gap-4 lg:grid-cols-12">
                <HomeBox :title="lang === 'bn' ? `${schoolName}-এ স্বাগতম` : `Welcome to ${schoolName}`" class="lg:col-span-8" icon="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6">
                    <img v-if="about?.image" :src="storage(about.image)" alt="" loading="lazy" class="mx-4 mt-4 h-44 rounded-lg object-cover sm:h-52">
                    <p class="line-clamp-[12] whitespace-pre-line p-4 text-justify text-sm leading-7 text-slate-700 dark:text-slate-300">{{ about?.description || t('A short introduction to the school will appear here. Write it in Website Management → About School.') }}</p>
                </HomeBox>

                <HomeBox :title="t('Notices')" class="lg:col-span-4" icon="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 11-6 0">
                    <VerticalTicker v-if="notices.length" :items="notices">
                        <template #default="{ item }">
                            <button type="button" class="flex w-full gap-3 px-3 py-2.5 text-left transition hover:bg-slate-50 dark:hover:bg-slate-800" @click="openNoticeModal(item)">
                                <span class="w-11 shrink-0 overflow-hidden rounded-md text-center shadow-sm ring-1 ring-slate-200 dark:ring-slate-700">
                                    <span class="block bg-[#12306b] py-0.5 text-sm font-bold text-white">{{ day(item.notice_date) }}</span>
                                    <span class="block bg-white text-[10px] font-bold text-[#92700f] dark:bg-slate-800">{{ month(item.notice_date) }}</span>
                                </span>
                                <span class="min-w-0">
                                    <span class="line-clamp-1 text-[13px] font-semibold text-slate-800 dark:text-slate-100">{{ item.title }}</span>
                                    <span :class="more" class="mt-1">{{ t('Find More') }} →</span>
                                </span>
                            </button>
                        </template>
                    </VerticalTicker>
                    <p v-else class="h-72 p-4 text-sm text-slate-500">{{ t('No notice has been published yet.') }}</p>
                    <div class="mt-auto flex justify-end p-2"><Link href="/notices" :class="action">{{ t('View All Notices') }} »</Link></div>
                </HomeBox>
            </div>

            <!-- achievements, news and events | other notices, facebook -->
            <div class="grid gap-4 lg:grid-cols-12">
                <div class="space-y-4 lg:col-span-8">
                    <section>
                        <div :class="heading">
                            <h2 :class="headingText">🏆 {{ t('Achievements') }}</h2>
                            <Link href="/achievements" :class="more">{{ t('View All') }} »</Link>
                        </div>
                        <div v-if="achievements.length" class="grid gap-3 sm:grid-cols-3">
                            <AchievementCard v-for="a in achievements" :key="a.id" :item="a" compact />
                        </div>
                        <p v-else :class="card" class="p-4 text-sm text-slate-500">{{ t('No achievement has been added yet.') }}</p>
                    </section>

                    <section>
                        <div :class="heading">
                            <h2 :class="headingText">📰 {{ t('News & Events') }}</h2>
                            <button type="button" :class="more">{{ t('View All') }} »</button>
                        </div>
                        <div v-if="events.length" class="grid gap-3 sm:grid-cols-3">
                            <article v-for="event in events" :key="event.id" :class="card">
                                <button type="button" class="block w-full text-left" @click="openEventModal(event)">
                                    <span class="relative block aspect-[4/3] bg-slate-200 dark:bg-slate-800">
                                        <img v-if="eventCover(event)" :src="eventCover(event)" :alt="event.title" loading="lazy" class="h-full w-full object-cover">
                                        <span class="absolute left-2 top-2 rounded-full bg-[#12306b] px-2.5 py-0.5 text-[10px] font-bold text-white">{{ formatDate(event.event_date) }}</span>
                                    </span>
                                    <span class="block p-3"><span class="block truncate text-sm font-semibold">{{ event.title }}</span><span :class="more" class="mt-1">{{ t('Read More') }} →</span></span>
                                </button>
                            </article>
                        </div>
                        <p v-else :class="card" class="p-4 text-sm text-slate-500">{{ t('No news or event yet.') }}</p>
                    </section>

                    <HomeBox :title="t('Upcoming Events')" icon="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z">
                        <ul v-if="upcoming.length" class="grid sm:grid-cols-2">
                            <li v-for="event in upcoming" :key="event.id" class="border-b border-slate-100 dark:border-slate-800">
                                <button type="button" class="flex w-full items-center gap-3 px-3 py-2.5 text-left transition hover:bg-slate-50 dark:hover:bg-slate-800" @click="openEventModal(event)">
                                    <span class="w-12 shrink-0 overflow-hidden rounded-md text-center shadow-sm ring-1 ring-slate-200 dark:ring-slate-700">
                                        <span class="block bg-[#b91c1c] py-0.5 text-sm font-bold text-white">{{ day(event.event_date) }}</span>
                                        <span class="block bg-white text-[10px] font-bold text-[#92700f] dark:bg-slate-800">{{ month(event.event_date) }}</span>
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block truncate text-[13px] font-semibold text-slate-800 dark:text-slate-100">{{ event.title }}</span>
                                        <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ [event.location, event.event_time && num(event.event_time)].filter(Boolean).join(' · ') }}</span>
                                    </span>
                                </button>
                            </li>
                        </ul>
                        <p v-else class="p-4 text-sm text-slate-500">{{ t('No upcoming event.') }}</p>
                    </HomeBox>
                </div>

                <div class="space-y-4 lg:col-span-4">
                    <HomeBox :title="t('Facebook Page')" icon="M18 2h-3a5 5 0 00-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 011-1h3z">
                        <iframe v-if="facebook" :src="facebook" title="Facebook page" loading="lazy" class="h-[360px] w-full border-0 bg-white" allow="encrypted-media" />
                        <p v-else class="p-4 text-sm text-slate-500">{{ t("Add the school's Facebook page link in Website Management → Settings to show it here.") }}</p>
                    </HomeBox>

                    <HomeBox :title="t('Quick Links')" icon="M13.8 12H3m0 0l4-4m-4 4l4 4M21 5v14">
                        <ul class="grid grid-cols-2 gap-2 p-3">
                            <li v-for="q in quickLinks" :key="q.href">
                                <Link :href="q.href" class="group flex h-full items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-2.5 text-[13px] font-semibold leading-tight text-slate-700 transition hover:border-[#e8b949] hover:bg-white hover:text-[#12306b] hover:shadow-sm dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-200 dark:hover:bg-slate-800 dark:hover:text-[#9dbbf5]">
                                    <span class="text-lg leading-none transition-transform group-hover:scale-110" aria-hidden="true">{{ q.icon }}</span>
                                    <span class="min-w-0 break-words">{{ t(q.label) }}</span>
                                </Link>
                            </li>
                        </ul>
                    </HomeBox>

                    <HomeBox v-if="contactLines.length" :title="t('Contact Us')" icon="M3 5a2 2 0 012-2h3.3a1 1 0 011 .7l1.5 4.5a1 1 0 01-.5 1.2l-2.3 1.1a11 11 0 005.5 5.5l1.1-2.3a1 1 0 011.2-.5l4.5 1.5a1 1 0 01.7 1V19a2 2 0 01-2 2h-1C9.7 21 3 14.3 3 6V5z">
                        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                            <li v-for="c in contactLines" :key="c.label" class="flex gap-3 px-4 py-2.5">
                                <span class="mt-0.5 text-base leading-none" aria-hidden="true">{{ c.icon }}</span>
                                <div class="min-w-0">
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-[#92700f] dark:text-[#e8b949]">{{ t(c.label) }}</p>
                                    <a v-if="c.href" :href="c.href" class="break-words text-sm font-semibold text-slate-800 hover:underline dark:text-slate-100">{{ c.value }}</a>
                                    <p v-else class="whitespace-pre-line break-words text-sm text-slate-700 dark:text-slate-200">{{ c.value }}</p>
                                </div>
                            </li>
                        </ul>
                        <div v-if="school.maps_url" class="p-3 pt-1"><a :href="school.maps_url" target="_blank" rel="noopener" :class="action" class="inline-block">{{ t('Get Directions') }} ↗</a></div>
                    </HomeBox>
                </div>
            </div>

            <!-- photo gallery, running from right to left -->
            <section :class="card" class="p-3 sm:p-4">
                <div :class="heading">
                    <h2 :class="headingText">🖼️ {{ t('Photo Gallery') }}</h2>
                    <button type="button" :class="more">{{ t('View All') }} »</button>
                </div>
                <div v-if="strip.length" class="gallery overflow-hidden">
                    <div class="slide flex w-max" :style="{ animationDuration: `${strip.length * 4}s` }">
                        <template v-for="copy in 2" :key="copy">
                            <button v-for="(image, i) in strip" :key="`${copy}-${i}`" type="button" class="mr-3 h-28 w-44 shrink-0 overflow-hidden rounded-lg sm:h-36 sm:w-56" :aria-hidden="copy === 2 || undefined" :tabindex="copy === 2 ? -1 : 0" @click="openLightbox(image.index)">
                                <img :src="image.src" :alt="image.title" loading="lazy" class="h-full w-full object-cover transition duration-500 hover:scale-105">
                            </button>
                        </template>
                    </div>
                </div>
                <p v-else class="py-6 text-center text-sm text-slate-500">{{ t('No photo has been added yet.') }}</p>
            </section>

            <!-- teachers and staff -->
            <HomeBox :title="t('Our Teachers & Staff')" icon="M17 20h5v-2a4 4 0 00-4-4h-1M9 20H4v-2a4 4 0 014-4h1m8-5a4 4 0 11-8 0 4 4 0 018 0z">
                <div v-if="teachers.length" class="grid grid-cols-2 gap-3 p-3 sm:p-4 lg:grid-cols-4">
                    <article v-for="teacher in teachers" :key="teacher.id" :class="card" class="text-center">
                        <div class="aspect-square bg-slate-100 dark:bg-slate-800">
                            <img v-if="teacher.photo" :src="storage(teacher.photo)" :alt="teacher.name" loading="lazy" class="h-full w-full object-cover object-top">
                            <span v-else class="flex h-full items-center justify-center text-5xl font-bold text-[#12306b]/40 dark:text-[#9dbbf5]/40">{{ teacher.name?.charAt(0) }}</span>
                        </div>
                        <div class="p-3">
                            <h3 class="truncate text-sm font-bold">{{ teacher.name }}</h3>
                            <p class="truncate text-xs font-semibold text-[#92700f] dark:text-[#e8b949]">{{ teacher.designation || t('Teacher') }}</p>
                            <div class="mt-2 flex h-6 justify-center gap-3">
                                <a v-if="teacher.phone" :href="`tel:${teacher.phone}`" :class="more">{{ t('Call') }}</a>
                                <a v-if="whatsappLink(teacher.phone)" :href="whatsappLink(teacher.phone)" target="_blank" rel="noopener" :class="more">WhatsApp</a>
                                <a v-if="teacher.email" :href="`mailto:${teacher.email}`" :class="more">{{ t('Email') }}</a>
                            </div>
                        </div>
                    </article>
                </div>
                <p v-else class="p-6 text-center text-sm text-slate-500">{{ t('Teachers will appear here once added from the admin panel.') }}</p>
                <div v-if="teachers.length" class="flex justify-end p-2"><Link href="/teachers" :class="action">{{ t('View All Teachers') }} »</Link></div>
            </HomeBox>

            <!-- statistics and visitor counter -->
            <div class="grid gap-4 lg:grid-cols-12">
                <section ref="statsBox" class="figures relative isolate overflow-hidden rounded-xl px-3 py-7 text-center text-white sm:flex sm:min-h-[27rem] sm:flex-col sm:justify-center sm:py-10 lg:col-span-8 [text-shadow:0_1px_6px_rgba(11,31,72,0.95)]">
                    <BangladeshMap class="pointer-events-none absolute inset-0 -z-10 h-full w-full py-2" />
                    <h2 class="text-2xl font-extrabold uppercase tracking-widest text-[#e8b949]">{{ t('Statistics') }}</h2>
                    <p class="text-sm text-white/80">{{ t('Our school family in numbers') }}</p>
                    <dl class="mt-6 grid grid-cols-2 justify-items-center gap-4 sm:grid-cols-4">
                        <div v-for="[label, value] in figures" :key="label" class="flex h-28 w-28 flex-col items-center justify-center rounded-full border-2 border-[#e8b949] bg-[#0b1f48]/65 shadow-lg backdrop-blur-[2px] transition duration-300 hover:-translate-y-1 hover:bg-[#0b1f48]/90">
                            <dd class="text-2xl font-extrabold tabular-nums">{{ num(Math.round(value * counted)) }}</dd>
                            <dt class="text-xs text-white/80">{{ t(label) }}</dt>
                        </div>
                    </dl>
                </section>
                <section :class="card" class="flex flex-col lg:col-span-4">
                    <h2 class="border-b border-slate-200 py-3 text-center text-lg font-bold dark:border-slate-800">{{ t('Visitor Counter') }}</h2>
                    <table class="w-full flex-1 text-sm">
                        <tbody>
                            <tr v-for="label in visitors" :key="label" class="border-b border-slate-100 last:border-0 dark:border-slate-800"><td class="px-5 py-2.5">{{ t(label) }}</td><td class="px-5 py-2.5 text-right font-semibold">—</td></tr>
                        </tbody>
                    </table>
                </section>
            </div>
        </main>

        <!-- Gallery Lightbox -->
        <Transition name="fade">
            <div
                v-if="lightbox !== null && galleryImages.length > 0"
                class="fixed inset-0 z-[100] flex items-center justify-center bg-black/90 p-4"
                role="dialog"
                aria-modal="true"
                @click="onGalleryBackdropClick"
            >
                <button type="button" class="absolute right-3 sm:right-4 top-3 sm:top-4 flex h-10 sm:h-11 w-10 sm:w-11 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/20 hover:scale-110 cursor-pointer" aria-label="Close" @click.stop="closeLightbox">
                    <svg class="h-5 sm:h-6 w-5 sm:w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
                <button type="button" class="absolute left-2 sm:left-3 lg:left-6 flex h-10 sm:h-11 w-10 sm:w-11 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/20 hover:scale-110 cursor-pointer" aria-label="Previous photo" @click.stop="stepLightbox(-1)">
                    <svg class="h-5 sm:h-6 w-5 sm:w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7" /></svg>
                </button>
                <div class="flex flex-col items-center gap-3 max-w-full" @click.stop>
                    <img :src="galleryImages[lightbox]?.src" :alt="galleryImages[lightbox]?.title" class="max-h-[80vh] max-w-full rounded-2xl object-contain shadow-2xl" />
                    <p v-if="galleryImages[lightbox]?.title" class="text-sm sm:text-base font-bold text-white text-center px-4 max-w-2xl truncate">
                        {{ galleryImages[lightbox].title }}
                    </p>
                </div>
                <button type="button" class="absolute right-2 sm:right-3 lg:right-6 flex h-10 sm:h-11 w-10 sm:w-11 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/20 hover:scale-110 cursor-pointer" aria-label="Next photo" @click.stop="stepLightbox(1)">
                    <svg class="h-5 sm:h-6 w-5 sm:w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" /></svg>
                </button>
            </div>
        </Transition>

        <!-- Notice Modal -->
        <Transition name="fade">
            <div
                v-if="noticeModal"
                class="fixed inset-0 z-[105] flex items-end sm:items-center justify-center bg-black/70 backdrop-blur-sm p-0 sm:p-4"
                role="dialog"
                aria-modal="true"
                @click="onNoticeBackdropClick"
            >
                <div
                    class="relative w-full sm:max-w-2xl max-h-[92vh] sm:max-h-[88vh] overflow-hidden rounded-t-3xl sm:rounded-3xl bg-white dark:bg-slate-900 shadow-2xl ring-1 ring-slate-200 dark:ring-slate-700 flex flex-col"
                    @click.stop
                >
                    <!-- Header -->
                    <div class="relative gradient-brand px-4 sm:px-6 lg:px-8 pt-5 sm:pt-6 pb-5 sm:pb-6 text-white shrink-0">
                        <button
                            type="button"
                            class="absolute right-3 sm:right-4 top-3 sm:top-4 flex h-9 w-9 sm:h-10 sm:w-10 items-center justify-center rounded-full bg-white/15 text-white transition hover:bg-white/25 hover:scale-110 cursor-pointer"
                            aria-label="Close notice"
                            @click="closeNoticeModal"
                        >
                            <svg class="h-4 w-4 sm:h-5 sm:w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>

                        <span class="inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-1 text-xs font-bold uppercase tracking-wide ring-1 ring-white/20">
                            <span class="h-1.5 w-1.5 rounded-full bg-accent"></span>
                            {{ t('Notice') }}
                        </span>

                        <h3 class="mt-2.5 sm:mt-3 pr-10 text-lg sm:text-xl font-extrabold leading-snug">
                            {{ noticeModal.title }}
                        </h3>

                        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-white/85">
                            <span v-if="noticeModal.notice_date" class="inline-flex items-center gap-1.5">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                                {{ formatDate(noticeModal.notice_date) }}
                            </span>
                            <span v-if="noticeModal.created_at" class="inline-flex items-center gap-1.5">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                {{ t('Published') }} {{ formatDate(noticeModal.created_at) }}
                            </span>
                        </div>
                    </div>

                    <!-- Body -->
                    <div class="flex-1 overflow-y-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-6">
                        <div
                            v-if="noticeModal.description"
                            class="prose prose-sm sm:prose-base max-w-none text-slate-700 dark:text-slate-200 leading-relaxed whitespace-pre-line break-words"
                        >
                            {{ noticeModal.description }}
                        </div>
                        <p v-else class="text-sm text-slate-500 dark:text-slate-400 italic">
                            {{ t('No description available for this notice.') }}
                        </p>
                    </div>

                    <!-- Footer -->
                    <div class="shrink-0 border-t border-slate-100 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-900/60 px-4 sm:px-6 lg:px-8 py-3 sm:py-4 flex items-center justify-end gap-2">
                        <Link :href="`/notices/${noticeModal.id}`" class="inline-flex items-center justify-center rounded-full border border-slate-300 px-4 sm:px-6 py-2 sm:py-2.5 text-xs sm:text-sm font-bold text-slate-700 transition hover:bg-white dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">{{ t('Open full page') }}</Link>
                        <button
                            type="button"
                            class="inline-flex items-center justify-center rounded-full bg-brand px-4 sm:px-6 py-2 sm:py-2.5 text-xs sm:text-sm font-bold text-white shadow-md shadow-[#1d448f]/20 transition hover:brightness-110 active:scale-95 cursor-pointer"
                            @click="closeNoticeModal"
                        >
                            {{ t('Close') }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- Event Modal -->
        <Transition name="fade">
            <div
                v-if="eventModal"
                class="fixed inset-0 z-[105] flex items-end sm:items-center justify-center bg-black/70 backdrop-blur-sm p-0 sm:p-4"
                role="dialog"
                aria-modal="true"
                @click="onEventModalBackdropClick"
            >
                <div
                    class="relative w-full sm:max-w-2xl max-h-[92vh] sm:max-h-[88vh] overflow-hidden rounded-t-3xl sm:rounded-3xl bg-white dark:bg-slate-900 shadow-2xl ring-1 ring-slate-200 dark:ring-slate-700 flex flex-col"
                    @click.stop
                >
                    <!-- Header -->
                    <div class="relative bg-accent px-4 sm:px-6 lg:px-8 pt-5 sm:pt-6 pb-5 sm:pb-6 text-[#1f2937] shrink-0">
                        <button
                            type="button"
                            class="absolute right-3 sm:right-4 top-3 sm:top-4 flex h-9 w-9 sm:h-10 sm:w-10 items-center justify-center rounded-full bg-white/60 text-[#1f2937] transition hover:bg-white/90 hover:scale-110 cursor-pointer"
                            aria-label="Close event"
                            @click="closeEventModal"
                        >
                            <svg class="h-4 w-4 sm:h-5 sm:w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>

                        <span class="inline-flex items-center gap-2 rounded-full bg-white/60 px-3 py-1 text-xs font-bold uppercase tracking-wide ring-1 ring-black/10">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#1d448f]"></span>
                            {{ t('Event') }}
                        </span>

                        <h3 class="mt-2.5 sm:mt-3 pr-10 text-lg sm:text-xl font-extrabold leading-snug">
                            {{ eventModal.title }}
                        </h3>

                        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-[#1f2937]/80">
                            <span v-if="eventModal.event_date" class="inline-flex items-center gap-1.5">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                                {{ formatDate(eventModal.event_date) }}
                            </span>
                            <span v-if="eventModal.event_time" class="inline-flex items-center gap-1.5">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                {{ num(eventModal.event_time) }}
                            </span>
                            <span v-if="eventModal.location" class="inline-flex items-center gap-1.5">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                {{ eventModal.location }}
                            </span>
                        </div>
                    </div>

                    <!-- Body -->
                    <div class="flex-1 overflow-y-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-6">
                        <div
                            v-if="eventModal.description"
                            class="prose prose-sm sm:prose-base max-w-none text-slate-700 dark:text-slate-200 leading-relaxed whitespace-pre-line break-words"
                        >
                            {{ eventModal.description }}
                        </div>
                        <p v-else class="text-sm text-slate-500 dark:text-slate-400 italic">
                            {{ t('No description available for this event.') }}
                        </p>

                        <!-- Event Images Gallery -->
                        <div v-if="eventImages(eventModal).length > 0" class="mt-5">
                            <p class="mb-2 text-xs sm:text-sm font-bold text-[#12306b] dark:text-white">
                                {{ num(eventImages(eventModal).length) }} {{ t('Photos') }}
                            </p>
                            <div class="grid grid-cols-3 sm:grid-cols-4 gap-2">
                                <button
                                    v-for="(img, idx) in eventImages(eventModal)"
                                    :key="idx"
                                    type="button"
                                    class="relative aspect-square overflow-hidden rounded-xl ring-1 ring-black/5 group cursor-pointer focus:outline-none focus-visible:ring-4 focus-visible:ring-[#e8b949]"
                                    :aria-label="`Open photo ${idx + 1}`"
                                    @click="openEventLightbox(eventModal, idx)"
                                >
                                    <img
                                        :src="img"
                                        :alt="eventModal.title"
                                        loading="lazy"
                                        class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-110"
                                    />
                                    <span class="absolute inset-0 flex items-center justify-center bg-black/0 group-hover:bg-black/30 transition">
                                        <svg class="h-5 w-5 text-white opacity-0 group-hover:opacity-100 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M21 21l-4.35-4.35M11 8v6m-3-3h6m5 0a8 8 0 11-16 0 8 8 0 0116 0z" />
                                        </svg>
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="shrink-0 border-t border-slate-100 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-900/60 px-4 sm:px-6 lg:px-8 py-3 sm:py-4 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center justify-center rounded-full bg-brand px-4 sm:px-6 py-2 sm:py-2.5 text-xs sm:text-sm font-bold text-white shadow-md shadow-[#1d448f]/20 transition hover:brightness-110 active:scale-95 cursor-pointer"
                            @click="closeEventModal"
                        >
                            {{ t('Close') }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- Event Lightbox -->
        <Transition name="fade">
            <div
                v-if="eventLightbox"
                class="fixed inset-0 z-[110] flex flex-col items-center justify-center bg-black/95 p-3 sm:p-6"
                role="dialog"
                aria-modal="true"
                @click="onEventBackdropClick"
            >
                <div class="relative flex w-full flex-1 items-center justify-center" @click.stop>
                    <button
                        v-if="eventLightbox.images.length > 1"
                        type="button"
                        class="absolute left-1 sm:left-4 top-1/2 -translate-y-1/2 z-20 flex h-10 sm:h-11 w-10 sm:w-11 items-center justify-center rounded-full bg-black/50 text-white backdrop-blur-sm transition hover:bg-black/70 hover:scale-110 cursor-pointer"
                        aria-label="Previous"
                        @click.stop="stepEventLightbox(-1)"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7" /></svg>
                    </button>

                    <div class="relative inline-block max-w-[92vw]">
                        <img
                            :key="eventLightbox.index"
                            :src="eventLightbox.images[eventLightbox.index]"
                            :alt="eventLightbox.title"
                            class="max-h-[68vh] sm:max-h-[72vh] max-w-[92vw] rounded-2xl object-contain shadow-2xl"
                        />

                        <button
                            type="button"
                            class="absolute -top-3 -right-3 sm:-top-4 sm:-right-4 z-30 flex h-9 w-9 sm:h-11 sm:w-11 items-center justify-center rounded-full bg-white text-slate-800 shadow-xl ring-1 ring-black/10 transition hover:bg-red-500 hover:text-white hover:scale-110 cursor-pointer"
                            aria-label="Close"
                            @click.stop="closeEventLightbox"
                        >
                            <svg class="h-4 w-4 sm:h-5 sm:w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" /></svg>
                        </button>
                    </div>

                    <button
                        v-if="eventLightbox.images.length > 1"
                        type="button"
                        class="absolute right-1 sm:right-4 top-1/2 -translate-y-1/2 z-20 flex h-10 sm:h-11 w-10 sm:w-11 items-center justify-center rounded-full bg-black/50 text-white backdrop-blur-sm transition hover:bg-black/70 hover:scale-110 cursor-pointer"
                        aria-label="Next"
                        @click.stop="stepEventLightbox(1)"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" /></svg>
                    </button>
                </div>

                <div class="relative mt-3 sm:mt-4 max-w-[92vw] text-center" @click.stop>
                    <p class="truncate text-sm sm:text-base font-bold text-white">{{ eventLightbox.title }}</p>
                    <p class="text-xs text-white/80 mt-0.5">
                        {{ eventLightbox.index + 1 }} / {{ eventLightbox.images.length }}
                    </p>
                </div>

                <div
                    v-if="eventLightbox.images.length > 1"
                    class="mt-3 sm:mt-4 flex max-w-[92vw] gap-2 overflow-x-auto pb-1"
                    @click.stop
                >
                    <button
                        v-for="(thumb, ti) in eventLightbox.images"
                        :key="ti"
                        type="button"
                        class="h-12 w-12 min-[400px]:h-14 min-[400px]:w-14 sm:h-16 sm:w-16 shrink-0 overflow-hidden rounded-xl ring-2 transition cursor-pointer"
                        :class="ti === eventLightbox.index ? 'ring-[#e8b949] opacity-100' : 'ring-white/20 opacity-60 hover:opacity-100'"
                        :aria-label="`Go to photo ${ti + 1}`"
                        @click.stop="setEventLightbox(ti)"
                    >
                        <img :src="thumb" alt="" class="h-full w-full object-cover" />
                    </button>
                </div>
            </div>
        </Transition>

        <PublicFooter />
    </div>
</template>

<style scoped>
.slide { animation: slide linear infinite; }
.gallery:hover .slide, .gallery:focus-within .slide { animation-play-state: paused; }
@keyframes slide { to { transform: translateX(-50%); } }
.figures { background-color: #12306b; background-image: radial-gradient(rgba(255, 255, 255, .14) 1px, transparent 1.5px); background-size: 14px 14px; }
.gradient-brand { background: linear-gradient(135deg, #0b1f48, #1d448f); }
.bg-brand { background-color: #12306b; }
.bg-accent { background-color: #e8b949; }
.fade-enter-active, .fade-leave-active { transition: opacity .25s ease; }
.fade-enter-from, .fade-leave-to { opacity: 0; }
@media (prefers-reduced-motion: reduce) {
    .slide { animation: none; }
    .gallery { overflow-x: auto; }
}
</style>
