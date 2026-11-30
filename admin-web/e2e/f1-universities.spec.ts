import { expect, test, type Page } from '@playwright/test'
import { login } from './helpers'
import { defaultYear } from './f3-support'

/**
 * F1 against the real backend: create a university and walk it through the first three journey steps
 * (course → tier → office), check validation and errors, then the read-only views of the other roles.
 * Test universities are named «E2E …» with a random prefix.
 */
test.describe.configure({ mode: 'serial' })

function randomPrefix(): string {
  const letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'
  return Array.from({ length: 4 }, () => letters[Math.floor(Math.random() * 26)]).join('')
}

const ar = (n: number) => new Intl.NumberFormat('ar-EG').format(n)
const prefix = randomPrefix()
const uniName = `E2E جامعة ${prefix}`
let universityPath = ''

function journeyStep(page: Page, title: string) {
  return page.getByRole('listitem').filter({ hasText: title }).first()
}

test('super admin creates a university and lands on its empty courses tab', async ({ page }) => {
  await login(page, 'super_admin')
  await page.goto('/universities')
  await expect(page.getByRole('heading', { level: 1, name: 'الجامعات والمقررات' })).toBeVisible()
  await expect(page.getByRole('table', { name: 'الجامعات' })).toBeVisible()

  await page.getByRole('button', { name: 'إضافة جامعة' }).click()
  const dialog = page.getByRole('dialog', { name: 'إضافة جامعة' })
  await dialog.getByLabel('اسم الجامعة').fill(uniName)
  await dialog.getByLabel('المدينة').fill('حماة')

  // Frame 12: invalid prefix → error note, nothing sent.
  await dialog.getByLabel(/البادئة/).fill('h1')
  await expect(dialog.getByLabel(/البادئة/)).toHaveValue('H')
  await dialog.getByRole('button', { name: 'إضافة والمتابعة' }).click()
  await expect(dialog.getByRole('alert')).toHaveText('البادئة من ٢ إلى ٤ أحرف لاتينية، مثل HMA.')

  await dialog.getByLabel(/البادئة/).fill(prefix)
  await dialog.getByRole('button', { name: 'إضافة والمتابعة' }).click()
  await expect(page).toHaveURL(/\/universities\/\d+\/courses$/)
  universityPath = new URL(page.url()).pathname.replace(/\/courses$/, '')

  await expect(page.getByRole('heading', { level: 1, name: uniName })).toBeVisible()
  await expect(page.getByText('قيد الإعداد').first()).toBeVisible()
  await expect(page.getByText('لا مقررات بعد. ابدأ بإضافة مقرر ومهامه السريرية.')).toBeVisible()
  await expect(journeyStep(page, 'المقررات والمهام')).toHaveAttribute('aria-current', 'step')
  await expect(page.getByText('الخطوة التالية: المقررات والمهام')).toBeVisible()
})

test('a duplicate prefix is refused by the server with an Arabic message under the field', async ({
  page,
}) => {
  await login(page, 'super_admin')
  await page.goto('/universities')
  await page.getByRole('button', { name: 'إضافة جامعة' }).click()
  const dialog = page.getByRole('dialog', { name: 'إضافة جامعة' })
  await dialog.getByLabel('اسم الجامعة').fill(`${uniName} ٢`)
  await dialog.getByLabel('المدينة').fill('حماة')
  await dialog.getByLabel(/البادئة/).fill(prefix)
  await dialog.getByRole('button', { name: 'إضافة والمتابعة' }).click()
  await expect(dialog.getByLabel(/البادئة/)).toHaveAttribute('aria-invalid', 'true')
  await expect(dialog.getByRole('alert')).toContainText(/البادئة|مستخدم|مسبقاً/)
})

test('tiers and batches tabs point to the missing step', async ({ page }) => {
  await login(page, 'super_admin')
  await page.goto(`${universityPath}/tiers`)
  await expect(page.getByText('أضف مقرراً أولاً: الفئة تُبنى من المقررات.')).toBeVisible()
  await page.goto(`${universityPath}/batches`)
  await expect(page.getByText('أنشئ فئة أولاً، ثم ولّد دفعة منها.')).toBeVisible()
})

test('add a course with tasks (validation, remove row), then edit its tasks', async ({ page }) => {
  await login(page, 'super_admin')
  await page.goto(`${universityPath}/courses`)
  await page.getByRole('button', { name: 'مقرر جديد' }).click()
  const dialog = page.getByRole('dialog', { name: new RegExp(`مقرر جديد`) })

  const year = await defaultYear(page.request)
  await dialog.getByLabel('اسم المقرر').fill('مداواة الأسنان E2E')
  await dialog.getByLabel('السنة').click()
  await page.getByRole('option', { name: year.name_ar, exact: true }).click()
  await expect(dialog.getByRole('button', { name: 'حذف المهمة ١' })).toBeDisabled()

  await dialog.getByLabel('اسم المهمة ١').fill('سحب عصب')
  await dialog.getByLabel('سقف المرضى للمهمة ١').fill('٤')
  await dialog.getByRole('button', { name: 'إضافة مهمة' }).click()
  await dialog.getByRole('button', { name: 'إضافة المقرر' }).click()
  await expect(dialog.getByRole('alert')).toHaveText('اكتب اسم كل مهمة.')
  await dialog.getByRole('button', { name: 'حذف المهمة ٢' }).click()
  await dialog.getByRole('button', { name: 'إضافة مهمة' }).click()
  await dialog.getByLabel('اسم المهمة ٢').fill('حشوة تجميلية')
  await dialog.getByLabel('سقف المرضى للمهمة ٢').fill('0')
  await dialog.getByRole('button', { name: 'إضافة المقرر' }).click()
  await expect(dialog.getByRole('alert')).toHaveText('سقف المرضى عدد أكبر من صفر.')
  await dialog.getByLabel('سقف المرضى للمهمة ٢').fill('6')
  await dialog.getByRole('button', { name: 'إضافة المقرر' }).click()
  await expect(dialog).toBeHidden()

  const table = page.getByRole('table', { name: 'المقررات' })
  await expect(table.getByRole('row', { name: /مداواة الأسنان E2E/ })).toContainText(year.name_ar)
  await expect(table.getByRole('row', { name: /مداواة الأسنان E2E/ })).toContainText(ar(10))
  const side = page.getByRole('complementary', { name: 'مهام: مداواة الأسنان E2E' })
  await expect(side).toContainText('سحب عصب')
  await expect(side).toContainText(`${ar(6)} مرضى`)
  await expect(journeyStep(page, 'المقررات والمهام')).toContainText('✓')
  await expect(journeyStep(page, 'فئات البطاقات')).toHaveAttribute('aria-current', 'step')
  await expect(page.getByRole('tab', { name: /المقررات والمهام/ })).toContainText(ar(1))

  await side.getByRole('button', { name: 'تعديل المهام' }).click()
  const edit = page.getByRole('dialog', { name: 'تعديل مهام: مداواة الأسنان E2E' })
  await expect(edit.getByLabel('اسم المقرر')).toBeDisabled()
  await edit.getByRole('button', { name: 'إضافة مهمة' }).click()
  await edit.getByLabel('اسم المهمة ٣').fill('تقليح')
  await edit.getByLabel('سقف المرضى للمهمة ٣').fill('3')
  await edit.getByRole('button', { name: 'حفظ' }).click()
  await expect(edit).toBeHidden()
  await expect(side).toContainText('تقليح')
})

test('removing a task already used by a student shows the Arabic 409 message', async ({ page }) => {
  await login(page, 'super_admin')
  await page.route('**/api/admin/courses/*', (route) =>
    route.fulfill({
      status: 409,
      json: { code: 'task_in_use', message: 'لا يمكن حذف حالة استخدمها طالب.' },
    }),
  )
  await page.goto(`${universityPath}/courses`)
  await page.getByRole('button', { name: 'تعديل المهام' }).click()
  const edit = page.getByRole('dialog', { name: /تعديل مهام/ })
  await edit.getByRole('button', { name: 'حذف المهمة ٣' }).click()
  await edit.getByRole('button', { name: 'حفظ' }).click()
  await expect(edit.getByRole('alert')).toHaveText('لا يمكن حذف حالة استخدمها طالب.')
})

test('create a card tier (commission and course-count rules)', async ({ page }) => {
  await login(page, 'super_admin')
  await page.goto(`${universityPath}/tiers`)
  await page.getByRole('button', { name: 'فئة جديدة' }).click()
  const dialog = page.getByRole('dialog', { name: /فئة بطاقات جديدة/ })
  await expect(dialog.getByLabel('الصلاحية (يوم)')).toHaveValue(ar(180))
  await dialog.getByLabel('اسم الفئة').fill('اشتراك مقرر واحد')
  await dialog.getByLabel('عدد المقررات التي تفتحها البطاقة').fill('2')
  await dialog.getByLabel('سعر البيع (ل.س)').fill('٣٠٠٠٠٠')
  await dialog.getByLabel('عمولة المكتب (ل.س)').fill('300000')
  await dialog.getByRole('button', { name: 'إنشاء الفئة' }).click()
  await expect(dialog.getByRole('alert')).toHaveText('عدد المقررات من ١ إلى ١.')
  await dialog.getByLabel('عدد المقررات التي تفتحها البطاقة').fill('1')
  await dialog.getByRole('button', { name: 'إنشاء الفئة' }).click()
  await expect(dialog.getByRole('alert')).toHaveText('العمولة يجب أن تكون أقل من السعر.')
  await dialog.getByLabel('عمولة المكتب (ل.س)').fill('30000')
  await dialog.getByRole('button', { name: 'إنشاء الفئة' }).click()
  await expect(dialog).toBeHidden()

  const row = page
    .getByRole('table', { name: 'فئات البطاقات' })
    .getByRole('row', { name: /اشتراك مقرر واحد/ })
  await expect(row).toContainText('٣٠٠٬٠٠٠ ل.س')
  await expect(row).toContainText('٣٠٬٠٠٠ ل.س')
  await expect(row).toContainText(`${ar(180)} يوم`)
  await expect(journeyStep(page, 'مكتب توزيع')).toHaveAttribute('aria-current', 'step')
  await page.goto(`${universityPath}/batches`)
  await expect(page.getByText('لا دفعات بعد.')).toBeVisible()
})

test('the journey adds an office, then points to batch creation', async ({ page }) => {
  await login(page, 'super_admin')
  await page.goto(`${universityPath}/courses`)
  await expect(page.getByText('الخطوة التالية: مكتب توزيع')).toBeVisible()
  await page.getByRole('button', { name: 'أضف مكتباً' }).click()
  await expect(page).toHaveURL(/\/settings$/)
  const dialog = page.getByRole('dialog', { name: 'إضافة مكتب توزيع' })
  await dialog.getByLabel('اسم المكتب').fill('مكتب E2E')
  await dialog.getByRole('button', { name: 'إضافة المكتب' }).click()
  await expect(dialog.getByRole('alert')).toHaveText('اسم المكتب ونوع التعامل إلزاميان.')
  await dialog.getByRole('radio', { name: 'أمانة' }).click()
  await dialog.getByRole('button', { name: 'إضافة المكتب' }).click()
  await expect(dialog).toBeHidden()
  await expect(page.getByRole('listitem').filter({ hasText: 'مكتب E2E' })).toContainText('أمانة')

  await expect(journeyStep(page, 'توليد دفعة')).toHaveAttribute('aria-current', 'step')
  await page.getByRole('button', { name: 'أنشئ دفعة' }).click()
  await expect(page).toHaveURL(/\/batches\?new=1&university_id=\d+$/)
  await expect(page.getByRole('dialog', { name: 'دفعة جديدة' })).toBeVisible()
})

test('settings: default validity, pausing activation needs a confirmation', async ({ page }) => {
  await login(page, 'super_admin')
  await page.goto(`${universityPath}/settings`)
  await page.getByLabel('الصلاحية الافتراضية للفئات الجديدة (يوم)').fill('٢٤٠')
  await page.getByRole('checkbox', { name: 'قبول تفعيل البطاقات' }).click()
  await page.getByRole('button', { name: 'حفظ الإعدادات' }).click()

  const confirm = page.getByRole('dialog', { name: 'إيقاف قبول التفعيل' })
  await expect(confirm).toContainText(uniName)
  await confirm.getByRole('button', { name: 'إيقاف القبول' }).click()
  await expect(confirm).toBeHidden()
  await expect(page.getByText('التفعيل موقوف').first()).toBeVisible()

  await page.reload()
  await expect(page.getByLabel('الصلاحية الافتراضية للفئات الجديدة (يوم)')).toHaveValue(ar(240))
  await page.getByRole('checkbox', { name: 'قبول تفعيل البطاقات' }).click()
  await page.getByRole('button', { name: 'حفظ الإعدادات' }).click()
  await expect(page.getByText('قيد الإعداد').first()).toBeVisible()
})

for (const role of ['auditor', 'support'] as const) {
  test(`${role} sees universities read-only`, async ({ page }) => {
    await login(page, role)
    await page.goto('/universities')
    await expect(page.getByRole('row', { name: new RegExp(uniName) })).toBeVisible()
    await expect(page.getByRole('button', { name: 'إضافة جامعة' })).toHaveCount(0)
    await page.getByRole('row', { name: new RegExp(uniName) }).click()
    await expect(page.getByRole('heading', { level: 1, name: uniName })).toBeVisible()
    await expect(page.getByRole('button', { name: 'مقرر جديد' })).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'تعديل المهام' })).toHaveCount(0)
    await page.getByRole('tab', { name: /الإعدادات/ }).click()
    await expect(page.getByLabel('الصلاحية الافتراضية للفئات الجديدة (يوم)')).toBeDisabled()
    await expect(page.getByRole('button', { name: 'حفظ الإعدادات' })).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'إضافة مكتب' })).toHaveCount(0)
  })
}

test('an unknown university id shows the not-found state', async ({ page }) => {
  await login(page, 'support')
  await page.goto('/universities/999999/courses')
  await expect(page.getByText('الجامعة غير موجودة.')).toBeVisible()
})
