import { createI18n } from 'vue-i18n'
import ar from './ar'

export type MessageSchema = typeof ar

export const i18n = createI18n<[MessageSchema], 'ar', false>({
  legacy: false,
  locale: 'ar',
  fallbackLocale: 'ar',
  messages: { ar },
  // Missing keys are bugs: fail loudly in tests instead of rendering the key.
  missingWarn: import.meta.env.DEV,
  fallbackWarn: false,
})

/** Translate outside components (stores, router guards, error helpers). */
export function t(key: string, params?: Record<string, unknown>): string {
  return params ? i18n.global.t(key, params) : i18n.global.t(key)
}

export function te(key: string): boolean {
  return i18n.global.te(key)
}
