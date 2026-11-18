const { test, expect } = require('@playwright/test');
const { createPageWithBlocks, deletePageBySlug, wpEval } = require('./helpers');

// Headless Chromium hides scrollbars; Windows Chrome, Edge and Firefox do not. This file runs a
// browser that shows them (a launch option, so it has to be set for the whole file).
test.use({ launchOptions: { ignoreDefaultArgs: ['--hide-scrollbars'] } });

function patternContent(name) {
  const b64 = wpEval(
    `$p = WP_Block_Patterns_Registry::get_instance()->get_registered( ${JSON.stringify(name)} ); echo $p ? base64_encode( $p['content'] ) : '';`
  ).trim();
  if (!b64) {
    throw new Error(`Pattern ${name} is not registered`);
  }
  return Buffer.from(b64, 'base64').toString('utf8');
}

test.describe('desktop browsers that show scrollbars', () => {
  const PAGES_WITH_BARS = [
    { slug: 'blocks-page-bars-em', pattern: 'wso/page-event-management' },
    { slug: 'blocks-page-bars-ap', pattern: 'wso/page-appraisals' },
    { slug: 'blocks-page-bars-ws', pattern: 'wso/page-workshops' },
  ];
  test.beforeAll(() => {
    for (const p of PAGES_WITH_BARS) {
      deletePageBySlug(p.slug);
      createPageWithBlocks(p.slug, p.slug, patternContent(p.pattern));
    }
  });
  test.afterAll(() => PAGES_WITH_BARS.forEach((p) => deletePageBySlug(p.slug)));

  for (const p of PAGES_WITH_BARS) {
    test(`no sideways scrolling, and the text stays centred (${p.pattern})`, async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto(`/${p.slug}/`);
      const r = await page.evaluate(() => {
        const html = document.documentElement;
        // Even a script cannot shift the page sideways.
        window.scrollTo(200, window.scrollY);
        const shifted = window.scrollX;
        const inner = document.querySelector('.wp-block-wso-section-related .wso-section__inner').getBoundingClientRect();
        return {
          verticalBar: window.innerWidth - html.clientWidth,
          horizontalBar: window.innerHeight - html.clientHeight,
          scrollWidth: html.scrollWidth,
          clientWidth: html.clientWidth,
          innerCentre: (inner.left + inner.right) / 2,
          shifted,
        };
      });
      // The page is long, so a real scrollbar is showing: otherwise this test would prove nothing.
      expect(r.verticalBar).toBeGreaterThan(0);
      expect(r.scrollWidth).toBeLessThanOrEqual(r.clientWidth);
      expect(r.horizontalBar).toBe(0);
      expect(r.shifted).toBe(0);
      // The content is centred on what can be seen, not on a box that runs under the scrollbar.
      expect(Math.abs(r.innerCentre - r.clientWidth / 2)).toBeLessThanOrEqual(1);
    });
  }
});
