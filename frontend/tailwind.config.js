/** @type {import('tailwindcss').Config} */
export default {
  content: ['./index.html', './src/**/*.{js,jsx}'],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
      },
      colors: {
        marquee: {
          50: '#eef2ff',
          100: '#e0e7ff',
          500: '#6366f1',
          600: '#4f46e5',
          700: '#4338ca',
          800: '#3730a3',
          900: '#312e81',
          950: '#1e1b4b',
        },
      },
      boxShadow: {
        card: '0 1px 2px 0 rgba(15, 23, 42, 0.04), 0 1px 3px 0 rgba(15, 23, 42, 0.06)',
      },
      keyframes: {
        'fade-in': { from: { opacity: '0', transform: 'translateY(4px)' }, to: { opacity: '1', transform: 'none' } },
        // Petite oscillation de la cloche à l'arrivée d'une notification.
        secousse: {
          '0%, 100%': { transform: 'rotate(0)' },
          '20%': { transform: 'rotate(14deg)' },
          '40%': { transform: 'rotate(-12deg)' },
          '60%': { transform: 'rotate(8deg)' },
          '80%': { transform: 'rotate(-4deg)' },
        },
      },
      animation: { 'fade-in': 'fade-in 180ms ease-out', secousse: 'secousse 800ms ease-in-out' },
    },
  },
  plugins: [],
};
