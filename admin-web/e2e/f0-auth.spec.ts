import { expect, test } from '@playwright/test'
import { login, nav, PASSWORD, SESSION_KEY, USERS } from './helpers'

test.describe('F0 · login, session and logout', () => {
  test('wrong password shows the Arabic error', async ({ page }) => {
    await page.goto('/login')
    await page.getByLabel('البريد الإلكتروني').fill(USERS.support)
    await page.getByLabel('كلمة المرور').fill('not-the-password')
    await page.getByRole('button', { name: 'دخول' }).click()
    await expect(page.getByRole('alert')).toHaveText('البريد الإلكتروني أو كلمة المرور غير صحيحة.')
    await expect(page).toHaveURL(/\/login$/)
  })

  test('empty form is checked before calling the API', async ({ page }) => {
    await page.goto('/login')
    await page.getByRole('button', { name: 'دخول' }).click()
    await expect(page.getByRole('alert')).toHaveText('أدخل البريد الإلكتروني وكلمة المرور.')
  })

  test('the token lives in sessionStorage only and logout revokes it', async ({ page }) => {
    await login(page, 'super_admin')
    const stored = await page.evaluate((k) => sessionStorage.getItem(k), SESSION_KEY)
    expect(stored).toContain('"kind":"full"')
    expect(await page.evaluate(() => localStorage.length)).toBe(0)
    const token = JSON.parse(stored!).token as string

    await nav(page).getByRole('button', { name: 'تسجيل الخروج' }).click()
    await expect(page).toHaveURL(/\/login\?reason=logout/)
    await expect(page.getByText('سُجّل خروجك.')).toBeVisible()
    expect(await page.evaluate((k) => sessionStorage.getItem(k), SESSION_KEY)).toBeNull()

    // The old token was revoked on the server.
    const res = await page.request.get('/api/admin/me', {
      headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
    })
    expect(res.status()).toBe(401)

    await page.goto('/batches')
    await expect(page).toHaveURL(/\/login\?redirect=\/batches$/)
  })

  test('a reload keeps the session (same tab), and it returns to the requested page after login', async ({
    page,
  }) => {
    await page.goto('/universities')
    await expect(page).toHaveURL(/redirect=\/universities$/)
    await page.getByLabel('البريد الإلكتروني').fill(USERS.auditor)
    await page.getByLabel('كلمة المرور').fill(PASSWORD)
    await page.getByRole('button', { name: 'دخول' }).click()
    await expect(page).toHaveURL(/localhost:\d+\/universities$/)
    await expect(page.getByRole('heading', { level: 1, name: 'الجامعات والمقررات' })).toBeVisible()
    await page.reload()
    await expect(page.getByRole('heading', { level: 1, name: 'الجامعات والمقررات' })).toBeVisible()
  })

  test('an invalid (expired / revoked) token sends the user back to login with a notice', async ({
    page,
  }) => {
    await page.goto('/login')
    await page.evaluate(
      (k) => sessionStorage.setItem(k, JSON.stringify({ token: '1|invalid', kind: 'full' })),
      SESSION_KEY,
    )
    await page.goto('/batches')
    await expect(page).toHaveURL(/\/login\?reason=expired/)
    await expect(page.getByText('انتهت الجلسة. سجّل الدخول من جديد.')).toBeVisible()
    expect(await page.evaluate((k) => sessionStorage.getItem(k), SESSION_KEY)).toBeNull()
  })

  test('a 401 during use (token revoked elsewhere) logs out', async ({ page }) => {
    await login(page, 'support')
    const token = await page.evaluate(
      (k) => JSON.parse(sessionStorage.getItem(k)!).token as string,
      SESSION_KEY,
    )
    // Revoke the token from "another device".
    await page.request.post('/api/admin/logout', {
      headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
    })
    await nav(page).getByRole('link', { name: 'الدفعات' }).click()
    // Nav badges poll and every page query will now get 401.
    await page.reload()
    await expect(page).toHaveURL(/\/login\?reason=expired/)
  })
})
