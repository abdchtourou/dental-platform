import { ref } from 'vue'
import { defineStore } from 'pinia'

export type ToastTone = 'ok' | 'info' | 'warn' | 'err'

export interface Toast {
  id: number
  tone: ToastTone
  message: string
}

/** PRD section 7: a toast disappears after 3.2 seconds. */
export const TOAST_DURATION_MS = 3200

export const useToastStore = defineStore('toast', () => {
  const items = ref<Toast[]>([])
  let nextId = 1

  function dismiss(id: number) {
    items.value = items.value.filter((t) => t.id !== id)
  }

  function show(message: string, tone: ToastTone = 'ok', duration = TOAST_DURATION_MS) {
    const id = nextId++
    items.value = [...items.value, { id, tone, message }]
    if (duration > 0) setTimeout(() => dismiss(id), duration)
    return id
  }

  return {
    items,
    show,
    dismiss,
    success: (m: string) => show(m, 'ok'),
    info: (m: string) => show(m, 'info'),
    warn: (m: string) => show(m, 'warn'),
    error: (m: string) => show(m, 'err', 6000),
  }
})
