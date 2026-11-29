import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.tsx',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Jost', ...defaultTheme.fontFamily.sans],
                display: ['Fredoka', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                ink: '#2B1B3D',
                cream: '#FFFBF0',
                candy: '#FF3D9A',
                royal: '#7B2CBF',
                sun: '#FFD600',
                mint: '#22B573',
                tang: '#FF7A00',
                fiestaBlue: '#30B5F5',
            },
        },
    },

    plugins: [forms],
};
