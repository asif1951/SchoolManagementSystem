import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/**
 * One accent for the whole system: a deep violet. Every decorative hue (blue, indigo, purple, sky …) is mapped to it,
 * so the older pages that were written with those names take the same colour without being edited one by one.
 * Status colours stay what they mean: green = done, amber = attention, red = problem.
 */
// The values live in app.css as variables: the admin panel and the public website each have their own set.
const brand = Object.fromEntries(
    [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950].map((shade) => [shade, `rgb(var(--brand-${shade}) / <alpha-value>)`]),
);

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            screens: {
                xs: '375px',
                ...defaultTheme.screens,
            },
            colors: {
                brand,
                blue: brand,
                indigo: brand,
                violet: brand,
                purple: brand,
                fuchsia: brand,
                sky: brand,
                cyan: brand,
            },
        },
    },

    plugins: [forms],
};
