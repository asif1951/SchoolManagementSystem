<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import { ref, computed } from 'vue'
import { useTheme } from '@/composables/useTheme'

defineProps({
    canResetPassword: { type: Boolean },
    status:           { type: String },
})

const page = usePage()
const { theme, toggleTheme, initTheme } = useTheme()
initTheme()

const school = computed(() => page.props.school ?? {})
const hero   = computed(() => page.props.hero ?? {})

const storageUrl = (path) => {
    if (!path) return null
    if (path.startsWith('http')) return path
    return `/storage/${path.replace(/^\/+/, '')}`
}

const logoUrl     = computed(() => storageUrl(school.value?.logo))
const heroUrl     = computed(() => storageUrl(hero.value?.image))
const schoolName  = computed(() => school.value?.name || 'School Management')
const schoolMotto = computed(() => school.value?.motto || 'Knowledge • Character • Future')

const features = [
    { t: 'Students & Attendance', d: 'Admission, roll, daily attendance and leave' },
    { t: 'Exams & Results',       d: 'Marks, GPA, marksheets and published results' },
    { t: 'Fees & Accounts',       d: 'Collection, receipts, dues and ledgers' },
]

const form = useForm({ email: '', password: '', remember: false })
const showPassword = ref(false)

const submit = () => {
    form.post(route('login'), { onFinish: () => form.reset('password') })
}
</script>

<template>
    <Head :title="`Log in — ${schoolName}`" />

    <div class="login-page relative flex min-h-screen w-full items-center justify-center overflow-hidden bg-slate-100 p-0 sm:p-6 dark:bg-[#0B1220]">

        <!-- soft background (pure CSS: nothing to download) -->
        <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(60%_50%_at_15%_10%,rgba(24,131,219,0.18),transparent),radial-gradient(50%_45%_at_90%_95%,rgba(11,79,158,0.16),transparent)] dark:bg-[radial-gradient(60%_50%_at_15%_10%,rgba(30,58,138,0.45),transparent),radial-gradient(50%_45%_at_90%_95%,rgba(24,131,219,0.18),transparent)]"></div>

        <!-- theme toggle -->
        <button
            type="button"
            @click="toggleTheme"
            :aria-label="theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
            class="absolute right-4 top-4 z-30 flex h-10 w-10 items-center justify-center rounded-full bg-white/90 text-slate-600 shadow-md ring-1 ring-slate-200 transition hover:text-[#0B4F9E] dark:bg-[#0F1E38] dark:text-slate-300 dark:ring-[#1E3A8A]/50 dark:hover:text-[#60A5FA]"
        >
            <svg v-if="theme === 'dark'" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2m0 14v2m9-9h-2M5 12H3m15.36 6.36l-1.42-1.42M7.05 7.05L5.64 5.64m12.72 0l-1.42 1.42M7.05 16.95l-1.41 1.41M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
            <svg v-else class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20.35 15.35A9 9 0 118.65 3.65 7 7 0 0020.35 15.35z"/></svg>
        </button>

        <div class="card-enter relative z-20 grid min-h-screen w-full grid-cols-1 overflow-hidden bg-white shadow-[0_30px_80px_-25px_rgba(11,79,158,0.45)] sm:min-h-0 sm:max-w-[460px] sm:rounded-3xl lg:max-w-[1080px] lg:grid-cols-[1.05fr_1fr] dark:bg-[#0F1E38] dark:shadow-[0_30px_80px_-25px_rgba(0,0,0,0.85)] dark:ring-1 dark:ring-[#1E3A8A]/40">

            <!-- BRAND PANEL (desktop) -->
            <aside class="relative hidden flex-col justify-between overflow-hidden bg-gradient-to-br from-[#0B4F9E] via-[#1565C0] to-[#1883DB] p-10 text-white lg:flex xl:p-12 dark:from-[#0B1B3A] dark:via-[#0F2A5C] dark:to-[#1E3A8A]">
                <img v-if="heroUrl" :src="heroUrl" alt="" decoding="async" fetchpriority="low" class="absolute inset-0 h-full w-full object-cover opacity-15 mix-blend-luminosity" />
                <div class="pointer-events-none absolute -right-24 -top-24 h-72 w-72 rounded-full border border-white/15"></div>
                <div class="pointer-events-none absolute -bottom-32 -left-24 h-80 w-80 rounded-full border border-white/10"></div>
                <div class="pointer-events-none absolute inset-0 opacity-[0.07] [background-image:radial-gradient(#fff_1.2px,transparent_1.2px)] [background-size:18px_18px]"></div>

                <div class="relative flex items-center gap-4">
                    <div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-white shadow-lg ring-4 ring-white/25">
                        <img v-if="logoUrl" :src="logoUrl" :alt="schoolName" class="h-full w-full object-contain p-1.5" />
                        <svg v-else class="h-9 w-9 text-[#0B4F9E]" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2L2 7v2h1v11h18V9h1V7L12 2zm0 2.24L18.76 7H5.24L12 4.24zM5 9h14v9H5V9zm2 2v5h2v-3h2v3h2v-5H7z"/></svg>
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-lg font-extrabold uppercase leading-tight tracking-tight">{{ schoolName }}</p>
                        <p class="truncate text-xs font-medium text-white/75">{{ schoolMotto }}</p>
                    </div>
                </div>

                <div class="relative">
                    <h1 class="text-3xl font-black leading-tight tracking-tight xl:text-4xl">
                        Welcome back to your<br />school portal
                    </h1>
                    <p class="mt-3 max-w-sm text-sm text-white/80">One secure place for students, teachers, accounts and the whole school office.</p>

                    <ul class="mt-8 space-y-4">
                        <li v-for="f in features" :key="f.t" class="flex items-start gap-3">
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-white/20 ring-1 ring-white/30">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </span>
                            <span class="text-sm"><b class="font-bold">{{ f.t }}</b><br /><span class="text-white/70">{{ f.d }}</span></span>
                        </li>
                    </ul>
                </div>

                <p class="relative text-xs text-white/60">© {{ new Date().getFullYear() }} {{ schoolName }} · Powered by SoftNiiq</p>
            </aside>

            <!-- FORM PANEL -->
            <main class="flex items-center justify-center px-6 py-10 sm:px-10 lg:px-12 xl:px-14">
                <div class="w-full max-w-[400px]">

                    <!-- compact brand (mobile / tablet) -->
                    <div class="mb-7 flex flex-col items-center text-center lg:hidden">
                        <div class="flex h-20 w-20 items-center justify-center overflow-hidden rounded-2xl bg-white shadow-lg ring-1 ring-slate-200 dark:ring-[#1E3A8A]/50">
                            <img v-if="logoUrl" :src="logoUrl" :alt="schoolName" class="h-full w-full object-contain p-2" />
                            <svg v-else class="h-10 w-10 text-[#0B4F9E]" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2L2 7v2h1v11h18V9h1V7L12 2zm0 2.24L18.76 7H5.24L12 4.24zM5 9h14v9H5V9zm2 2v5h2v-3h2v3h2v-5H7z"/></svg>
                        </div>
                        <p class="mt-3 text-lg font-extrabold uppercase leading-tight tracking-tight text-[#0B4F9E] dark:text-white">{{ schoolName }}</p>
                        <p class="mt-1 text-xs font-medium text-slate-500 dark:text-slate-400">{{ schoolMotto }}</p>
                    </div>

                    <h2 class="text-2xl font-black tracking-tight text-slate-900 xl:text-[28px] dark:text-white">Sign in</h2>
                    <p class="mt-1.5 text-sm text-slate-500 dark:text-slate-400">Use your email or 8-digit ID to continue.</p>

                    <div v-if="status" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm font-medium text-emerald-700 dark:border-emerald-800/40 dark:bg-emerald-900/20 dark:text-emerald-300">
                        {{ status }}
                    </div>

                    <form @submit.prevent="submit" class="mt-6 space-y-4" novalidate>
                        <div>
                            <label for="email" class="mb-1.5 block text-[13px] font-semibold text-slate-700 dark:text-slate-200">Email or ID</label>
                            <div class="relative">
                                <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                </span>
                                <input id="email" v-model="form.email" type="text" required autofocus autocomplete="username" placeholder="you@school.com or 26100001"
                                    :class="form.errors.email ? 'border-red-400 dark:border-red-500/70' : 'border-slate-200 dark:border-[#1E3A8A]/50'"
                                    class="w-full rounded-xl border bg-slate-50 py-3 pl-11 pr-4 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-[#0B4F9E] focus:bg-white focus:ring-4 focus:ring-[#0B4F9E]/10 dark:bg-[#0B1220] dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-[#60A5FA] dark:focus:ring-[#60A5FA]/10" />
                            </div>
                            <p v-if="form.errors.email" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ form.errors.email }}</p>
                        </div>

                        <div>
                            <div class="mb-1.5 flex items-center justify-between">
                                <label for="password" class="text-[13px] font-semibold text-slate-700 dark:text-slate-200">Password</label>
                                <Link v-if="canResetPassword" :href="route('password.request')" class="text-xs font-semibold text-[#0B4F9E] hover:underline dark:text-[#60A5FA]">Forgot password?</Link>
                            </div>
                            <div class="relative">
                                <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 dark:text-slate-500">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                </span>
                                <input id="password" v-model="form.password" :type="showPassword ? 'text' : 'password'" required autocomplete="current-password" placeholder="Enter your password"
                                    :class="form.errors.password ? 'border-red-400 dark:border-red-500/70' : 'border-slate-200 dark:border-[#1E3A8A]/50'"
                                    class="w-full rounded-xl border bg-slate-50 py-3 pl-11 pr-11 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-[#0B4F9E] focus:bg-white focus:ring-4 focus:ring-[#0B4F9E]/10 dark:bg-[#0B1220] dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:border-[#60A5FA] dark:focus:ring-[#60A5FA]/10" />
                                <button type="button" @click="showPassword = !showPassword" :aria-label="showPassword ? 'Hide password' : 'Show password'" class="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 transition hover:text-slate-600 dark:text-slate-500 dark:hover:text-slate-300">
                                    <svg v-if="showPassword" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    <svg v-else class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.542-7a9.97 9.97 0 012.927-4.568M6.18 6.18A9.97 9.97 0 0112 5c4.478 0 8.268 2.943 9.542 7a9.97 9.97 0 01-4.293 5.068M15 12a3 3 0 11-6 0 3 3 0 016 0zM3 3l18 18"/></svg>
                                </button>
                            </div>
                            <p v-if="form.errors.password" class="mt-1.5 text-xs font-medium text-red-600 dark:text-red-400">{{ form.errors.password }}</p>
                        </div>

                        <label class="flex cursor-pointer select-none items-center gap-2">
                            <input type="checkbox" v-model="form.remember" class="h-4 w-4 cursor-pointer rounded border-slate-300 bg-white text-[#0B4F9E] focus:ring-[#0B4F9E] focus:ring-offset-0 dark:border-slate-600 dark:bg-[#0B1220] dark:text-[#60A5FA]" />
                            <span class="text-[13px] font-medium text-slate-600 dark:text-slate-300">Keep me signed in</span>
                        </label>

                        <button type="submit" :disabled="form.processing"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-[#0B4F9E] to-[#1565C0] px-5 py-3.5 text-[15px] font-bold text-white shadow-lg shadow-[#0B4F9E]/25 transition hover:brightness-110 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-60 dark:from-[#1565C0] dark:to-[#1883DB] dark:shadow-[#1565C0]/30">
                            <svg v-if="form.processing" class="h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>
                            {{ form.processing ? 'Signing in…' : 'Sign in' }}
                        </button>

                        <Link v-if="route().has('register')" :href="route('register')"
                            class="inline-flex w-full items-center justify-center rounded-xl border border-slate-200 px-5 py-3 text-sm font-bold text-[#0B4F9E] transition hover:border-[#0B4F9E]/40 hover:bg-[#0B4F9E]/5 dark:border-[#1E3A8A]/60 dark:text-[#60A5FA] dark:hover:bg-[#60A5FA]/10">
                            Create new account
                        </Link>
                    </form>

                    <div class="mt-6 flex items-center justify-between text-xs">
                        <Link :href="route('home')" class="inline-flex items-center gap-1.5 font-semibold text-slate-500 transition hover:text-[#0B4F9E] dark:text-slate-400 dark:hover:text-[#60A5FA]">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                            Back to website
                        </Link>
                        <span class="inline-flex items-center gap-1 text-slate-400 dark:text-slate-500">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.6-4A12 12 0 0112 2.9 12 12 0 013.4 6 12 12 0 003 9c0 5.6 3.8 10.3 9 11.6 5.2-1.3 9-6 9-11.6 0-1-.1-2-.4-3z"/></svg>
                            Secure sign in
                        </span>
                    </div>

                    <p class="mt-6 text-center text-[11px] text-slate-400 lg:hidden dark:text-slate-500">Powered by SoftNiiq</p>
                </div>
            </main>
        </div>
    </div>
</template>

<style scoped>
:global(.dark) .login-page { color-scheme: dark; }

.login-page input:-webkit-autofill,
.login-page input:-webkit-autofill:hover,
.login-page input:-webkit-autofill:focus {
    -webkit-text-fill-color: #334155;
    transition: background-color 9999s ease-in-out 0s;
}
:global(.dark) .login-page input:-webkit-autofill,
:global(.dark) .login-page input:-webkit-autofill:hover,
:global(.dark) .login-page input:-webkit-autofill:focus {
    -webkit-text-fill-color: #f1f5f9;
    caret-color: #f1f5f9;
    -webkit-box-shadow: 0 0 0 1000px #0B1220 inset;
    box-shadow: 0 0 0 1000px #0B1220 inset;
}

.card-enter { animation: cardIn 0.45s cubic-bezier(0.22, 1, 0.36, 1) both; }
@keyframes cardIn {
    from { opacity: 0; transform: translateY(14px); }
    to   { opacity: 1; transform: translateY(0); }
}
@media (prefers-reduced-motion: reduce) { .card-enter { animation: none; } }
</style>
