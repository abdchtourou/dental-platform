import { expect, test } from '@playwright/test'
import { login, nav } from './helpers'

const ALL_ITEMS = [
  'الرئيسية',
  'الجامعات والمقررات',
  'الدفعات',
  'البحث عن بطاقة',
  'المكاتب والموزّعون',
  'طلبات التوثيق',
  'الطلاب والدعم',
  'المرضى والبلاغات',
  'سجل التفعيل',
  'مستخدمو اللوحة',
  // F5: the account link at the bottom of the sidebar (every role).
  'حسابي',
]

test.describe('F0 · roles, permission gating and nav badges', () => {
  test('super admin sees every item, the real role and live badges', async ({ page }) => {
    await login(page, 'super_admin')
    const links = nav(page).getByRole('link')
    await expect(links).toHaveText(ALL_ITEMS.map((t) => new RegExp(t)))
    await expect(nav(page).getByText('Super Admin')).toBeVisible()
    // Not built: the simulator item.
    await expect(nav(page).getByText('محاكاة تطبيق الطالب')).toHaveCount(0)

    // Badges equal GET /admin/nav-badges, in Arabic-Indic digits.
    const token = await page.evaluate(
      () => JSON.parse(sessionStorage.getItem('silah.admin.session')!).token as string,
    )
    const res = await page.request.get('/api/admin/nav-badges', {
      headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
    })
    const badges = (await res.json()) as Record<string, number>
    const ar = (n: number) => new Intl.NumberFormat('ar-EG').format(n)
    for (const [label, key] of [
      ['طلبات التوثيق', 'pending_verifications'],
      ['المرضى والبلاغات', 'open_reports'],
      ['سجل التفعيل', 'open_fraud_alerts'],
    ] as const) {
      const count = badges[key]!
      const link = nav(page).getByRole('link', { name: new RegExp(label) })
      // One badge with the count in Arabic-Indic digits, or none when the count is 0.
      await expect(link.locator('span.rounded-full')).toHaveText(
        [ar(count)].slice(0, Math.min(count, 1)),
      )
    }

    await nav(page).getByRole('link', { name: 'مستخدمو اللوحة' }).click()
    await expect(page).toHaveURL(/\/admins$/)
    await expect(page.getByRole('link', { name: 'مستخدمو اللوحة' })).toHaveAttribute(
      'aria-current',
      'page',
    )
  })

  for (const role of ['auditor', 'support'] as const) {
    test(`${role} does not see panel users and is blocked from /admins`, async ({ page }) => {
      await login(page, role)
      await expect(nav(page).getByRole('link', { name: 'مستخدمو اللوحة' })).toHaveCount(0)
      await expect(nav(page).getByText(role === 'auditor' ? 'Auditor' : 'Support')).toBeVisible()
      await page.goto('/admins')
      await expect(page).toHaveURL(/\/403\?from=\/admins$/)
      await expect(page.getByRole('heading', { level: 1, name: 'لا صلاحية' })).toBeVisible()
    })
  }

  test('unknown URLs show the not-found page inside the shell', async ({ page }) => {
    await login(page, 'support')
    await page.goto('/does-not-exist')
    await expect(page.getByRole('heading', { level: 1, name: 'الصفحة غير موجودة' })).toBeVisible()
  })
})
