/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    "./templates/**/*.twig",
    "./public/assets/*.js",
    "./src/**/*.php"
  ],
  theme: {
    extend: {
      colors: {
        obsidian: '#111111',
        charcoal: '#1E1E1E',
        ivory: '#FAF8F5',
        sand: '#F2ECE4',
        stone: '#E5DDD3',
        terracotta: '#B85D3B',
        gold: '#C49A45',
        forest: '#1F4E3D',
      },
      fontFamily: {
        display: ['"Cormorant Garamond"', 'Georgia', 'serif'],
        sans: ['"Plus Jakarta Sans"', 'system-ui', '-apple-system', 'sans-serif'],
      },
      boxShadow: {
        editorial: '0 12px 40px -12px rgba(17, 17, 17, 0.10)',
        card: '0 4px 20px -4px rgba(17, 17, 17, 0.06)',
      }
    },
  },
  plugins: [],
}
