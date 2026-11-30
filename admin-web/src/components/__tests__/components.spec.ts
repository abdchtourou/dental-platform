import { describe, expect, it } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { nextTick } from 'vue'
import { i18n } from '@/i18n'
import DataTable from '../ui/DataTable.vue'
import AppPill from '../ui/AppPill.vue'
import FilterChips from '../ui/FilterChips.vue'
import MoneyInput from '../ui/MoneyInput.vue'
import SerialInput from '../ui/SerialInput.vue'
import FormField from '../ui/FormField.vue'
import TextInput from '../ui/TextInput.vue'
import NoteBox from '../ui/NoteBox.vue'
import JourneyStepper from '../domain/JourneyStepper.vue'
import BatchSteps from '../domain/BatchSteps.vue'
import AppButton from '../ui/AppButton.vue'
import ErrorState from '../ui/ErrorState.vue'
import { toApiError } from '@/api/errors'

const global = { plugins: [i18n, createPinia()] }
const rowKey = (r: object) => (r as { code: string }).code

const columns = [
  { key: 'code', label: 'الدفعة' },
  { key: 'qty', label: 'الكمية', align: 'end' as const },
]
const rows = [
  { code: 'B-1', qty: 5 },
  { code: 'B-2', qty: 7 },
]

describe('DataTable', () => {
  it('renders headers, rows and custom cells', () => {
    const w = mount(DataTable, {
      global,
      props: { columns, rows, rowKey, caption: 'دفعات' },
      slots: { 'cell-qty': '<template #cell-qty="{ value }">#{{ value }}</template>' },
    })
    expect(w.findAll('th').map((th) => th.text())).toEqual(['الدفعة', 'الكمية'])
    expect(w.findAll('tbody tr')).toHaveLength(2)
    expect(w.text()).toContain('#7')
    expect(w.find('caption').text()).toBe('دفعات')
  })

  it('shows the empty text, the loading state and the error state', async () => {
    const w = mount(DataTable, {
      global,
      props: {
        columns,
        rows: [],
        rowKey,
        caption: 'x',
        emptyText: 'لا شيء',
      },
    })
    expect(w.text()).toContain('لا شيء')
    await w.setProps({ loading: true })
    expect(w.find('[role="status"]').exists()).toBe(true)
    await w.setProps({ loading: false, error: toApiError(500, {}) })
    expect(w.find('[role="alert"]').text()).toContain('الخادم')
  })

  it('emits rowClick on click and on Enter for clickable rows', async () => {
    const w = mount(DataTable, {
      global,
      props: {
        columns,
        rows,
        rowKey,
        caption: 'x',
        clickable: true,
        selectedKey: 'B-2',
      },
    })
    const trs = w.findAll('tbody tr')
    await trs[0]!.trigger('click')
    await trs[1]!.trigger('keydown', { key: 'Enter' })
    expect(w.emitted('rowClick')).toEqual([[rows[0]], [rows[1]]])
    expect(trs[1]!.attributes('aria-current')).toBe('true')
    expect(trs[0]!.attributes('tabindex')).toBe('0')
  })

  it('paginates with {data, meta}', async () => {
    const w = mount(DataTable, {
      global,
      props: {
        columns,
        rows,
        rowKey,
        caption: 'x',
        meta: { page: 1, page_size: 2, total: 5, last_page: 3 },
      },
    })
    const buttons = w.findAll('nav button')
    expect(buttons[0]!.attributes('disabled')).toBeDefined()
    await buttons[1]!.trigger('click')
    expect(w.emitted('page')).toEqual([[2]])
    expect(w.text()).toContain('صفحة ١ من ٣')
  })
})

describe('small components', () => {
  it('AppPill applies the tone', () => {
    const w = mount(AppPill, { props: { tone: 'err' }, slots: { default: 'معطّلة' } })
    expect(w.classes()).toContain('bg-error-surface')
    expect(w.text()).toBe('معطّلة')
  })

  it('FilterChips marks the selected chip and updates the model', async () => {
    const w = mount(FilterChips, {
      global,
      props: {
        label: 'المرحلة',
        modelValue: 'all',
        'onUpdate:modelValue': (v: string) => w.setProps({ modelValue: v }),
        options: [
          { value: 'all', label: 'الكل', count: 8 },
          { value: 'print', label: 'بانتظار الطباعة', count: 1 },
        ],
      },
    })
    const chips = w.findAll('button')
    expect(chips[0]!.attributes('aria-pressed')).toBe('true')
    expect(chips[0]!.text()).toContain('٨')
    await chips[1]!.trigger('click')
    expect(w.props('modelValue')).toBe('print')
  })

  it('MoneyInput accepts Arabic-Indic digits and emits a number', async () => {
    const w = mount(MoneyInput, {
      global,
      props: {
        modelValue: null,
        'onUpdate:modelValue': (v: number | null) => w.setProps({ modelValue: v }),
      },
    })
    const input = w.find('input')
    await input.setValue('٤٬٣٢٠٬٠٠٠')
    expect(w.props('modelValue')).toBe(4320000)
    await input.setValue('abc')
    expect(w.props('modelValue')).toBeNull()
    expect(w.emitted('invalidInput')).toBeTruthy()
    expect(w.text()).toContain('ل.س')
  })

  it('SerialInput is LTR, cleans input and submits on Enter', async () => {
    const w = mount(SerialInput, {
      props: {
        modelValue: '',
        'onUpdate:modelValue': (v: string) => w.setProps({ modelValue: v }),
      },
    })
    const input = w.find('input')
    expect(input.attributes('dir')).toBe('ltr')
    await input.setValue(' dms-٠٠٢٤٠٠ ')
    expect(w.props('modelValue')).toBe('DMS-002400')
    await input.trigger('keydown', { key: 'Enter' })
    expect(w.emitted('submit')).toHaveLength(1)
  })

  it('FormField links the label, hint and error to the control', () => {
    const w = mount(FormField, {
      global,
      props: { label: 'البادئة', hint: 'تلميح', error: 'خطأ' },
      slots: {
        default: `<template #default="{ id, describedBy, invalid }">
          <input :id="id" :aria-describedby="describedBy" :aria-invalid="invalid" />
        </template>`,
      },
    })
    const input = w.find('input')
    expect(w.find('label').attributes('for')).toBe(input.attributes('id'))
    const described = input.attributes('aria-describedby')!.split(' ')
    expect(described).toHaveLength(2)
    expect(w.find('[role="alert"]').text()).toBe('خطأ')
  })

  it('TextInput marks invalid fields', () => {
    const w = mount(TextInput, { props: { invalid: true } })
    expect(w.attributes('aria-invalid')).toBe('true')
    expect(w.classes()).toContain('border-error')
  })

  it('NoteBox announces live errors', () => {
    const w = mount(NoteBox, { props: { tone: 'err', live: true }, slots: { default: 'x' } })
    expect(w.attributes('role')).toBe('alert')
  })

  it('AppButton shows a spinner and is disabled while loading', () => {
    const w = mount(AppButton, { props: { loading: true }, slots: { default: 'حفظ' } })
    expect(w.attributes('disabled')).toBeDefined()
    expect(w.attributes('aria-busy')).toBe('true')
  })

  it('ErrorState emits retry', async () => {
    const w = mount(ErrorState, { global, props: { error: toApiError(0, {}) } })
    await w.find('button').trigger('click')
    expect(w.emitted('retry')).toHaveLength(1)
  })
})

describe('steppers', () => {
  it('JourneyStepper marks the current step and shows the next action', async () => {
    const w = mount(JourneyStepper, {
      global,
      props: {
        steps: [
          { key: 'a', title: 'المقررات والمهام', state: 'done' },
          { key: 'b', title: 'فئات البطاقات', state: 'current' },
          { key: 'c', title: 'مكتب توزيع', state: 'upcoming' },
        ],
        next: { title: 'فئات البطاقات', actionLabel: 'أنشئ فئة' },
      },
    })
    const items = w.findAll('li')
    expect(items[1]!.attributes('aria-current')).toBe('step')
    expect(items[0]!.text()).toContain('✓')
    expect(items[2]!.text()).toContain('٣')
    await w.find('button').trigger('click')
    expect(w.emitted('action')).toHaveLength(1)
  })

  it('BatchSteps shows done, current and upcoming stages', async () => {
    const w = mount(BatchSteps, { global, props: { current: 2 } })
    await nextTick()
    const current = w.find('[aria-current="step"]')
    expect(current.text()).toContain('مطبوعة')
    expect(w.text()).toContain('✓')
    await flushPromises()
  })
})
