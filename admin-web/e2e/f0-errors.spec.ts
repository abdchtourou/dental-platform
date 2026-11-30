import { expect, test } from '@playwright/test'
import { login, nav, USERS } from './helpers'

/**
 * Error states the real backend cannot produce on demand in F0 (403 mfa_required on a normal token,
 * 429, 409, 5xx, offline) are simulated by intercepting the API call; everything else is real.
 */
test.describe('F0 · error handling', () => {
  test('429 on login shows the wait time and disables the button until it passes', async ({
    page,
  }) => {
    await page.route('**/api/admin/login', (route) =>
      route.fulfill({
        status: 429,
        headers: { 'Retry-After': '3' },
        json: { code: 'too_many_attempts', message: 'Too many attempts', retry_after: 3 },
      }),
    )
    await page.goto('/login')
    await page.getByLabel('البريد الإلكتروني').fill(USERS.support)
    await page.getByLabel('كلمة المرور').fill('x')
    await page.getByRole('button', { name: 'دخول' }).click()
    await expect(page.getByRole('alert')).toContainText('محاولات دخول كثيرة')
    await expect(page.getByRole('alert')).toContainText('٣')
    await expect(page.getByRole('button', { name: 'دخول' })).toBeDisabled()
    await expect(page.getByRole('button', { name: 'دخول' })).toBeEnabled({ timeout: 6000 })
  })

  test('422 validation messages from the server appear under the fields', async ({ page }) => {
    await page.route('**/api/admin/login', (route) =>
      route.fulfill({
        status: 422,
        json: {
          code: 'validation_failed',
          message: 'يجب أن يكون البريد الإلكتروني عنواناً صالحاً.',
          field: 'email',
          errors: { email: ['يجب أن يكون البريد الإلكتروني عنواناً صالحاً.'] },
        },
      }),
    )
    await page.goto('/login')
    await page.getByLabel('البريد الإلكتروني').fill('not-an-email')
    await page.getByLabel('كلمة المرور').fill('x')
    await page.getByRole('button', { name: 'دخول' }).click()
    const email = page.getByLabel('البريد الإلكتروني')
    await expect(email).toHaveAttribute('aria-invalid', 'true')
    await expect(page.getByText('يجب أن يكون البريد الإلكتروني عنواناً صالحاً.')).toBeVisible()
  })

  test('403 mfa_required on any call sends the user to MFA setup', async ({ page }) => {
    await login(page, 'super_admin')
    await page.route('**/api/admin/me', (route) =>
      route.fulfill({
        status: 403,
        json: { code: 'mfa_required', message: 'Set up two-factor authentication first' },
      }),
    )
    await page.reload()
    await expect(page).toHaveURL(/\/mfa\/setup$/)
    await expect(page.getByRole('heading', { name: 'إعداد التحقق بخطوتين' })).toBeVisible()
    expect(await page.evaluate(() => sessionStorage.getItem('silah.admin.session'))).toContain(
      '"kind":"mfa_setup"',
    )
  })

  test('a failed profile load (server error / offline) shows an error with a working retry', async ({
    page,
  }) => {
    await login(page, 'auditor')
    let fail = true
    await page.route('**/api/admin/me', (route) =>
      fail ? route.fulfill({ status: 500, json: { message: 'Server Error' } }) : route.fallback(),
    )
    await page.reload()
    await expect(page.getByRole('alert')).toContainText('حدث خطأ في الخادم')
    fail = false
    await page.getByRole('button', { name: 'إعادة المحاولة' }).click()
    await expect(page.getByRole('heading', { level: 1, name: 'الرئيسية' })).toBeVisible()

    await page.route('**/api/admin/me', (route) => route.abort('internetdisconnected'))
    await page.reload()
    await expect(page.getByRole('alert')).toContainText('تعذّر الاتصال بالخادم')
  })

  test('a 403 forbidden answer on login (disabled account) is shown in Arabic', async ({
    page,
  }) => {
    await page.route('**/api/admin/login', (route) =>
      route.fulfill({
        status: 403,
        json: { code: 'account_disabled', message: 'تم إيقاف هذا الحساب.' },
      }),
    )
    await page.goto('/login')
    await page.getByLabel('البريد الإلكتروني').fill(USERS.support)
    await page.getByLabel('كلمة المرور').fill('x')
    await page.getByRole('button', { name: 'دخول' }).click()
    await expect(page.getByRole('alert')).toHaveText('تم إيقاف هذا الحساب.')
  })

  test('nav badges failing does not break the page', async ({ page }) => {
    await page.route('**/api/admin/nav-badges', (route) =>
      route.fulfill({ status: 409, json: { code: 'conflict', message: 'x' } }),
    )
    await login(page, 'support')
    // «سجل التفعيل» carries a badge and is visible to support (F3 hides «طلبات التوثيق» from support).
    await expect(nav(page).getByRole('link', { name: 'سجل التفعيل' })).toHaveText('سجل التفعيل')
  })
})
