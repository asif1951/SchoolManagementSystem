<script setup>
import { Link, usePage, router } from '@inertiajs/vue3'
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useTheme } from '@/composables/useTheme'
import { trackVisit } from '@/composables/useVisitors'
import menu from './publicMenu'
import { awaitTranslation, syncLang, usePublicLang } from '@/composables/usePublicLang'

// a page can do without the strip of latest notices under the menu
defineProps({ ticker: { type: Boolean, default: true } })

const page = usePage()
const { lang, setLang, t, num, locale } = usePublicLang()
const { theme, toggleTheme, initTheme } = useTheme()

const school = computed(() => page.props.school ?? {})
const schoolName = computed(() => (lang.value === 'bn' && school.value.name_bn) || school.value.name || 'School Management')
const schoolLogo = computed(() => (school.value.logo ? `/storage/${school.value.logo}` : null))
const logoBroken = ref(false)
// one phone number and one email beside the name
const contacts = computed(() => [
    { label: 'Call Us', value: school.value.phone && num(school.value.phone), href: `tel:${String(school.value.phone ?? '').replace(/\s+/g, '')}`, icon: 'M3 5a2 2 0 012-2h3.3a1 1 0 011 .7l1.5 4.5a1 1 0 01-.5 1.2l-2.3 1.1a11 11 0 005.5 5.5l1.1-2.3a1 1 0 011.2-.5l4.5 1.5a1 1 0 01.7 1V19a2 2 0 01-2 2h-1C9.7 21 3 14.3 3 6V5z' },
    { label: 'Email Us', value: school.value.email, href: `mailto:${school.value.email}`, icon: 'M3 8l9 6 9-6M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z' },
].filter((c) => c.value))
const user = computed(() => page.props.auth?.user)
const isStaff = computed(() => !!user.value?.role && user.value.role !== 'user')

const facts = computed(() => [
    ['EIIN', school.value.eiin],
    ['Estd', school.value.established_year],
])

// ---- latest notices, one after another -------------------------------------------------------------
const notices = computed(() => page.props.latestNotices ?? [])

let retry = null
watch(() => page.props.translationPending, (pending) => {
    clearTimeout(retry)
    if (pending && typeof window !== 'undefined') retry = awaitTranslation()
}, { immediate: true })
onBeforeUnmount(() => clearTimeout(retry))

// ---- menus -----------------------------------------------------------------------------------------
const open = ref(null)           // desktop dropdown, or the user's own menu ('user')
const mobile = ref(false)
const section = ref(null)        // the open group of the phone menu
const closeAll = () => { open.value = null; mobile.value = false; section.value = null }
const onClickOutside = (e) => { if (!e.target.closest('[data-menu]')) open.value = null }
const onKey = (e) => { if (e.key === 'Escape') closeAll() }
const onFocusOut = (e) => { if (!e.currentTarget.contains(e.relatedTarget)) open.value = null }
const logout = () => { closeAll(); router.post(route('logout')) }

onMounted(() => {
    initTheme()
    trackVisit()
    syncLang()
    document.addEventListener('click', onClickOutside)
    document.addEventListener('keydown', onKey)
})
onBeforeUnmount(() => {
    document.removeEventListener('click', onClickOutside)
    document.removeEventListener('keydown', onKey)
})

const quiet = 'whitespace-nowrap font-semibold text-white/85 transition hover:text-[#e8b949]'
</script>

<template>
    <div class="contents">
        <!-- TOP STRIP -->
        <div class="relative z-[60] bg-[#0b1f48] text-xs text-white dark:border-b dark:border-slate-800 dark:bg-slate-950">
            <div class="mx-auto flex w-full flex-wrap items-center justify-between gap-x-6 gap-y-1.5 px-3 py-1.5 sm:px-6 lg:px-[50px]">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <span v-if="school.address" class="hidden max-w-[18rem] truncate text-white/80 md:block">📍 {{ school.address }}</span>
                    <span v-for="[label, value] in facts" :key="label" class="whitespace-nowrap text-white/70">{{ t(label) }}: <b class="font-semibold text-white">{{ value ? num(value) : '—' }}</b></span>
                </div>
                <div class="ml-auto flex w-full items-center justify-between gap-1.5 text-[11px] sm:w-auto sm:justify-end sm:gap-3 sm:text-xs">
                    <Link href="/admission" class="whitespace-nowrap rounded-full bg-[#b91c1c] px-2 py-1 sm:px-3.5 font-bold text-white ring-1 ring-white/20 transition hover:bg-[#dc2626]">{{ t('Online Admission') }}</Link>
                    <a v-if="school.facebook_url" :href="school.facebook_url" target="_blank" rel="noopener" :class="[quiet, 'max-[359px]:hidden']" aria-label="Facebook">f</a>
                    <template v-if="user && isStaff">
                        <Link :href="route('dashboard')" :class="quiet">{{ t('Dashboard') }}</Link>
                        <button type="button" :class="quiet" @click="logout">{{ t('Logout') }}</button>
                    </template>
                    <span v-else-if="user" class="relative" data-menu>
                        <button type="button" :class="[quiet, 'max-w-[6rem] truncate sm:max-w-none']" :aria-expanded="open === 'user'" @click="open = open === 'user' ? null : 'user'">{{ user.name }} ▾</button>
                        <span v-if="open === 'user'" class="absolute right-0 top-full mt-2 block w-48 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                            <Link :href="route('profile.edit')" class="block px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">{{ t('Profile') }}</Link>
                            <button type="button" class="block w-full px-4 py-2 text-left text-sm text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-900/20" @click="logout">{{ t('Logout') }}</button>
                        </span>
                    </span>
                    <template v-else>
                        <Link :href="route('login')" :class="quiet">{{ t('Login') }}</Link>
                        <Link :href="route('register')" :class="quiet">{{ t('Register') }}</Link>
                    </template>
                    <span class="inline-flex shrink-0 overflow-hidden rounded-full border border-white/30 text-[10px] font-bold sm:text-[11px]" role="group" aria-label="Language">
                        <button v-for="[code, label] in [['en', 'ENG'], ['bn', 'BNG']]" :key="code" type="button" class="px-1.5 py-0.5 transition sm:px-2.5" :class="lang === code ? 'bg-[#e8b949] text-[#0b1f48]' : 'text-white/80 hover:bg-white/10'" :aria-pressed="lang === code" @click="setLang(code)">{{ label }}</button>
                    </span>
                    <button type="button" class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full border border-white/30 text-[#e8b949] transition hover:bg-white/10" :aria-label="theme === 'dark' ? 'Use light mode' : 'Use dark mode'" :title="theme === 'dark' ? 'Light mode' : 'Dark mode'" @click="toggleTheme">
                        <svg v-if="theme === 'dark'" class="h-3 w-3" fill="currentColor" viewBox="0 0 24 24"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z" /></svg>
                        <svg v-else class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4" /><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" /></svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- SCHOOL NAME ROW (on a phone it carries the menu and stays on top) -->
        <header class="sticky top-0 z-50 border-b border-[#e8b949] bg-[#12306b] dark:bg-slate-900 lg:static lg:z-[55]">
            <div class="mx-auto flex min-h-[3.75rem] w-full items-center justify-between gap-3 px-3 py-1.5 sm:px-6 lg:min-h-[4.75rem] lg:px-[50px]">
                <Link href="/" class="flex min-w-0 items-center gap-3" @click="closeAll">
                    <img v-if="schoolLogo && !logoBroken" :src="schoolLogo" alt="" class="h-11 w-11 shrink-0 object-contain sm:h-12 sm:w-12 lg:h-14 lg:w-14" @error="logoBroken = true">
                    <span v-else class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-[#12306b] text-xl font-bold text-white sm:h-12 sm:w-12 lg:h-14 lg:w-14">{{ schoolName.charAt(0) }}</span>
                    <span class="min-w-0">
                        <span class="block text-base font-extrabold leading-tight uppercase tracking-wide text-white sm:text-xl lg:text-2xl">{{ schoolName }}</span>
                        <span v-if="school.name_bn && lang === 'en'" lang="bn" class="block text-[13px] font-semibold leading-snug text-[#e8b949] sm:text-sm lg:text-[15px]">{{ school.name_bn }}</span>
                        <span v-else-if="school.motto" class="block text-[11px] leading-snug text-white/75 sm:text-[13px]">{{ school.motto }}</span>
                    </span>
                </Link>

                <div class="flex shrink-0 items-center gap-2">
                    <div class="hidden items-center gap-8 lg:flex">
                        <a v-for="c in contacts" :key="c.label" :href="c.href" class="group flex items-center gap-2.5" :aria-label="`${c.label}: ${c.value}`">
                            <span class="flex h-9 w-9 items-center justify-center rounded-full border-2 border-[#e8b949] text-[#e8b949] transition group-hover:bg-[#e8b949] group-hover:text-[#0b1f48]">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path :d="c.icon" /></svg>
                            </span>
                            <span class="text-[15px] font-semibold text-white">{{ c.value }}</span>
                        </a>
                    </div>

                    <button type="button" class="flex h-10 w-10 items-center justify-center rounded-xl border border-white/30 text-white lg:hidden" :aria-expanded="mobile" aria-label="Menu" @click="mobile = !mobile">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path :d="mobile ? 'M6 18L18 6M6 6l12 12' : 'M4 6h16M4 12h16M4 18h16'" /></svg>
                    </button>
                </div>
            </div>

            <!-- phone and tablet menu -->
            <nav v-if="mobile" class="max-h-[calc(100dvh-4rem)] overflow-y-auto border-t border-slate-200 bg-white px-3 py-2 dark:border-slate-800 dark:bg-slate-900 sm:max-h-[calc(100dvh-5rem)] sm:px-6 lg:hidden">
                <template v-for="m in menu" :key="m.label">
                    <Link v-if="!m.items" :href="m.href" class="block rounded-lg px-3 py-2.5 text-sm font-semibold text-[#12306b] hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800" @click="closeAll">{{ t(m.label) }}</Link>
                    <div v-else>
                        <button type="button" class="flex w-full items-center justify-between rounded-lg px-3 py-2.5 text-sm font-semibold text-[#12306b] hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800" :aria-expanded="section === m.label" @click="section = section === m.label ? null : m.label">
                            {{ t(m.label) }}<span class="transition" :class="section === m.label && 'rotate-180'">▾</span>
                        </button>
                        <div v-if="section === m.label" class="mb-1 ml-3 grid grid-cols-1 border-l-2 border-[#e8b949] pl-2 min-[420px]:grid-cols-2">
                            <component :is="item.href ? Link : 'button'" v-for="item in m.items" :key="item.label" :href="item.href" :type="item.href ? undefined : 'button'" class="rounded-md px-3 py-2 text-left text-sm text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800">{{ t(item.label) }}</component>
                        </div>
                    </div>
                </template>
            </nav>
        </header>

        <div v-if="contacts.length" class="flex flex-wrap items-center justify-center gap-x-6 gap-y-1 border-b border-slate-200 bg-slate-50 px-3 py-1 text-[13px] dark:border-slate-800 dark:bg-slate-900 lg:hidden">
            <a v-for="c in contacts" :key="c.label" :href="c.href" class="flex min-w-0 items-center gap-2 font-semibold text-[#12306b] dark:text-slate-200">
                <svg class="h-4 w-4 shrink-0 text-[#12306b] dark:text-[#9dbbf5]" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path :d="c.icon" /></svg>
                <span class="break-all">{{ c.value }}</span>
            </a>
        </div>

        <!-- MENU BAR (large screens): stays on top while the page scrolls -->
        <nav class="sticky top-0 z-50 hidden bg-[#1d448f] shadow-md dark:border-b dark:border-slate-800 dark:bg-slate-800 lg:block" aria-label="Main">
            <ul class="mx-auto flex w-full items-stretch justify-between px-4 lg:px-[42px] xl:px-[34px]">
                <li v-for="(m, i) in menu" :key="m.label" class="relative" data-menu @mouseenter="open = m.items ? m.label : null" @mouseleave="open = null" @focusout="onFocusOut">
                    <Link v-if="!m.items" :href="m.href" class="flex h-11 items-center border-b-[3px] px-2 text-sm font-semibold text-white transition hover:bg-white/10 xl:px-4 xl:text-[15px]" :class="page.url.split('?')[0] === m.href ? 'border-[#e8b949]' : 'border-transparent'">{{ t(m.label) }}</Link>
                    <template v-else>
                        <button type="button" class="flex h-11 items-center gap-1 border-b-[3px] px-2 text-sm font-semibold text-white transition hover:bg-white/10 xl:px-4 xl:text-[15px]" :class="open === m.label ? 'border-[#e8b949] bg-white/10' : 'border-transparent'" :aria-expanded="open === m.label" @click="open = m.label">
                            {{ t(m.label) }}
                            <svg class="h-3.5 w-3.5 opacity-70 transition" :class="open === m.label && 'rotate-180'" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6" /></svg>
                        </button>
                        <Transition name="drop">
                            <div v-if="open === m.label" class="absolute top-full z-50 rounded-b-xl border border-t-0 border-slate-200 bg-white p-2 shadow-2xl shadow-slate-900/20 dark:border-slate-700 dark:bg-slate-900" :class="[m.items.length > 7 ? 'grid w-[30rem] grid-cols-2 gap-x-2' : 'w-72', i > menu.length / 2 ? 'right-0' : 'left-0']">
                                <component :is="item.href ? Link : 'button'" v-for="item in m.items" :key="item.label" :href="item.href" :type="item.href ? undefined : 'button'" class="group flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-slate-700 transition hover:bg-[#eaf0fb] hover:text-[#12306b] dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-[#9dbbf5]" @click="open = null">
                                    <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-slate-300 transition group-hover:bg-[#e8b949] dark:bg-slate-600" />{{ t(item.label) }}
                                </component>
                            </div>
                        </Transition>
                    </template>
                </li>
            </ul>
        </nav>

        <div v-if="ticker" class="mx-auto mt-3 w-full px-3 sm:px-6 lg:px-[50px]">
            <div class="flex items-stretch overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <span class="flex shrink-0 items-center gap-2 bg-[#12306b] px-3 py-2.5 text-[11px] font-bold uppercase tracking-wide text-white sm:px-4 sm:text-xs">
                    <span>🔔</span> {{ t('Latest Notices') }}
                </span>
                <div class="news min-w-0 flex-1 overflow-hidden border-l-4 border-[#e8b949]">
                    <div v-if="notices.length" class="run flex h-full w-max items-center" :style="{ animationDuration: `${Math.max(20, notices.length * 9)}s` }">
                        <template v-for="copy in 2" :key="copy">
                            <span v-for="n in notices" :key="`${copy}-${n.id}`" class="whitespace-nowrap pr-12 text-sm text-slate-700 dark:text-slate-200" :aria-hidden="copy === 2 || undefined">
                                <b v-if="n.date" class="mr-2 text-[#12306b] dark:text-[#9dbbf5]">{{ new Date(n.date).toLocaleDateString(locale(), { day: '2-digit', month: 'short', year: 'numeric' }) }}</b>{{ n.title }}
                            </span>
                        </template>
                    </div>
                    <p v-else class="px-3 py-2.5 text-sm text-slate-500">{{ t('No notice has been published yet.') }}</p>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.run { animation: run linear infinite; }
.news:hover .run { animation-play-state: paused; }
@keyframes run { to { transform: translateX(-50%); } }
@media (prefers-reduced-motion: reduce) { .run { animation: none; } .news { overflow-x: auto; } }
.drop-enter-active, .drop-leave-active { transition: opacity .15s ease, transform .15s ease; }
.drop-enter-from, .drop-leave-to { opacity: 0; transform: translateY(6px); }
@media (prefers-reduced-motion: reduce) {
    }
</style>
