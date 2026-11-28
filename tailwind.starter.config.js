/** @type {import('tailwindcss').Config} */
module.exports = {
    content: [
        './stubs/install/views/**/*.html',
        './stubs/install/views/**/*.php',
        './resources/views/components/cookie-consent.blade.php',
        './resources/views/blocks/**/*.blade.php',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['ui-sans-serif', 'system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'Helvetica Neue', 'Arial', 'sans-serif'],
            },
        },
    },
    plugins: [require('@tailwindcss/typography')],
};
