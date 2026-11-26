const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const os = require('os');
const { execFileSync } = require('child_process');
const { createPageWithBlocks, blockMarkup, deletePageBySlug } = require('./helpers');

const SLUG = 'blocks-foundation-test';

test.describe('Section block foundation', () => {
  test.beforeAll(() => {
    createPageWithBlocks(
      SLUG,
      'Blocks foundation test',
      blockMarkup('wso/section-hero', { heading: 'Foundation test' })
    );
  });

  test.afterAll(() => {
    deletePageBySlug(SLUG);
  });

  test('section spans the viewport inside a narrow container', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(`/${SLUG}/`);
    const box = await page.locator('.wp-block-wso-section-hero').boundingBox();
    expect(Math.round(box.x)).toBe(0);
    expect(Math.round(box.width)).toBe(
      await page.evaluate(() => document.documentElement.clientWidth)
    );
  });

  test('named styles reach the block and nothing else', async ({ page }) => {
    await page.goto(`/${SLUG}/`);
    const inBlock = await page
      .locator('.wp-block-wso-section-hero')
      .evaluate((el) => getComputedStyle(el).getPropertyValue('--color-primary').trim());
    const onBody = await page.evaluate(() =>
      getComputedStyle(document.body).getPropertyValue('--color-primary').trim()
    );
    expect(inBlock).not.toBe('');
    expect(onBody).toBe('');
  });

  test('the built zip carries the blocks folder', async () => {
    const out = fs.mkdtempSync(path.join(os.tmpdir(), 'wso-zip-'));
    execFileSync('bash', ['bin/build-zip.sh', out], { cwd: path.join(__dirname, '..') });
    const zip = fs.readdirSync(out).find((f) => f.endsWith('.zip'));
    const entries = execFileSync('unzip', ['-Z1', path.join(out, zip)], { encoding: 'utf8' })
      .split('\n')
      .map((s) => s.trim());
    fs.rmSync(out, { recursive: true, force: true });
    expect(entries).toContain('blueworx-client-wso/blocks/tokens.css');
    expect(entries).toContain('blueworx-client-wso/assets/theme-names.css');
    expect(entries).toContain('blueworx-client-wso/blueworx-page-lock/blueworx-page-lock.php');
    expect(entries).toContain('blueworx-client-wso/blueworx-page-lock/v1/Lock.php');
    expect(entries).toContain('blueworx-client-wso/blocks/shared/section.css');
    expect(entries).toContain('blueworx-client-wso/blocks/shared/editor.js');
    expect(entries).toContain('blueworx-client-wso/blocks/patterns/event-management.php');
    expect(entries).toContain('blueworx-client-wso/blocks/section-options/option.php');
    expect(entries).toContain('blueworx-client-wso/assets/images/products/hero.jpg');
  });
});
