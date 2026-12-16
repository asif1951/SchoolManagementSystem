import { ref, watch } from 'vue'

// ============================================================
// GLOBAL STATE — sob component e shared
// ============================================================
const theme = ref('light')     // 'light' | 'dark'
const isInitialized = ref(false)

// ============================================================
// APPLY THEME TO <html> element
// ============================================================
const applyTheme = (newTheme) => {
    if (typeof document === 'undefined') return

    const root = document.documentElement

    // transitions are for hover: left on, every card and button fades to the new colours at its own speed
    const still = document.createElement('style')
    still.textContent = '*,*::before,*::after{transition:none!important}'
    document.head.appendChild(still)

    if (newTheme === 'dark') {
        root.classList.add('dark')
        root.style.colorScheme = 'dark'
    } else {
        root.classList.remove('dark')
        root.style.colorScheme = 'light'
    }

    // the new colours must be computed while transitions are still off
    window.getComputedStyle(still).opacity
    void document.body?.offsetHeight
    setTimeout(() => still.remove(), 60)

    theme.value = newTheme
}

// ============================================================
// INIT — read from localStorage or system preference
// ============================================================
const initTheme = () => {
    if (isInitialized.value) return
    if (typeof window === 'undefined') return

    const stored = localStorage.getItem('theme')

    let initial = 'light'

    if (stored === 'dark' || stored === 'light') {
        initial = stored
    } else if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
        initial = 'dark'
    }

    applyTheme(initial)
    isInitialized.value = true
}

// ============================================================
// TOGGLE
// ============================================================
const toggleTheme = () => {
    const next = theme.value === 'dark' ? 'light' : 'dark'
    applyTheme(next)

    if (typeof window !== 'undefined') {
        localStorage.setItem('theme', next)
    }
}

// ============================================================
// SET SPECIFIC THEME
// ============================================================
const setTheme = (newTheme) => {
    applyTheme(newTheme)
    if (typeof window !== 'undefined') {
        localStorage.setItem('theme', newTheme)
    }
}

// ============================================================
// WATCH — persist any change
// ============================================================
watch(theme, (val) => {
    if (typeof window !== 'undefined') {
        localStorage.setItem('theme', val)
    }
})

// ============================================================
// EXPORT
// ============================================================
export function useTheme() {
    return {
        theme,
        isDark: () => theme.value === 'dark',
        initTheme,
        toggleTheme,
        setTheme,
    }
}