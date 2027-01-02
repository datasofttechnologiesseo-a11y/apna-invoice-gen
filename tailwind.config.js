import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './config/invoice_templates.php',
    ],

    theme: {
        extend: {
            // Page widths grow on Full HD and larger screens instead of
            // leaving wide empty sides. Unchanged below about 1,600 px.
            maxWidth: {
                '6xl': 'clamp(72rem, 71vw, 86rem)',
                '7xl': 'clamp(80rem, 78vw, 96rem)',
            },
            // The smallest text anyone reads: 12px on a desktop (15px root),
            // 12.8px on a phone (16px root). Tailwind's 0.75rem gave 11.25px.
            fontSize: {
                xs: ['0.8rem', { lineHeight: '1.15rem' }],
            },
            // Softer corners across the site and the software.
            borderRadius: {
                md: '0.5rem',
                lg: '0.625rem',
                xl: '0.875rem',
            },
            fontFamily: {
                // Inter for every interface surface — drawn for screen UI at
                // small sizes, with tabular numerals so money columns align.
                sans: ['Inter', 'Inter Fallback', ...defaultTheme.fontFamily.sans],
                // Plus Jakarta Sans stays on headings so the brand keeps its voice.
                display: ['"Plus Jakarta Sans"', 'Inter', 'Inter Fallback', ...defaultTheme.fontFamily.sans],
                // Figures and codes (amounts, GSTIN, HSN, document numbers). They
                // used to be set in the computer's own monospace font, which is a
                // different face on Windows, Mac and Android and draws a slashed
                // zero. They are now Inter with fixed-width digits (see app.css),
                // so money looks the same everywhere and columns still line up.
                mono: ['Inter', 'Inter Fallback', ...defaultTheme.fontFamily.sans],
                // Real monospace, for the few places that show code or a token.
                code: defaultTheme.fontFamily.mono,
            },
            colors: {
                // Apna Invoice primary - deep teal. Same trust as navy, but
                // The stock grey 500 falls under 4.5 on a tinted page; the other shades stay.
                gray: { 500: '#5d6573' },
                brand: {
                    50:   '#eefbfc',
                    100:  '#d4f4f7',
                    200:  '#a9e8ef',
                    300:  '#70d5e1',
                    400:  '#34c5d5',
                    500:  '#1ea9b8',
                    600:  '#1892a0',
                    700:  '#167c88',
                    800:  '#13636c',
                    900:  '#114e55',
                    950:  '#0a2f33',
                },
                // Warm sand/amber accent - carries the India cue the saffron did.
                accent: {
                    50:   '#fffbeb',
                    100:  '#fef3c7',
                    200:  '#fde68a',
                    300:  '#fcd34d',
                    400:  '#fbbf24',
                    500:  '#f59e0b',
                    600:  '#d97706',
                    700:  '#b45309',
                    800:  '#92400e',
                    900:  '#78350f',
                    950:  '#451a03',
                },
                // Money / success. A truer green than emerald so "paid" never
                money: {
                    50:   '#f0fdf4',
                    100:  '#dcfce7',
                    200:  '#bbf7d0',
                    300:  '#86efac',
                    400:  '#4ade80',
                    500:  '#22c55e',
                    600:  '#16a34a',
                    700:  '#15803d',
                    800:  '#166534',
                    900:  '#14532d',
                },
                // Danger / overdue / destructive. A state colour, never decorative -
                // if something is this colour it means money is late or an action
                // cannot be undone.
                danger: {
                    50:  '#fef2f2',
                    100: '#fee2e2',
                    200: '#fecaca',
                    300: '#fca5a5',
                    400: '#f87171',
                    500: '#ef4444',
                    600: '#dc2626',
                    700: '#b91c1c',
                    800: '#991b1b',
                    900: '#7f1d1d',
                },
            },
            boxShadow: {
                brand: '0 10px 25px -5px rgba(15, 118, 110, 0.30), 0 8px 10px -6px rgba(15, 118, 110, 0.18)',
                glow: '0 0 0 4px rgba(180, 83, 9, 0.22)',
                card: '0 1px 2px 0 rgba(0,0,0,0.04), 0 4px 20px -4px rgba(19, 78, 74, 0.10)',
            },
            backgroundImage: {
                'hero-mesh': 'radial-gradient(at 85% 0%, rgba(24, 146, 160, 0.20) 0, transparent 50%), radial-gradient(at 0% 100%, rgba(24, 146, 160, 0.10) 0, transparent 45%)',
                'grid-soft': 'linear-gradient(to right, rgba(19,78,74,0.07) 1px, transparent 1px), linear-gradient(to bottom, rgba(19,78,74,0.07) 1px, transparent 1px)',
            },
            backgroundSize: {
                'grid-soft': '44px 44px',
            },
            keyframes: {
                float: {
                    '0%, 100%': { transform: 'translateY(0)' },
                    '50%': { transform: 'translateY(-16px)' },
                },
                shimmer: {
                    '0%, 100%': { opacity: '0.5' },
                    '50%': { opacity: '1' },
                },
                'fade-up': {
                    '0%':   { opacity: '0', transform: 'translateY(14px)' },
                    '100%': { opacity: '1', transform: 'translateY(0)' },
                },
            },
            animation: {
                float: 'float 6s ease-in-out infinite',
                'float-fast': 'float 3s ease-in-out infinite',
                shimmer: 'shimmer 2.5s ease-in-out infinite',
                'fade-up': 'fade-up 0.7s cubic-bezier(.16,1,.3,1) both',
            },
        },
    },

    plugins: [forms],
};
