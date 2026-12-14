import '../css/app.css';
import './bootstrap';
import { installSearchableSelects } from './searchable-select';
import { shrinkPictures } from './lib/shrinkPictures';

// every dropdown in the system can be typed into (see searchable-select.js)
installSearchableSelects();
// photos are made small before they are uploaded, on every page
shrinkPictures();

// ============================================================
// ✅ EARLY THEME INIT — before Vue mounts
// Prevents flash of unstyled content (FOUC)
// ============================================================
(function initThemeEarly() {
    try {
        const stored = localStorage.getItem('theme');
        const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        const isDark = stored === 'dark' || (!stored && prefersDark);

        const root = document.documentElement;

        if (isDark) {
            root.classList.add('dark');
            root.style.colorScheme = 'dark';
        } else {
            root.classList.remove('dark');
            root.style.colorScheme = 'light';
        }
    } catch (e) {
        // Silently fail (e.g. localStorage disabled)
    }
})();

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, Fragment, h } from 'vue';
import Toaster from './Components/Toaster.vue';
import { listen } from './toast';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

createInertiaApp({
    title: (title) => title,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        listen(props.initialPage.props);

        return createApp({ render: () => h(Fragment, [h(App, props), h(Toaster)]) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
        delay: 300,          // a quick click shows no loading bar at all; only a slow one does
        showSpinner: false,
    },
});