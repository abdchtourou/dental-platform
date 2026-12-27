// Runs before the first paint (a blocking <script> in <head>, same origin so the CSP needs no
// 'unsafe-inline'): applies the stored theme, else the system preference, so the page never flashes
// light before turning dark. Keep in sync with src/stores/theme.ts (THEME_STORAGE_KEY).
;(function () {
  var theme = null
  try {
    var stored = localStorage.getItem('silah.theme')
    if (stored === 'light' || stored === 'dark') theme = stored
  } catch {
    // storage blocked: follow the system
  }
  if (!theme) {
    theme = window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'
  }
  document.documentElement.setAttribute('data-theme', theme)
})()
