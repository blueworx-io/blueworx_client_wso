const { test, expect } = require('@playwright/test');
const { wpEval, createPageWithShortcode, deletePageBySlug } = require('./helpers');

// The online appraisal has a price for each country tier. A visitor sees only their own, even when the
// page they are given was stored for somebody from another country. On the live site the server puts the
// visitor's country on each request; here the browser sends it.

const PAGE = 'country-prices-test';
const PLAIN = 'country-prices-none';
const PRICES = [
  { label: 'Tier 1', amount: '$100', url: '/checkout/?price=one' },
  { label: 'Tier 2', amount: '$80', url: '/checkout/?price=two' },
  { label: 'Tier 3', amount: '$50', url: '/checkout/?price=three' },
];

const options = (second) => `<!-- wp:wso/section-options ${JSON.stringify({
  heading: 'FACE TO FACE OR ONLINE',
  optionOne: { title: 'In person', prices: '$300' },
  optionTwo: { title: 'Online', costNote: 'per online appraisal', prices: PRICES, byCountry: true, buttonLabel: 'BOOK ONLINE APPRAISAL', ...second },
})} /-->`;

const from = (page, country) => page.setExtraHTTPHeaders({ 'X-Forwarded-Country': country });
const shown = (page) => page.locator('.wso-options__price-amount:visible');

test.describe('Prices by country', () => {
  test.beforeAll(() => {
    createPageWithShortcode(PAGE, 'Country prices', options({}));
    createPageWithShortcode(PLAIN, 'No country prices', options({ prices: [PRICES[0], { label: 'Tier 2', amount: '$80' }] }));
  });

  test.afterAll(() => {
    deletePageBySlug(PAGE);
    deletePageBySlug(PLAIN);
  });

  for (const [country, tier, amount, link] of [
    ['United Kingdom', 1, '$100', 'one'],
    ['South Africa', 2, '$80', 'two'],
    ['Kenya', 3, '$50', 'three'],
  ]) {
    test(`a visitor from ${country} sees only ${amount}, and a button to that checkout`, async ({ page }) => {
      await from(page, country);
      await page.goto(`/${PAGE}/`);
      await expect(page.locator('body')).toHaveClass(new RegExp(`\\btier-${tier}\\b`));
      await expect(shown(page)).toHaveText(['$300', amount]);
      const button = page.getByRole('link', { name: 'BOOK ONLINE APPRAISAL' });
      await expect(button).toHaveCount(1);
      await expect(button).toHaveAccessibleName(`BOOK ONLINE APPRAISAL Tier ${tier} ${amount}`);
      await expect(button).toHaveAttribute('href', `/checkout/?price=${link}`);
      await expect(button).not.toHaveAttribute('aria-disabled');
    });
  }

  test('a stored page made for another country is put right', async ({ page }) => {
    await from(page, 'Kenya');
    await page.route(`**/${PAGE}/`, async (route) => {
      const response = await route.fetch({ headers: { ...route.request().headers(), 'x-forwarded-country': 'United Kingdom' } });
      const body = await response.text();
      expect(body).toMatch(/<body[^>]*\btier-1\b/);
      await route.fulfill({ response, body });
    });
    await page.goto(`/${PAGE}/`);
    await expect(page.locator('body')).toHaveClass(/\btier-3\b/);
    await expect(page.locator('body')).not.toHaveClass(/\btier-1\b/);
    await expect(shown(page)).toHaveText(['$300', '$50']);
  });

  test('the checkout button waits for the visitor’s own country', async ({ page }) => {
    await from(page, 'Kenya');
    await page.route(`**/${PAGE}/`, async (route) => {
      const response = await route.fetch({ headers: { ...route.request().headers(), 'x-forwarded-country': 'United Kingdom' } });
      await route.fulfill({ response });
    });
    await page.route('**/checkout/**', (route) => route.fulfill({ contentType: 'text/html', body: 'Checkout' }));
    let answers = false;
    await page.route('**/admin-ajax.php?action=blueworx_country_tier', (route) => (answers ? route.continue() : route.abort()));

    const asked = page.waitForEvent('requestfailed');
    await page.goto(`/${PAGE}/`);
    await asked;
    const button = page.getByRole('link', { name: 'BOOK ONLINE APPRAISAL' });
    await expect(button).toHaveAttribute('aria-disabled', 'true');
    // The price on the stored page is another country's, so it is not shown.
    await expect(shown(page)).toHaveText(['$300']);
    await expect(button).toHaveAccessibleName('BOOK ONLINE APPRAISAL');
    // Nothing for "Open link in new tab" to open, and a right click does nothing.
    await expect(button).not.toHaveAttribute('href');
    const asks = [];
    page.on('request', (r) => { if (r.url().includes('blueworx_country_tier')) asks.push(r.url()); });
    await button.click({ button: 'right', force: true });
    expect(asks).toEqual([]);
    const again = page.waitForEvent('requestfailed');
    await button.click({ force: true });
    await again;
    await expect(page).toHaveURL(new RegExp(`/${PAGE}/$`));

    // The stored page is showing Tier 1. Once the site answers, the press goes to the visitor's own checkout.
    answers = true;
    await button.press('Enter');
    await expect(page).toHaveURL(/\/checkout\/\?price=three$/);
  });

  test('a link is put aside while the rest of the page is still arriving', async ({ page }) => {
    const { createServer } = require('node:http');
    await from(page, 'Kenya');
    const html = await (await page.request.get(`/${PAGE}/`)).text();
    const cut = html.indexOf('</section>', html.indexOf('data-wso-tier="3"'));
    const server = createServer((request, response) => {
      if (request.url !== '/slow/') { response.statusCode = 503; response.end(); return; }
      response.setHeader('Content-Type', 'text/html; charset=utf-8');
      response.write(html.slice(0, cut).replace(/<script[^>]*\bsrc=[^>]*><\/script>/g, ''));
    });
    await new Promise((done) => server.listen(0, '127.0.0.1', done));
    try {
      await page.goto(`http://127.0.0.1:${server.address().port}/slow/`, { waitUntil: 'commit' });
      const button = page.locator('[data-wso-tier="3"] .wso-options__buy');
      await expect(button).toHaveAttribute('aria-disabled', 'true');
      await expect(button).not.toHaveAttribute('href');
      expect(await page.evaluate(() => document.readyState)).toBe('loading');
    } finally {
      server.closeAllConnections();
      server.close();
    }
  });

  test('the price lists on the pricing pages wait for the country too', async ({ page }) => {
    const slug = 'country-price-lists';
    const list = (n) => `<div id="tier-${n}-content"><a href="/checkout/?price_id=level-${n}">Level 1, Tier ${n}</a> <a href="/about-${n}/">About</a></div>`;
    createPageWithShortcode(slug, 'Price lists', `<!-- wp:html -->${[1, 2, 3].map(list).join('')}<!-- /wp:html -->`);
    try {
      await from(page, 'Kenya');
      await page.route('**/checkout/**', (route) => route.fulfill({ contentType: 'text/html', body: 'Checkout' }));
      let answers = false;
      await page.route('**/admin-ajax.php?action=blueworx_country_tier', (route) => (answers ? route.continue() : route.abort()));
      const asked = page.waitForEvent('requestfailed');
      await page.goto(`/${slug}/`);
      await asked;
      await expect(page.locator('#tier-1-content a').first()).not.toHaveAttribute('href');
      await expect(page.locator('#tier-1-content a').last()).toHaveAttribute('href', '/about-1/');
      answers = true;
      // Another country's price only puts the page right; the visitor's own opens the checkout.
      await page.evaluate(() => document.querySelector('#tier-1-content a').click());
      await expect(page.locator('body')).toHaveClass(/\btier-3\b/);
      await expect(page).toHaveURL(new RegExp(`/${slug}/$`));
      await expect(page.locator('#tier-1-content a').first()).toHaveAttribute('href', '/checkout/?price_id=level-1');
      await page.evaluate(() => document.querySelector('#tier-3-content a').click());
      await expect(page).toHaveURL(/price_id=level-3$/);
    } finally {
      deletePageBySlug(slug);
    }
  });

  test('without the script no checkout link can be reached', async ({ browser, baseURL }) => {
    const slug = 'country-no-script';
    createPageWithShortcode(slug, 'No script', `${options({})}<!-- wp:html --><div id="tier-1-content"><a href="/checkout/?price_id=one">Level 1</a> <a href="/about/">About</a></div><!-- /wp:html -->`);
    const context = await browser.newContext({ baseURL, javaScriptEnabled: false });
    try {
      const page = await context.newPage();
      await page.goto(`/${slug}/`);
      await expect(page.locator('#tier-1-content a').first()).toBeHidden();
      await expect(page.locator('#tier-1-content a').last()).toBeVisible();
      await expect(page.locator('a.wso-options__buy[href]')).toHaveCount(0);
    } finally {
      await context.close();
      deletePageBySlug(slug);
    }
  });

  test('the answer about the visitor’s country is never stored', async ({ request }) => {
    const response = await request.get('/wp-admin/admin-ajax.php?action=blueworx_country_tier', { headers: { 'X-Forwarded-Country': 'Kenya' } });
    expect(await response.json()).toEqual({ success: true, data: { tier: 'tier-3' } });
    expect(response.headers()['cache-control']).toContain('no-cache');
  });

  test('when a tier has no price, every price stays in view', async ({ page }) => {
    await from(page, 'Kenya');
    await page.goto(`/${PLAIN}/`);
    await expect(shown(page)).toHaveText(['$300', '$100', '$80']);
    await expect(page.getByRole('link', { name: 'BOOK ONLINE APPRAISAL' })).toHaveCount(1);
  });

  test('a page without country prices asks nothing', async ({ page }) => {
    const asked = [];
    page.on('request', (r) => { if (r.url().includes('blueworx_country_tier')) asked.push(r.url()); });
    await page.goto(`/${PLAIN}/`, { waitUntil: 'networkidle' });
    expect(asked).toEqual([]);
  });

  test('the Appraisals layout shows prices by country', async () => {
    const pattern = wpEval("echo WP_Block_Patterns_Registry::get_instance()->get_registered( 'wso/page-appraisals' )['content'] ?? '';");
    expect(pattern).toContain('"byCountry":true');
    expect(pattern.match(/customer-dashboard\/checkout\/\?line_items%5B0%5D%5Bprice_id%5D=/g)).toHaveLength(3);
  });
});
