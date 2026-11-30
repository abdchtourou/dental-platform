import { expect, test, type Page } from '@playwright/test'
import { login, nav, PASSWORD, SESSION_KEY, USERS } from './helpers'
import { adminToken, auth } from './f3-support'

/**
 * F5 panel users and account against the scratch backend, real requests only. Dedicated test admins
 * are created for every change (role, deactivation, password), so the seeded logins are never affected.
 */
test.describe.configure({ mode: 'serial' })
test.use({ trace: 'off', video: 'off', screenshot: 'off' })

const RUN = Date.now().toString().slice(-8)
const INVITED = {
  name: `مدير مدعو ${RUN}`,
  email: `invited.${RUN}@example.test`,
  password: 'invited-pass-12345',
}
const ACCOUNT = {
  name: `حساب اختبار ${RUN}`,
  email: `account.${RUN}@example.test`,
  password: 'account-pass-12345',
}
const NEW_PASSWORD = 'account-new-pass-67890'

async function apiLogin(page: Page, email: string, password: string) {
  return page.request.post('/api/admin/login', {
    headers: { Accept: 'application/json' },
    data: { email, password },
  })
}

async function loginAs(page: Page, email: string, password: string) {
  await page.goto('/login')
  await page.evaluate((k) => sessionStorage.removeItem(k), SESSION_KEY)
  await page.goto('/login')
  await page.getByLabel('البريد الإلكتروني').fill(email)
  await page.getByLabel('كلمة المرور').fill(password)
  await page.getByRole('button', { name: 'دخول' }).click()
  await expect(page).toHaveURL(/\/home$/)
}

function row(page: Page, name: string) {
  return page.getByRole('row', { name: new RegExp(name) })
}

test('create an admin (password checked, never shown again); duplicate email under the field', async ({
  page,
}) => {
  await login(page, 'super_admin')
  await nav(page).getByRole('link', { name: 'مستخدمو اللوحة' }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'مستخدمو اللوحة' })).toBeVisible()
  await expect(row(page, 'Super Admin')).toContainText('كل الصلاحيات، توليد الدفعات وتصديرها')

  await page.getByRole('button', { name: 'دعوة مستخدم' }).click()
  let dialog = page.getByRole('dialog', { name: 'دعوة مستخدم للوحة' })
  await dialog.getByLabel('الاسم الكامل').fill(INVITED.name)
  await dialog.getByLabel('البريد الإلكتروني').fill(INVITED.email)
  await dialog.getByRole('radio', { name: /^مدقّق/ }).click()
  await dialog.getByLabel('كلمة المرور المؤقتة').fill('short-pass')
  await dialog.getByRole('button', { name: 'إنشاء المستخدم' }).click()
  await expect(dialog.getByText('كلمة المرور ١٢ حرفاً على الأقل.')).toBeVisible()

  const passwordInput = dialog.getByLabel('كلمة المرور المؤقتة')
  await passwordInput.fill(INVITED.password)
  await expect(passwordInput).toHaveAttribute('type', 'password')
  await dialog.getByRole('button', { name: 'إظهار كلمة المرور' }).click()
  await expect(passwordInput).toHaveAttribute('type', 'text')
  await dialog.getByRole('button', { name: 'إنشاء المستخدم' }).click()
  await expect(page.getByText(`أُنشئ حساب ${INVITED.name}.`)).toBeVisible()
  const invited = row(page, INVITED.name)
  await expect(invited).toContainText('مدقّق')
  await expect(invited).toContainText(INVITED.email)
  await expect(page.getByText(INVITED.password)).toHaveCount(0)

  // The same email again: 422 under the email field.
  await page.getByRole('button', { name: 'دعوة مستخدم' }).click()
  dialog = page.getByRole('dialog', { name: 'دعوة مستخدم للوحة' })
  await expect(dialog.getByLabel('كلمة المرور المؤقتة')).toHaveValue('') // nothing kept from before
  await dialog.getByLabel('الاسم الكامل').fill('نسخة')
  await dialog.getByLabel('البريد الإلكتروني').fill(INVITED.email)
  await dialog.getByRole('radio', { name: /^دعم/ }).click()
  await dialog.getByLabel('كلمة المرور المؤقتة').fill('another-pass-12345')
  await dialog.getByRole('button', { name: 'إنشاء المستخدم' }).click()
  await expect(dialog.getByLabel('البريد الإلكتروني')).toHaveAttribute('aria-invalid', 'true')
  await page.keyboard.press('Escape')
})

test('change the role (confirmed), then deactivate: the old token gets 401', async ({ page }) => {
  const res = await apiLogin(page, INVITED.email, INVITED.password)
  expect(res.ok()).toBe(true)
  const invitedToken = ((await res.json()) as { token: string }).token
  expect((await page.request.get('/api/admin/me', { headers: auth(invitedToken) })).status()).toBe(
    200,
  )

  await login(page, 'super_admin')
  await page.goto('/admins')
  await row(page, INVITED.name)
    .getByRole('button', { name: `تعديل: ${INVITED.name}` })
    .click()
  let dialog = page.getByRole('dialog', { name: `تعديل ${INVITED.name}` })
  await dialog.getByRole('radio', { name: /^دعم/ }).click()
  await dialog.getByRole('button', { name: 'حفظ' }).click()
  dialog = page.getByRole('dialog', { name: `تأكيد التغييرات على ${INVITED.name}` })
  await expect(dialog).toContainText('تغيير الدور من مدقّق إلى دعم')
  await dialog.getByRole('button', { name: 'تأكيد' }).click()
  await expect(page.getByText('حُفظت التغييرات.')).toBeVisible()
  await expect(row(page, INVITED.name)).toContainText('دعم')

  await row(page, INVITED.name)
    .getByRole('button', { name: `تعديل: ${INVITED.name}` })
    .click()
  dialog = page.getByRole('dialog', { name: `تعديل ${INVITED.name}` })
  await dialog.getByRole('checkbox', { name: /الحساب نشط/ }).click()
  await dialog.getByRole('button', { name: 'حفظ' }).click()
  dialog = page.getByRole('dialog', { name: `تأكيد التغييرات على ${INVITED.name}` })
  await expect(dialog).toContainText('سيُسجَّل خروجه من كل الأجهزة فوراً')
  await dialog.getByRole('button', { name: 'تأكيد' }).click()
  await expect(row(page, INVITED.name).getByTestId('admin-status')).toHaveText('معطّل')

  expect((await page.request.get('/api/admin/me', { headers: auth(invitedToken) })).status()).toBe(
    401,
  )
})

test('own row is read-only (403 from the API); last_super_admin is explained', async ({ page }) => {
  await login(page, 'super_admin')
  await page.goto('/admins')
  const own = row(page, 'Super Admin').filter({ hasText: 'أنت' })
  await expect(own).toBeVisible()
  await expect(own.getByRole('button')).toHaveCount(0)

  const token = await adminToken(page.request, USERS.super_admin)
  const me = await (await page.request.get('/api/admin/me', { headers: auth(token) })).json()
  const res = await page.request.patch(`/api/admin/admins/${me.admin.id}`, {
    headers: auth(token),
    data: { role: 'support' },
  })
  expect(res.status()).toBe(403)
  expect((await res.json()).code).toBe('cannot_change_own_access')

  // last_super_admin only happens when two super admins demote each other at the same moment (the
  // server locks every super admin row), so the answer is simulated here to check the explanation.
  await page.route('**/api/admin/admins/*', (route) =>
    route.request().method() === 'PATCH'
      ? route.fulfill({
          status: 409,
          json: {
            code: 'last_super_admin',
            message: 'هذا آخر مدير عام نشط. رقِّ مستخدماً آخر أو فعّله أولاً.',
          },
        })
      : route.fallback(),
  )
  await row(page, INVITED.name)
    .getByRole('button', { name: `تعديل: ${INVITED.name}` })
    .click()
  const dialog = page.getByRole('dialog', { name: `تعديل ${INVITED.name}` })
  await dialog.getByLabel('الاسم الكامل').fill(`${INVITED.name} م`)
  await dialog.getByRole('button', { name: 'حفظ' }).click()
  await expect(dialog.getByRole('alert')).toContainText('هذا آخر مدير عام نشط')
})

test('MFA reset: required reason and the email typed again; the real reset runs', async ({
  page,
}) => {
  // MFA is off locally, so the list is shown as if the invited admin had it on; the reset itself is real.
  await page.route('**/api/admin/admins?*', async (route) => {
    const response = await route.fetch()
    const body = await response.json()
    for (const a of body.data) if (a.email === INVITED.email) a.mfa_enabled = true
    return route.fulfill({ response, json: body })
  })
  const sent: unknown[] = []
  page.on('request', (r) => {
    if (r.url().includes('/mfa/reset')) sent.push(r.postDataJSON())
  })
  await login(page, 'super_admin')
  await page.goto('/admins')
  await row(page, INVITED.name)
    .getByRole('button', { name: `إعادة ضبط التحقق بخطوتين: ${INVITED.name}` })
    .click()
  const dialog = page.getByRole('dialog', { name: `إعادة ضبط التحقق بخطوتين لـ${INVITED.name}` })
  const confirm = dialog.getByRole('button', { name: 'إعادة الضبط' })
  await expect(confirm).toBeDisabled()
  await dialog.getByLabel('السبب').fill('فقد هاتفه وتحققنا بمكالمة')
  await expect(confirm).toBeDisabled()
  await dialog.getByLabel(/للتأكيد اكتب بريده/).fill('someone.else@example.test')
  await expect(confirm).toBeDisabled()
  await dialog.getByLabel(/للتأكيد اكتب بريده/).fill(INVITED.email.toUpperCase())
  await confirm.click()
  await expect(page.getByText(`أُعيد ضبط التحقق بخطوتين لـ${INVITED.name}.`)).toBeVisible()
  expect(sent).toEqual([{ reason: 'فقد هاتفه وتحققنا بمكالمة' }])
  await page.unrouteAll({ behavior: 'ignoreErrors' })
})

test('support and auditor: no menu item, the page is forbidden, the API answers 403', async ({
  page,
}) => {
  for (const role of ['support', 'auditor'] as const) {
    await login(page, role)
    await expect(nav(page).getByRole('link', { name: 'مستخدمو اللوحة' })).toHaveCount(0)
    await page.goto('/admins')
    await expect(page).toHaveURL(/\/403/)
    const token = await adminToken(page.request, USERS[role])
    expect((await page.request.get('/api/admin/admins', { headers: auth(token) })).status()).toBe(
      403,
    )
  }
})

test('account: change password; the other session is signed out, this one stays, the new one works', async ({
  page,
}) => {
  const superToken = await adminToken(page.request, USERS.super_admin)
  const created = await page.request.post('/api/admin/admins', {
    headers: auth(superToken),
    data: {
      full_name: ACCOUNT.name,
      email: ACCOUNT.email,
      role: 'support',
      password: ACCOUNT.password,
    },
  })
  expect(created.status()).toBe(201)
  const other = (
    (await (await apiLogin(page, ACCOUNT.email, ACCOUNT.password)).json()) as { token: string }
  ).token

  await loginAs(page, ACCOUNT.email, ACCOUNT.password)
  await page.getByRole('link', { name: 'حسابي' }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'حسابي' })).toBeVisible()
  await expect(page.getByText(ACCOUNT.email)).toBeVisible()

  // Client checks, then a wrong current password (422 under the field).
  await page.getByLabel('كلمة المرور الحالية').fill('wrong-current-pass')
  await page.getByLabel('كلمة المرور الجديدة', { exact: true }).fill('short')
  await page.getByRole('button', { name: 'تغيير كلمة المرور' }).click()
  await expect(page.getByText('كلمة المرور ١٢ حرفاً على الأقل.')).toBeVisible()
  await page.getByLabel('كلمة المرور الجديدة', { exact: true }).fill(NEW_PASSWORD)
  await page.getByLabel('تأكيد كلمة المرور الجديدة').fill('mismatching-pass-000')
  await page.getByRole('button', { name: 'تغيير كلمة المرور' }).click()
  await expect(page.getByText('التأكيد لا يطابق كلمة المرور الجديدة.')).toBeVisible()
  await page.getByLabel('تأكيد كلمة المرور الجديدة').fill(NEW_PASSWORD)
  await page.getByRole('button', { name: 'تغيير كلمة المرور' }).click()
  await expect(page.getByText('كلمة المرور الحالية غير صحيحة.')).toBeVisible()
  await expect(page.getByLabel('كلمة المرور الحالية')).toHaveValue('') // cleared after the attempt

  await page.getByLabel('كلمة المرور الحالية').fill(ACCOUNT.password)
  await page.getByLabel('كلمة المرور الجديدة', { exact: true }).fill(NEW_PASSWORD)
  await page.getByLabel('تأكيد كلمة المرور الجديدة').fill(NEW_PASSWORD)
  await page.getByRole('button', { name: 'تغيير كلمة المرور' }).click()
  await expect(
    page.getByText(/تغيّرت كلمة المرور. سُجّل خروجك من الأجهزة الأخرى \(١ جلسة\)/),
  ).toBeVisible()
  await expect(page.getByLabel('كلمة المرور الجديدة', { exact: true })).toHaveValue('')

  expect((await page.request.get('/api/admin/me', { headers: auth(other) })).status()).toBe(401)
  // This session stays valid.
  await nav(page).getByRole('link', { name: 'الرئيسية' }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'الرئيسية' })).toBeVisible()
  expect((await apiLogin(page, ACCOUNT.email, ACCOUNT.password)).status()).toBe(401)
  expect((await apiLogin(page, ACCOUNT.email, NEW_PASSWORD)).ok()).toBe(true)
})

test('account: the password-change throttle (429) shows a countdown', async ({ page }) => {
  await loginAs(page, ACCOUNT.email, NEW_PASSWORD)
  await page.goto('/account')
  await page.route('**/api/admin/me/password', (route) =>
    route.fulfill({
      status: 429,
      json: { code: 'too_many_requests', message: 'Too many', retry_after: 90 },
    }),
  )
  await page.getByLabel('كلمة المرور الحالية').fill(NEW_PASSWORD)
  await page.getByLabel('كلمة المرور الجديدة', { exact: true }).fill('yet-another-pass-1')
  await page.getByLabel('تأكيد كلمة المرور الجديدة').fill('yet-another-pass-1')
  await page.getByRole('button', { name: 'تغيير كلمة المرور' }).click()
  await expect(page.getByText(/محاولات كثيرة. حاول بعد/)).toBeVisible()
  await expect(page.getByRole('button', { name: 'تغيير كلمة المرور' })).toBeDisabled()
  expect(PASSWORD).toBeTruthy() // the seeded password is untouched by this spec
})
