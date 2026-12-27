import { computed, ref } from 'vue'
import { defineStore } from 'pinia'

/**
 * Light / dark theme (F6). public/theme-init.js already applied the theme before the first paint; this
 * store reads it back, toggles it, and remembers the user's explicit choice in localStorage (a display
 * preference, not sensitive; the session token never goes to localStorage). Until the user chooses,
 * the theme follows the system setting, live.
 */
export type Theme = 'light' | 'dark'
export const THEME_STORAGE_KEY = 'silah.theme'

function readStored(): Theme | null {
  try {
    const v = localStorage.getItem(THEME_STORAGE_KEY)
    return v === 'light' || v === 'dark' ? v : null
  } catch {
    return null
  }
}

function systemTheme(): Theme {
  return typeof window !== 'undefined' &&
    window.matchMedia?.('(prefers-color-scheme: dark)').matches
    ? 'dark'
    : 'light'
}

function apply(theme: Theme) {
  const root = document.documentElement
  // Switch every color at once: no element animates its colors during the change.
  root.classList.add('theme-switching')
  root.setAttribute('data-theme', theme)
  requestAnimationFrame(() => requestAnimationFrame(() => root.classList.remove('theme-switching')))
}

export const useThemeStore = defineStore('theme', () => {
  const chosen = ref<Theme | null>(readStored())
  const system = ref<Theme>(systemTheme())
  const theme = computed<Theme>(() => chosen.value ?? system.value)
  const isDark = computed(() => theme.value === 'dark')

  const media =
    typeof window !== 'undefined' ? window.matchMedia?.('(prefers-color-scheme: dark)') : null
  media?.addEventListener?.('change', (e) => {
    system.value = e.matches ? 'dark' : 'light'
    if (!chosen.value) apply(system.value)
  })

  function set(value: Theme) {
    chosen.value = value
    try {
      localStorage.setItem(THEME_STORAGE_KEY, value)
    } catch {
      // storage blocked: the choice lasts for this page only
    }
    apply(value)
  }

  function toggle() {
    set(isDark.value ? 'light' : 'dark')
  }

  // Keep <html> in sync if theme-init.js could not run (e.g. tests mounting components directly).
  if (
    typeof document !== 'undefined' &&
    document.documentElement.getAttribute('data-theme') !== theme.value
  ) {
    document.documentElement.setAttribute('data-theme', theme.value)
  }

  return { theme, isDark, set, toggle }
})
