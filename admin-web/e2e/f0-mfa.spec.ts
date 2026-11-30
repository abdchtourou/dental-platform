import { expect, test } from '@playwright/test'
import { nav, PASSWORD, USERS } from './helpers'
import { currentStep, totp } from './totp'

/**
 * The full MFA flow against the real backend. Needs ADMIN_MFA_ENFORCED=true in the backend, so it only
 * runs through `npm run test:e2e:mfa` (scripts/e2e-mfa.mjs switches the flag on for this run, then
 * restores it and reseeds the database). Skipped in the normal e2e run.
 */
// eslint-disable-next-line playwright/no-skipped-test -- opt-in: needs the backend MFA flag switched on
test.skip(process.env.E2E_MFA !== '1', 'needs ADMIN_MFA_ENFORCED=true (npm run test:e2e:mfa)')

test('super admin: forced enrolment, recovery codes once, then the two-step login', async ({
  page,
}) => {
  // 1. Password only → restricted token → setup page; other pages are not reachable.
  await page.goto('/login')
  await page.getByLabel('البريد الإلكتروني').fill(USERS.super_admin)
  await page.getByLabel('كلمة المرور').fill(PASSWORD)
  await page.getByRole('button', { name: 'دخول' }).click()
  await expect(page).toHaveURL(/\/mfa\/setup$/)
  await page.goto('/batches')
  await expect(page).toHaveURL(/\/mfa\/setup$/)

  // 2. Enrol: QR + secret, confirm with a TOTP code.
  await page.getByRole('button', { name: 'ابدأ الإعداد' }).click()
  await expect(
    page.getByRole('img', { name: 'رمز QR لإضافة الحساب إلى تطبيق المصادقة' }),
  ).toBeVisible()
  const secret = (await page.locator('p[dir="ltr"]').first().innerText()).trim()
  expect(secret).toMatch(/^[A-Z2-7]{16,}$/)
  const enrolStep = currentStep()
  await page.getByLabel('رمز التحقق').fill(totp(secret, enrolStep))
  await page.getByRole('button', { name: 'تأكيد وتفعيل' }).click()

  // 3. Ten recovery codes, shown once.
  await expect(
    page.getByRole('list', { name: 'رموز الاسترداد' }).getByRole('listitem'),
  ).toHaveCount(10)
  await page.getByRole('button', { name: 'حفظت الرموز، تابع' }).click()
  await expect(page).toHaveURL(/\/home$/)
  await expect(nav(page).getByText('Super Admin')).toBeVisible()

  // 4. Log out, log in again: now a challenge.
  await nav(page).getByRole('button', { name: 'تسجيل الخروج' }).click()
  await page.getByLabel('البريد الإلكتروني').fill(USERS.super_admin)
  await page.getByLabel('كلمة المرور').fill(PASSWORD)
  await page.getByRole('button', { name: 'دخول' }).click()
  await expect(page.getByRole('heading', { name: 'التحقق بخطوتين' })).toBeVisible()
  await expect(page.getByText(/ينتهي هذا الطلب خلال/)).toBeVisible()

  // Wrong code → attempts left.
  await page.getByLabel('رمز التحقق').fill('000000')
  await page.getByRole('button', { name: 'تحقق' }).click()
  await expect(page.getByRole('alert')).toContainText('المحاولات المتبقية')

  // Right code (a later time step than the enrolment code: replay protection) → home.
  await page.getByLabel('رمز التحقق').fill(totp(secret, enrolStep + 1))
  await page.getByRole('button', { name: 'تحقق' }).click()
  await expect(page).toHaveURL(/\/home$/)
})
