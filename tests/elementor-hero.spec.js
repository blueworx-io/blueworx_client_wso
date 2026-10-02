const { test, expect } = require('@playwright/test');
const {
  activateElementor,
  deactivateElementor,
  createElementorPage,
  deletePageBySlug,
} = require('./helpers');

// The home page hero, as an Elementor widget. The page is built the way the
// editor saves one, then visited the way a visitor meets it — so this proves
// Elementor finds the widget and renders it, not just that the PHP compiles.
//
// No real video is uploaded: what is under test is how the player is set up
// (looping, muted, no controls), which the browser reports from the markup
// whether or not the file behind it plays.

const SLUG = 'elementor-hero-test';
const ASSETS = '/wp-content/plugins/blueworx-client-wso/assets/images';

const SETTINGS = {
  video: { url: '/wp-content/uploads/hero-test.mp4', id: '' },
  poster: { url: `${ASSETS}/strategy-hero.jpg`, id: '' },
  heading: 'World Class Officiating Education Trusted By World Squash, And The PSA.',
  button_1_text: 'Start your journey',
  button_1_link: { url: '/start/' },
  button_2_text: 'Explore courses',
  button_2_link: { url: '' },
  founded_label: 'Founded by',
  logos: [
    { _id: 'l1', logo: { url: `${ASSETS}/strategy-tick.svg`, id: '' }, name: 'PSA Squash Tour' },
    { _id: 'l2', logo: { url: `${ASSETS}/strategy-tick-alt.svg`, id: '' }, name: 'World Squash' },
  ],
};

test.describe('WSO Hero Elementor widget', () => {
  test.beforeAll(() => {
    // The first run downloads Elementor, which is slow on a cold connection.
    test.setTimeout(300_000);
    activateElementor();
    createElementorPage(SLUG, 'Elementor hero test', 'wso-hero', SETTINGS);
  });

  test.afterAll(() => {
    deletePageBySlug(SLUG);
    deactivateElementor();
  });

  test('renders the heading, buttons and founding logos', async ({ page }) => {
    await page.goto(`/${SLUG}/`);

    const hero = page.locator('.bwhero');
    await expect(hero).toBeVisible();
    await expect(hero.locator('h1')).toHaveText(SETTINGS.heading);

    const start = hero.getByRole('link', { name: 'Start your journey' });
    await expect(start).toHaveAttribute('href', '/start/');

    await expect(hero.locator('.bwhero__founders-label')).toHaveText('Founded by');
    await expect(hero.getByRole('img', { name: 'PSA Squash Tour' })).toBeVisible();
    await expect(hero.getByRole('img', { name: 'World Squash' })).toBeVisible();
  });

  test('keeps the heading in the capitals it was typed in, whatever the theme says', async ({ page }) => {
    await page.goto(`/${SLUG}/`);
    // The live site's theme (UiCore) sets every h1 to uppercase from its
    // typography settings. The harness theme does not, so stand that rule in.
    await page.addStyleTag({ content: 'h1 { text-transform: uppercase; }' });

    const transform = await page
      .locator('.bwhero__title')
      .evaluate((el) => getComputedStyle(el).textTransform);
    expect(transform).toBe('none');
  });

  test('a button without a link is left out rather than shipped dead', async ({ page }) => {
    await page.goto(`/${SLUG}/`);

    const hero = page.locator('.bwhero');
    await expect(hero).toBeVisible();
    await expect(hero.locator('.bwhero__btn')).toHaveCount(1);
    await expect(hero.getByText('Explore courses')).toHaveCount(0);
  });

  test('the video loops, muted, inline, with no controls', async ({ page }) => {
    await page.goto(`/${SLUG}/`);

    const player = await page.locator('.bwhero__video').evaluate((v) => ({
      autoplay: v.autoplay,
      muted: v.muted,
      loop: v.loop,
      playsInline: v.playsInline,
      controls: v.controls,
      src: v.querySelector('source')?.getAttribute('src'),
      poster: v.getAttribute('poster'),
    }));

    expect(player).toEqual({
      autoplay: true,
      muted: true,
      loop: true,
      playsInline: true,
      controls: false,
      src: SETTINGS.video.url,
      poster: SETTINGS.poster.url,
    });
  });

  test('shows the still image instead of the video when motion is reduced', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto(`/${SLUG}/`);

    await expect(page.locator('.bwhero__video')).toBeHidden();
    const background = await page
      .locator('.bwhero')
      .evaluate((el) => getComputedStyle(el).backgroundImage);
    expect(background).toContain('strategy-hero.jpg');
  });

  test.describe('with a YouTube video', () => {
    const YT_SLUG = 'elementor-hero-youtube-test';
    const BAD_SLUG = 'elementor-hero-youtube-bad-test';
    const YT_ID = 'AF6PPhQGOXM';

    test.beforeAll(() => {
      createElementorPage(YT_SLUG, 'Elementor hero YouTube test', 'wso-hero', {
        ...SETTINGS,
        video_source: 'youtube',
        youtube_url: `https://www.youtube.com/watch?v=${YT_ID}`,
      });
      createElementorPage(BAD_SLUG, 'Elementor hero bad YouTube test', 'wso-hero', {
        ...SETTINGS,
        video_source: 'youtube',
        youtube_url: 'https://example.com/not-youtube',
      });
    });

    test.afterAll(() => {
      deletePageBySlug(YT_SLUG);
      deletePageBySlug(BAD_SLUG);
    });

    // domcontentloaded, not load: the test reads the markup, and waiting for
    // YouTube's own player to finish loading would only make it slow and flaky.
    test('plays the YouTube video muted, looping, with no controls', async ({ page }) => {
      await page.goto(`/${YT_SLUG}/`, { waitUntil: 'domcontentloaded' });

      await expect(page.locator('.bwhero video')).toHaveCount(0);

      const src = await page.locator('.bwhero__youtube').getAttribute('src');
      const url = new URL(src);
      expect(url.origin + url.pathname).toBe(`https://www.youtube-nocookie.com/embed/${YT_ID}`);
      expect(Object.fromEntries(url.searchParams)).toMatchObject({
        autoplay: '1',
        mute: '1',
        loop: '1',
        // YouTube only loops a single video when it is also its own playlist.
        playlist: YT_ID,
        controls: '0',
        playsinline: '1',
      });
    });

    test('a link that is not YouTube shows the still image rather than a broken player', async ({ page }) => {
      await page.goto(`/${BAD_SLUG}/`, { waitUntil: 'domcontentloaded' });

      await expect(page.locator('.bwhero')).toBeVisible();
      await expect(page.locator('.bwhero__youtube')).toHaveCount(0);
    });

    test('hides the YouTube video when motion is reduced', async ({ page }) => {
      await page.emulateMedia({ reducedMotion: 'reduce' });
      await page.goto(`/${YT_SLUG}/`, { waitUntil: 'domcontentloaded' });

      await expect(page.locator('.bwhero')).toBeVisible();
      await expect(page.locator('.bwhero__youtube')).toHaveCount(1);
      await expect(page.locator('.bwhero__youtube')).toBeHidden();
    });
  });

  test('does not scroll sideways on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`/${SLUG}/`);
    await expect(page.locator('.bwhero')).toBeVisible();

    const overflows = await page.evaluate(
      () => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1
    );
    expect(overflows).toBe(false);
  });
});
