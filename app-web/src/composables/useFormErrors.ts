import { nextTick, ref, watch } from 'vue'

/** Messages under the fields of `form`; each one goes away as soon as its field changes. */
export function useFormErrors(form: object) {
  const errors = ref<Record<string, string>>({})
  for (const key of Object.keys(form)) {
    watch(
      () => form[key as keyof typeof form],
      () => delete errors.value[key],
    )
  }

  /** Shows the messages and moves the focus to the first field that has one. */
  async function show(found: Record<string, string>, element: HTMLElement | null) {
    errors.value = found
    await nextTick()
    element?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus()
  }
  return { errors, show }
}
