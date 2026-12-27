import { computed, onBeforeUnmount, ref } from 'vue'

/** Seconds left until a deadline, ticking once per second (used for retry_after and the MFA challenge). */
export function useCountdown() {
  const deadline = ref<number | null>(null)
  const now = ref(Date.now())
  let timer: ReturnType<typeof setInterval> | null = null

  function stop() {
    if (timer) clearInterval(timer)
    timer = null
  }

  function start(seconds: number) {
    deadline.value = Date.now() + seconds * 1000
    now.value = Date.now()
    stop()
    timer = setInterval(() => {
      now.value = Date.now()
      if (remaining.value <= 0) stop()
    }, 1000)
  }

  function reset() {
    stop()
    deadline.value = null
  }

  const remaining = computed(() =>
    deadline.value === null ? 0 : Math.max(0, Math.ceil((deadline.value - now.value) / 1000)),
  )
  const active = computed(() => remaining.value > 0)

  onBeforeUnmount(stop)
  return { start, reset, remaining, active }
}

/** «٤:٥٩» */
export function formatClock(seconds: number): string {
  const m = Math.floor(seconds / 60)
  const s = seconds % 60
  return (
    new Intl.NumberFormat('ar-EG', { minimumIntegerDigits: 1 }).format(m) +
    ':' +
    new Intl.NumberFormat('ar-EG', { minimumIntegerDigits: 2 }).format(s)
  )
}
