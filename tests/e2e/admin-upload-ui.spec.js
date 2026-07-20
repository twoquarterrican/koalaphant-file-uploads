import { expect, test } from '@playwright/test';

test('admin can open the upload bones and preview the normalized slug', async ({ page }) => {
  await page.goto('/wp-login.php');
  await page.getByLabel('Username or Email Address').fill('admin');
  await page.locator('#user_pass').fill('password');
  await page.getByRole('button', { name: 'Log In' }).click();
  await page.goto('/wp-admin/upload.php?page=gallery-uploads');

  await expect(page.getByRole('heading', { name: 'Gallery uploads' })).toBeVisible();
  await page.getByLabel('Gallery name').fill('Smith Family — July 2026');
  await expect(page.locator('#gallery-slug')).toHaveText('smith-family-july-2026');
  await expect(page.getByText('Upload the original ZIP directly to private S3')).toBeVisible();
});
