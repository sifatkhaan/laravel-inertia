const tokens = require('./resources/js/lib/design-tokens.json');

/**
 * "Quiet gallery" design system: the artwork is the star, the UI stays calm.
 * Colours, fonts, radius and shadows come from design-tokens.json, which the
 * antd theme (resources/js/lib/antdTheme.js) reads too, so both always match.
 *
 * @type {import('tailwindcss').Config}
 */
module.exports = {
  content: [
    './resources/**/*.blade.php',
    './resources/**/*.jsx',
    './resources/**/*.js',
  ],
  theme: {
    extend: {
      colors: tokens.colors,
      fontFamily: tokens.fonts,
      borderRadius: tokens.radius,
      boxShadow: tokens.shadow,
      maxWidth: { content: '80rem' },
      transitionDuration: { 400: '400ms' },
    },
  },
  plugins: [],
};
