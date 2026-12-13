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
const logoBroken = ref(false)   // a missing file shows the initial, never the picture's alt text
const user = computed(() => page.props.auth?.user)
const isStaff = computed(() => !!user.value?.role && user.value.role !== 'user')

const facts = computed(() => [
    ['EIIN', school.value.eiin],
    ['Institution Code', school.value.institution_code],
    ['Estd', school.value.established_year],
].filter(([, value]) => value))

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

const quiet = 'whitespace-nowrap font-medium text-white/80 transition hover:text-[#F5B82E]'
</script>

<template>
    <div class="contents">
        <!-- TOP STRIP: notices, school numbers, online apply, sign in, light/dark -->
        <div class="relative z-[60] bg-[#08254a] text-xs text-white dark:border-b dark:border-slate-800 dark:bg-slate-950">
            <div class="mx-auto flex max-w-[1320px] flex-wrap items-center gap-x-4 px-3 sm:px-6 lg:h-10 lg:flex-nowrap lg:items-stretch lg:gap-6 lg:px-8">
                <div class="flex h-9 w-full min-w-0 items-center gap-3 border-b border-white/10 lg:h-auto lg:w-auto lg:flex-1 lg:border-0" @mouseenter="paused = true" @mouseleave="paused = false">
                    <span class="flex shrink-0 items-center gap-1.5 text-[11px] font-bold uppercase tracking-[0.12em] text-[#F5B82E]">
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 11-6 0" /></svg>
                        Latest Notice
                    </span>
                    <span class="h-3.5 w-px shrink-0 bg-white/25" />
                    <div class="relative h-5 min-w-0 flex-1 overflow-hidden" aria-live="off">
                        <Transition name="ticker">
                            <p v-if="notice" :key="notice.id" class="absolute inset-0 truncate leading-5" :title="notice.title">
                                {{ notice.title }}<span v-if="notice.date" class="ml-2 text-white/50">{{ notice.date }}</span>
                            </p>
                            <p v-else class="absolute inset-0 truncate leading-5 text-white/60">No notice has been published yet.</p>
                        </Transition>
                    </div>
                </div>

                <dl v-if="facts.length" class="flex flex-wrap items-center gap-x-3 py-1.5 lg:flex-nowrap lg:divide-x lg:divide-white/20 lg:py-0">
                    <div v-for="[label, value] in facts" :key="label" class="flex items-center gap-1 whitespace-nowrap lg:pl-3 lg:first:pl-0">
                        <dt class="text-white/55">{{ label }}:</dt><dd class="font-semibold">{{ value }}</dd>
                    </div>
                </dl>

                <div class="flex min-w-[15rem] flex-1 items-center gap-3 py-1.5 sm:gap-4 lg:min-w-0 lg:flex-none lg:py-0">
                    <Link href="/admission" class="inline-flex h-7 items-center whitespace-nowrap rounded bg-[#F5B82E] px-3.5 font-bold text-[#08254a] transition hover:bg-[#ffcb52] lg:h-auto lg:self-stretch lg:rounded-none lg:px-5">Online Apply</Link>
                    <span class="ml-auto flex items-center gap-3 lg:ml-0">
                        <template v-if="user && isStaff">
                            <Link :href="route('dashboard')" :class="quiet">Dashboard</Link>
                            <button type="button" :class="quiet" @click="logout">Logout</button>
                        </template>
                        <span v-else-if="user" class="relative" data-menu>
                            <button type="button" :class="quiet" :aria-expanded="open === 'user'" @click="open = open === 'user' ? null : 'user'">{{ user.name }} ▾</button>
                            <span v-if="open === 'user'" class="absolute right-0 top-full mt-2 block w-48 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                                <Link :href="route('profile.edit')" class="block px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">Profile</Link>
                                <button type="button" class="block w-full px-4 py-2 text-left text-sm text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-900/20" @click="logout">Logout</button>
                            </span>
                        </span>
                        <template v-else>
                            <Link :href="route('login')" :class="quiet">Login</Link>
                            <span class="h-3.5 w-px bg-white/25" />
                            <Link :href="route('register')" :class="quiet">Register</Link>
                        </template>
                        <button type="button" class="flex h-7 w-7 items-center justify-center rounded-full text-white/80 transition hover:bg-white/10 hover:text-[#F5B82E]" :aria-label="theme === 'dark' ? 'Use light mode' : 'Use dark mode'" :title="theme === 'dark' ? 'Light mode' : 'Dark mode'" @click="toggleTheme">
                            <svg v-if="theme === 'dark'" class="h-3.5 w-3.5" fill="currentColor" viewBox="0 0 24 24"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z" /></svg>
                            <svg v-else class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4" /><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" /></svg>
                        </button>
                    </span>
                </div>
            </div>
        </div>

        <!-- THE SCHOOL: crest and name in the middle -->
        <div class="border-b border-slate-200 bg-gradient-to-b from-white to-[#F4F9FF] dark:border-slate-800 dark:from-slate-900 dark:to-slate-900">
            <Link href="/" class="mx-auto flex max-w-[1320px] flex-col items-center px-4 py-3 text-center sm:py-4 lg:px-8" @click="closeAll">
                <img v-if="schoolLogo && !logoBroken" :src="schoolLogo" alt="" class="h-16 w-16 object-contain sm:h-20 sm:w-20 lg:h-24 lg:w-24" @error="logoBroken = true">
                <span v-else class="flex h-16 w-16 items-center justify-center rounded-full bg-gradient-to-br from-[#0055B6] to-[#0B376B] font-serif text-3xl font-bold text-white sm:h-20 sm:w-20 sm:text-4xl">{{ schoolName.charAt(0) }}</span>
                <span class="mt-2 text-balance font-serif text-2xl font-bold uppercase leading-tight tracking-wide text-[#0B376B] dark:text-white sm:text-3xl lg:text-4xl">{{ schoolName }}</span>
                <span v-if="school.motto" class="mt-1.5 flex max-w-3xl items-center gap-3 text-xs italic text-slate-600 dark:text-slate-400 sm:text-sm">
                    <span class="hidden h-px w-10 shrink-0 bg-[#F5B82E] sm:block" />
                    <span class="text-balance">{{ school.motto }}</span>
                    <span class="hidden h-px w-10 shrink-0 bg-[#F5B82E] sm:block" />
                </span>
            </Link>
        </div>

        <!-- MENU BAR: stays on top while the page scrolls -->
        <header class="sticky top-0 z-50 border-b-[3px] border-[#F5B82E] bg-[#0B376B] shadow-md dark:bg-slate-800">
            <!-- laptops and larger -->
            <nav class="hidden lg:block" aria-label="Main">
                    <ul class="mx-auto flex h-12 max-w-[1320px] items-stretch justify-center px-2">
                        <li v-for="(m, i) in menu" :key="m.label" class="relative flex" data-menu @mouseenter="open = m.items ? m.label : null" @mouseleave="open = null" @focusout="onFocusOut">
                            <Link v-if="!m.items" :href="m.href" class="relative flex items-center px-2.5 xl:px-3.5 text-sm after:absolute after:inset-x-2.5 after:bottom-0 after:h-[3px] after:rounded-t-full font-semibold transition" :class="page.url.split('?')[0] === m.href ? 'after:bg-[#F5B82E] bg-white/10 text-white' : 'text-white/90 hover:bg-white/10 hover:text-white'">{{ m.label }}</Link>
                            <template v-else>
                                <button type="button" class="relative flex items-center gap-1 px-2.5 xl:px-3.5 text-sm after:absolute after:inset-x-2.5 after:bottom-0 after:h-[3px] after:rounded-t-full font-semibold transition" :class="open === m.label ? 'after:bg-[#F5B82E] bg-white/10 text-white' : 'text-white/90 hover:bg-white/10 hover:text-white'" :aria-expanded="open === m.label" @click="open = m.label">
                                    {{ m.label }}
                                    <svg class="h-3 w-3 opacity-60 transition" :class="open === m.label && 'rotate-180'" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6" /></svg>
                                </button>
                                <Transition name="drop">
                                    <div v-if="open === m.label" class="absolute top-full z-50 rounded-b-lg border border-t-[3px] border-slate-200 border-t-[#F5B82E] bg-white p-2 shadow-2xl shadow-slate-900/20 dark:border-slate-700 dark:border-t-[#F5B82E] dark:bg-slate-900" :class="[m.items.length > 7 ? 'grid w-[30rem] grid-cols-2 gap-x-2' : 'w-72', i >= menu.length / 2 ? 'right-0' : 'left-0']">
                                        <component :is="item.href ? Link : 'button'" v-for="item in m.items" :key="item.label" :href="item.href" :type="item.href ? undefined : 'button'" class="group flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-slate-700 transition hover:bg-[#EBF4FF] hover:text-[#0055B6] dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-[#93C5FD]" @click="open = null">
                                            <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-slate-300 transition group-hover:bg-[#F5B82E] dark:bg-slate-600" />{{ item.label }}
                                        </component>
                                    </div>
                                </Transition>
                            </template>
                        </li>
                    </ul>
            </nav>

            <!-- phones and tablets -->
            <button type="button" class="flex h-11 w-full items-center justify-between px-4 text-sm font-semibold uppercase tracking-wider text-white sm:px-6 lg:hidden" :aria-expanded="mobile" @click="mobile = !mobile">
                Menu
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path :d="mobile ? 'M6 18L18 6M6 6l12 12' : 'M4 6h16M4 12h16M4 18h16'" /></svg>
            </button>

            <!-- phone and tablet menu -->
            <nav v-if="mobile" class="max-h-[calc(100dvh-3.5rem)] overflow-y-auto bg-white px-3 py-2 dark:bg-slate-900 sm:px-6 lg:hidden">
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
