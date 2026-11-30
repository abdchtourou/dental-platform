import { expect, test } from '@playwright/test'
import { login, nav } from './helpers'

test.describe('F0 · keyboard, dialogs and RTL', () => {
  test('the page is RTL Arabic and the sidebar sits on the right', async ({ page }) => {
    await login(page, 'super_admin')
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
    await expect(page.locator('html')).toHaveAttribute('lang', 'ar')
    const box = await nav(page).boundingBox()
    expect(box!.x).toBeGreaterThan(1100)
    expect(box!.width).toBeCloseTo(248, 0)
  })

  test('skip link, keyboard navigation and focus ring', async ({ page }) => {
    await login(page, 'super_admin')
    await page.keyboard.press('Tab')
    await expect(page.getByRole('link', { name: 'تخطَّ إلى المحتوى' })).toBeFocused()
    await page.keyboard.press('Tab')
    await expect(nav(page).getByRole('link', { name: 'الرئيسية' })).toBeFocused()
    await page.keyboard.press('Tab')
    await page.keyboard.press('Enter')
    await expect(page).toHaveURL(/\/universities$/)
  })

  test('modal: focus trapped, Esc closes and focus returns (dev gallery)', async ({ page }) => {
    await login(page, 'super_admin')
    await page.goto('/_ui')
    const opener = page.getByRole('button', { name: 'إضافة جامعة' })
    await opener.click()
    const dialog = page.getByRole('dialog', { name: 'إضافة جامعة' })
    await expect(dialog).toBeVisible()
    for (let i = 0; i < 6; i++) {
      await page.keyboard.press('Tab')
      expect(await dialog.evaluate((d) => d.contains(document.activeElement))).toBe(true)
    }
    await page.keyboard.press('Escape')
    await expect(dialog).toBeHidden()
    await expect(opener).toBeFocused()
  })

  test('drawer opens from a table row with the keyboard and closes on the backdrop', async ({
    page,
  }) => {
    await login(page, 'super_admin')
    await page.goto('/_ui')
    await page.getByRole('row', { name: /B-1045/ }).focus()
    await page.keyboard.press('Enter')
    const drawer = page.getByRole('dialog', { name: 'الدفعة B-1045' })
    await expect(drawer).toBeVisible()
    // Attached to the inline-start edge (right in RTL) once the slide-in has finished.
    await expect
      .poll(async () => {
        const box = await drawer.boundingBox()
        return Math.round(box!.x + box!.width)
      })
      .toBe(1440)
    await page.mouse.click(100, 450)
    await expect(drawer).toBeHidden()
  })

  test('narrow screens: the sidebar becomes a top bar without group labels or role chip', async ({
    page,
  }) => {
    await page.setViewportSize({ width: 800, height: 900 })
    await login(page, 'super_admin')
    const box = await nav(page).boundingBox()
    expect(box!.y).toBe(0)
    expect(box!.width).toBeGreaterThan(780)
    await expect(nav(page).getByText('Super Admin')).toBeHidden()
    await expect(nav(page).getByText('نظرة عامة')).toBeHidden()
  })
})
