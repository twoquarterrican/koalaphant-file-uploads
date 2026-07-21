import { expect, test } from '@playwright/test';
import { Buffer } from 'node:buffer';

test('admin can open the upload bones and preview the normalized slug', async ({ page }) => {
  await page.goto('/wp-login.php');
  await page.getByLabel('Username or Email Address').fill('admin');
  await page.locator('#user_pass').fill('password');
  await page.getByRole('button', { name: 'Log In' }).click();
  await page.goto('/wp-admin/upload.php?page=gallery-uploads');

  await expect(page.getByRole('heading', { name: 'Koalaphant files' })).toBeVisible();
  await page.getByLabel('Gallery name').fill('Smith Family — July 2026');
  await expect(page.locator('#gallery-slug')).toHaveText('smith-family-july-2026');
  await expect(page.getByAltText('Koala ready for upload')).toBeHidden();
  await page.getByLabel('Gallery ZIP').setInputFiles({
    name: 'dummy-gallery.zip',
    mimeType: 'application/zip',
    buffer: Buffer.from('PK\u0005\u0006' + '\u0000'.repeat(18)),
  });
  await expect(page.getByAltText('Koala ready for upload')).toBeHidden();
  await page.getByRole('button', { name: 'Upload and create page' }).click();
  await expect(page.getByAltText('Koala ready for upload')).toBeVisible();
  await expect(page.getByText('Upload the original ZIP directly to private S3')).toBeVisible();
});
