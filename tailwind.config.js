import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

// Theme tokens are CSS variables set by the active theme's theme.json,
// so themes can restyle the site without a build step.
const token = (name) => `rgb(var(--og-${name}) / <alpha-value>)`;

/** @type {import('tailwindcss').Config} */
export default {
    // Same switch as the Filament admin (localStorage "filament:theme:mode"),
    // so light/dark is shared between site and admin.
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './themes/**/*.blade.php',
    ],

    // Core views use the type scale below, but themes and plugins built against earlier releases may use Tailwind's sizes.
    safelist: ['text-sm', 'text-lg', 'text-xl', 'text-2xl'],

    theme: {
        extend: {
            fontFamily: {
                sans: ['var(--og-font-sans)', ...defaultTheme.fontFamily.sans],
            },
            // Scale ≈ 1.25 from a 16px base.
            fontSize: {
                micro: ['0.75rem', { lineHeight: '1rem' }],
                caption: ['0.875rem', { lineHeight: '1.25rem' }],
                body: ['1rem', { lineHeight: '1.6rem' }],
                title: ['1.25rem', { lineHeight: '1.75rem', letterSpacing: '-0.01em' }],
                heading: ['2rem', { lineHeight: '2.375rem', letterSpacing: '-0.02em' }],
                // 40px on phones, growing with the window to 52px at 1440px.
                display: ['clamp(2.5rem, 1.9rem + 1.5vw, 3.25rem)', { lineHeight: '1.1', letterSpacing: '-0.025em' }],
            },
            colors: {
                canvas: token('canvas'),
                surface: token('surface'),
                ink: token('ink'),
                muted: token('muted'),
                line: token('line'),
                field: token('field'),
                mark: token('mark'),
                'on-mark': token('on-mark'),
                primary: token('primary'),
                'on-primary': token('on-primary'),
                danger: token('danger'),
                'on-danger': token('on-danger'),
                // Carries its own alpha (resources/css/tokens.css).
                scrim: 'rgb(var(--og-scrim))',
            },
            borderRadius: {
                og: 'var(--og-radius)',
                // Menu items, checkboxes, thumbnails: follows the theme down to square, never rounder than 4px.
                'og-sm': 'min(calc(var(--og-radius) * 0.5), 4px)',
            },
            boxShadow: {
                'og-pop': 'var(--og-shadow-pop)',
                'og-dialog': 'var(--og-shadow-dialog)',
            },
        },
    },

    plugins: [forms],
};
