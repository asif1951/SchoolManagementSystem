<script setup>
import { Link, usePage, router } from '@inertiajs/vue3'
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useTheme } from '@/composables/useTheme'
import menu from './publicMenu'

const page = usePage()
const { theme, toggleTheme, initTheme } = useTheme()

const school = computed(() => page.props.school ?? {})
const schoolName = computed(() => school.value.name ?? 'School Management')
const schoolLogo = computed(() => (school.value.logo ? `/storage/${school.value.logo}` : null))
const logoBroken = ref(false)
// one phone number and one email beside the name
const contacts = computed(() => [
    { label: 'Call Us', value: school.value.phone, href: `tel:${String(school.value.phone ?? '').replace(/\s+/g, '')}`, icon: 'M3 5a2 2 0 012-2h3.3a1 1 0 011 .7l1.5 4.5a1 1 0 01-.5 1.2l-2.3 1.1a11 11 0 005.5 5.5l1.1-2.3a1 1 0 011.2-.5l4.5 1.5a1 1 0 01.7 1V19a2 2 0 01-2 2h-1C9.7 21 3 14.3 3 6V5z' },
    { label: 'Email Us', value: school.value.email, href: `mailto:${school.value.email}`, icon: 'M3 8l9 6 9-6M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z' },
].filter((c) => c.value))
const user = computed(() => page.props.auth?.user)
const isStaff = computed(() => !!user.value?.role && user.value.role !== 'user')

const facts = computed(() => [
    ['EIIN', school.value.eiin],
    ['Institution Code', school.value.institution_code],
    ['Estd', school.value.established_year],
])

// ---- latest notices, one after another -------------------------------------------------------------
const notices = computed(() => page.props.latestNotices ?? [])
const at = ref(0)
const paused = ref(false)
const notice = computed(() => notices.value[at.value % (notices.value.length || 1)])
let timer = null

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
    document.addEventListener('click', onClickOutside)
    document.addEventListener('keydown', onKey)
    timer = setInterval(() => { if (!paused.value && notices.value.length > 1) at.value = (at.value + 1) % notices.value.length }, 4000)
})
onBeforeUnmount(() => {
    document.removeEventListener('click', onClickOutside)
    document.removeEventListener('keydown', onKey)
    clearInterval(timer)
})

const quiet = 'whitespace-nowrap font-semibold text-white/85 transition hover:text-[#F5B82E]'
</script>

<template>
    <div class="contents">
        <!-- TOP STRIP: notices, school numbers, online apply -->
        <div class="relative z-[60] bg-[#082a52] text-white dark:bg-slate-950 dark:border-b dark:border-slate-800">
            <div class="mx-auto flex max-w-[1320px] flex-col gap-x-6 gap-y-1 px-3 py-1.5 text-xs sm:px-6 sm:text-[13px] lg:flex-row lg:items-center lg:px-8">
                <div class="flex min-w-0 flex-1 items-center gap-3" @mouseenter="paused = true" @mouseleave="paused = false">
                    <span class="shrink-0 rounded bg-[#F5B82E] px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-[#082a52]">Notice</span>
                    <div class="relative h-5 min-w-0 flex-1 overflow-hidden" aria-live="off">
                        <Transition name="ticker">
                            <p v-if="notice" :key="notice.id" class="absolute inset-0 truncate leading-5" :title="notice.title">
                                <span v-if="notice.date" class="mr-2 text-white/60">{{ notice.date }}</span>{{ notice.title }}
                            </p>
                            <p v-else class="absolute inset-0 truncate leading-5 text-white/60">No notice has been published yet.</p>
                        </Transition>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 lg:justify-end">
                    <span v-for="[label, value] in facts" :key="label" class="whitespace-nowrap text-white/65">{{ label }}: <b class="font-semibold text-white">{{ value || '—' }}</b></span>
                    <Link href="/admission" class="whitespace-nowrap rounded-full bg-[#F5B82E] px-3 py-1 font-bold text-[#082a52] transition hover:brightness-110">Online Apply</Link>
                    <span class="ml-auto flex items-center gap-3 lg:ml-0 lg:border-l lg:border-white/20 lg:pl-4">
                        <template v-if="user && isStaff">
                            <Link :href="route('dashboard')" :class="quiet">Dashboard</Link>
                            <button type="button" :class="quiet" @click="logout">Logout</button>
                        </template>
                        <span v-else-if="user" class="relative" data-menu>
                            <button type="button" :class="quiet" :aria-expanded="open === 'user'" @click="open = open === 'user' ? null : 'user'">{{ user.name }} ▾</button>
                            <span v-if="open === 'user'" class="absolute right-0 top-full mt-2 block w-48 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                                <Link :href="route('profile.edit')" class="block px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">Profile</Link>
                                <button type="button" class="block w-full px-4 py-2 text-left text-sm text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-900/20" @click="logout">Logout</button>
                            </span>
                        </span>
                        <template v-else>
                            <Link :href="route('login')" :class="quiet">Login</Link>
                            <Link :href="route('register')" :class="quiet">Register</Link>
                        </template>
                        <button type="button" class="flex h-6 w-6 items-center justify-center rounded-full border border-white/30 text-[#F5B82E] transition hover:bg-white/10 dark:text-indigo-200" :aria-label="theme === 'dark' ? 'Use light mode' : 'Use dark mode'" :title="theme === 'dark' ? 'Light mode' : 'Dark mode'" @click="toggleTheme">
                            <svg v-if="theme === 'dark'" class="h-3 w-3" fill="currentColor" viewBox="0 0 24 24"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z" /></svg>
                            <svg v-else class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4" /><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" /></svg>
                        </button>
                    </span>
                </div>
            </div>
        </div>

        <!-- SCHOOL NAME ROW (on a phone it carries the menu and stays on top) -->
        <header class="sticky top-0 z-50 border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900 lg:static lg:z-[60]">
            <div class="mx-auto flex min-h-[3.75rem] max-w-[1320px] items-center justify-between gap-3 px-3 py-1.5 sm:px-6 lg:min-h-[4.75rem] lg:px-8">
                <Link href="/" class="flex min-w-0 items-center gap-3" @click="closeAll">
                    <img v-if="schoolLogo && !logoBroken" :src="schoolLogo" alt="" class="h-11 w-11 shrink-0 object-contain sm:h-12 sm:w-12 lg:h-14 lg:w-14" @error="logoBroken = true">
                    <span v-else class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-[#0055B6] text-xl font-bold text-white sm:h-12 sm:w-12 lg:h-14 lg:w-14">{{ schoolName.charAt(0) }}</span>
                    <span class="min-w-0">
                        <span class="block text-base font-extrabold leading-tight text-[#0B376B] dark:text-white sm:text-xl lg:text-2xl">{{ schoolName }}</span>
                        <span v-if="school.name_bn" lang="bn" class="block text-[13px] font-semibold leading-snug text-slate-700 dark:text-slate-300 sm:text-sm lg:text-[15px]">{{ school.name_bn }}</span>
                        <span v-else-if="school.motto" class="block text-[11px] leading-snug text-slate-500 dark:text-slate-400 sm:text-[13px]">{{ school.motto }}</span>
                    </span>
                </Link>

                <div class="flex shrink-0 items-center gap-2">
                    <div class="hidden items-center gap-8 lg:flex">
                        <a v-for="c in contacts" :key="c.label" :href="c.href" class="group flex items-center gap-2.5" :aria-label="`${c.label}: ${c.value}`">
                            <span class="flex h-9 w-9 items-center justify-center rounded-full border-2 border-[#F5B82E] text-[#0055B6] transition group-hover:bg-[#0055B6] group-hover:text-white dark:text-[#93C5FD]">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path :d="c.icon" /></svg>
                            </span>
                            <span class="text-[15px] font-semibold text-[#0B376B] dark:text-white">{{ c.value }}</span>
                        </a>
                    </div>

                    <button type="button" class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 text-[#0055B6] dark:border-slate-700 dark:text-[#60A5FA] lg:hidden" :aria-expanded="mobile" aria-label="Menu" @click="mobile = !mobile">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path :d="mobile ? 'M6 18L18 6M6 6l12 12' : 'M4 6h16M4 12h16M4 18h16'" /></svg>
                    </button>
                </div>
            </div>

            <!-- phone and tablet menu -->
            <nav v-if="mobile" class="max-h-[calc(100dvh-4rem)] overflow-y-auto border-t border-slate-200 bg-white px-3 py-2 dark:border-slate-800 dark:bg-slate-900 sm:max-h-[calc(100dvh-5rem)] sm:px-6 lg:hidden">
                <template v-for="m in menu" :key="m.label">
                    <Link v-if="!m.items" :href="m.href" class="block rounded-lg px-3 py-2.5 text-sm font-semibold text-[#0B376B] hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800" @click="closeAll">{{ m.label }}</Link>
                    <div v-else>
                        <button type="button" class="flex w-full items-center justify-between rounded-lg px-3 py-2.5 text-sm font-semibold text-[#0B376B] hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800" :aria-expanded="section === m.label" @click="section = section === m.label ? null : m.label">
                            {{ m.label }}<span class="transition" :class="section === m.label && 'rotate-180'">▾</span>
                        </button>
                        <div v-if="section === m.label" class="mb-1 ml-3 grid grid-cols-1 border-l-2 border-[#F5B82E] pl-2 min-[420px]:grid-cols-2">
                            <component :is="item.href ? Link : 'button'" v-for="item in m.items" :key="item.label" :href="item.href" :type="item.href ? undefined : 'button'" class="rounded-md px-3 py-2 text-left text-sm text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800">{{ item.label }}</component>
                        </div>
                    </div>
                </template>
            </nav>
        </header>

        <div v-if="contacts.length" class="flex flex-wrap items-center justify-center gap-x-6 gap-y-1 border-b border-slate-200 bg-slate-50 px-3 py-1 text-[13px] dark:border-slate-800 dark:bg-slate-900 lg:hidden">
            <a v-for="c in contacts" :key="c.label" :href="c.href" class="flex min-w-0 items-center gap-2 font-semibold text-[#0B376B] dark:text-slate-200">
                <svg class="h-4 w-4 shrink-0 text-[#0055B6] dark:text-[#93C5FD]" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path :d="c.icon" /></svg>
                <span class="break-all">{{ c.value }}</span>
            </a>
        </div>

        <!-- MENU BAR (large screens): stays on top while the page scrolls -->
        <nav class="sticky top-0 z-50 hidden bg-[#0B376B] shadow-md dark:border-b dark:border-slate-800 dark:bg-slate-900 lg:block" aria-label="Main">
            <ul class="mx-auto flex max-w-[1320px] items-stretch justify-between px-4 xl:px-8">
                <li v-for="(m, i) in menu" :key="m.label" class="relative" data-menu @mouseenter="open = m.items ? m.label : null" @mouseleave="open = null" @focusout="onFocusOut">
                    <Link v-if="!m.items" :href="m.href" class="flex h-11 items-center border-b-[3px] px-2 text-sm font-semibold text-white transition hover:bg-white/10 xl:px-4 xl:text-[15px]" :class="page.url.split('?')[0] === m.href ? 'border-[#F5B82E]' : 'border-transparent'">{{ m.label }}</Link>
                    <template v-else>
                        <button type="button" class="flex h-11 items-center gap-1 border-b-[3px] px-2 text-sm font-semibold text-white transition hover:bg-white/10 xl:px-4 xl:text-[15px]" :class="open === m.label ? 'border-[#F5B82E] bg-white/10' : 'border-transparent'" :aria-expanded="open === m.label" @click="open = m.label">
                            {{ m.label }}
                            <svg class="h-3.5 w-3.5 opacity-70 transition" :class="open === m.label && 'rotate-180'" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6" /></svg>
                        </button>
                        <Transition name="drop">
                            <div v-if="open === m.label" class="absolute top-full z-50 rounded-b-xl border border-t-0 border-slate-200 bg-white p-2 shadow-2xl shadow-slate-900/20 dark:border-slate-700 dark:bg-slate-900" :class="[m.items.length > 7 ? 'grid w-[30rem] grid-cols-2 gap-x-2' : 'w-72', i > menu.length / 2 ? 'right-0' : 'left-0']">
                                <component :is="item.href ? Link : 'button'" v-for="item in m.items" :key="item.label" :href="item.href" :type="item.href ? undefined : 'button'" class="group flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-slate-700 transition hover:bg-[#EBF4FF] hover:text-[#0055B6] dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-[#93C5FD]" @click="open = null">
                                    <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-slate-300 transition group-hover:bg-[#F5B82E] dark:bg-slate-600" />{{ item.label }}
                                </component>
                            </div>
                        </Transition>
                    </template>
                </li>
            </ul>
        </nav>
    </div>
</template>

<style scoped>
.ticker-enter-active, .ticker-leave-active { transition: transform .45s ease, opacity .45s ease; }
.ticker-enter-from { transform: translateY(100%); opacity: 0; }
.ticker-leave-to { transform: translateY(-100%); opacity: 0; }
.drop-enter-active, .drop-leave-active { transition: opacity .15s ease, transform .15s ease; }
.drop-enter-from, .drop-leave-to { opacity: 0; transform: translateY(6px); }
@media (prefers-reduced-motion: reduce) {
    .ticker-enter-active, .ticker-leave-active, .drop-enter-active, .drop-leave-active { transition: none; }
}
</style>
