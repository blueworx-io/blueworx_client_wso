const { test, expect } = require('@playwright/test');
const {
  createPageWithBlocks,
  blockMarkup,
  deletePageBySlug,
  wpEval,
  activateWpOrgPlugin,
  deactivateWpOrgPlugin,
} = require('./helpers');

// The sections made for the Workshops page. Each is drawn on the server, so
// these tests read the page a visitor gets.

const EVIL = '<script>window.x=1</script>';

const INTRO = {
  eyebrow: 'Workshops',
  heading: 'WSO workshops take the guesswork out of planning and ensure your participants are <strong>informed and have the best possible preparation.</strong>',
  tagsLabel: 'Designed for',
  tags: 'REFEREES\nAPPRAISERS\n\nCOACHES',
  text: "Workshops are delivered In-Person or Online by WSO's expert referees or coaches.",
};

const CARD = {
  number: '01',
  level: 'ENTRY LEVEL',
  title: 'Calling the Shots',
  text: 'For new referees, clubs and anyone ready to start officiating.',
  details: 'Duration | TBC\nGroup size | TBC\nFormat',
  price: 'Price to be confirmed',
  buttonLabel: 'Request this workshop',
  buttonUrl: '#request',
};

const CATALOGUE = {
  anchor: 'workshops',
  eyebrow: 'Step 1',
  heading: 'CHOOSE YOUR WORKSHOP',
  text: 'Each workshop has a fixed format and price, so you know exactly what you are buying.',
  note: 'All workshops are a flat rate. Prices are + VAT in the UK.',
  items: [CARD, { ...CARD, number: '02', level: 'CORE', title: 'Match Management', details: 'Duration | Half day' }],
};

const ADDONS = {
  eyebrow: 'Step 2',
  heading: 'ADD WHAT YOU NEED',
  text: 'Make any workshop fit your group.',
  note: 'Add-on prices to be confirmed.',
  items: [
    { title: 'Appraising', text: 'Official WSO appraisals for participants alongside the workshop.' },
    { title: 'Follow-up mentoring session', text: 'A check-in after the workshop to turn learning into practice.' },
  ],
  moreTitle: 'Something else in mind?',
  moreText: 'Tell us in your enquiry and we will price it with you.',
};

const PROGRAMME = {
  anchor: 'custom-programme',
  eyebrow: 'Custom programme',
  heading: 'NEED A PROGRAMME BUILT AROUND YOU?',
  text: 'WSO training activities are developed for the referee, the player, and the coach.',
  ticks: 'Player-focused group coaching workshops\nCoach information programme\nReferee workshops',
  buttonLabel: 'Talk to us about a programme',
  buttonUrl: '#request',
  note: 'Quoted individually',
  imageId: 0,
  imageUrl: '/wp-includes/images/w-logo-blue.png',
  imageAlt: 'A player diving for the ball',
};

const PROCESS = {
  eyebrow: 'Booking',
  heading: 'HOW BOOKING WORKS',
  steps: [
    { title: 'Choose a workshop and any add-ons', text: 'Pick the workshop that fits your group.' },
    { title: 'Send your enquiry', text: 'Tell us about your group, dates and location.' },
    { title: 'WSO confirms and delivers', text: 'WSO confirms the details with you.' },
  ],
};

const TESTIMONIALS = {
  eyebrow: "From the clubs we've worked with",
  quotes: [
    { quote: 'Our club members really enjoyed the inclusive nature of the course.', name: 'Northern Rebound', role: '', imageId: 0, imageUrl: '/wp-includes/images/w-logo-blue.png', imageAlt: 'Northern Rebound logo' },
    { quote: 'This course was a fantastic educational experience.', name: 'Josh Taylor', role: 'Director of Squash, Bee Squash', imageId: 0, imageUrl: '/wp-includes/images/w-logo-blue.png', imageAlt: '' },
    { quote: 'It was a great event.', name: 'Voorzitter', role: 'Victoria Squash', imageId: 0, imageUrl: '', imageAlt: '' },
    { quote: 'The workshop was generally very well received.', name: 'Gabor Bary', role: 'CEO, City Squash Club', imageId: 0, imageUrl: '', imageAlt: '' },
  ],
};

const REQUEST = {
  anchor: 'request',
  eyebrow: 'Next step',
  heading: 'REQUEST A WORKSHOP',
  text: 'Tell us which workshop you would like and any add-ons.',
  formId: 0,
  buttonLabel: 'Enquire now',
  buttonUrl: '/contact/',
};

const SECTIONS = {
  intro: ['wso/section-intro', INTRO],
  catalogue: ['wso/section-catalogue', CATALOGUE],
  addons: ['wso/section-addons', ADDONS],
  programme: ['wso/section-programme', PROGRAMME],
  process: ['wso/section-process', PROCESS],
  testimonials: ['wso/section-testimonials', TESTIMONIALS],
  request: ['wso/section-request', REQUEST],
};

// Every string, including those inside list items, replaced with a script.
function evilOf(value) {
  if (typeof value === 'string') return EVIL;
  if (Array.isArray(value)) return value.map(evilOf);
  if (value && typeof value === 'object') {
    return Object.fromEntries(Object.entries(value).map(([k, v]) => [k, /url$/i.test(k) ? v : evilOf(v)]));
  }
  return value;
}

const slugOf = (key, kind = '') => `blocks-ws-${key}${kind ? `-${kind}` : ''}`;
const sel = (key) => `.wp-block-wso-section-${key}`;

test.describe('Workshops page sections', () => {
  test.beforeAll(() => {
    for (const [key, [name, words]] of Object.entries(SECTIONS)) {
      createPageWithBlocks(slugOf(key), `WS ${key}`, blockMarkup(name, words));
      createPageWithBlocks(slugOf(key, 'blank'), `WS ${key} blank`, blockMarkup(name, {}));
      createPageWithBlocks(slugOf(key, 'evil'), `WS ${key} evil`, blockMarkup(name, evilOf(words)));
    }
  });

  test.afterAll(() => {
    for (const key of Object.keys(SECTIONS)) {
      ['', 'blank', 'evil'].forEach((kind) => deletePageBySlug(slugOf(key, kind)));
    }
  });

  for (const key of Object.keys(SECTIONS)) {
    test(`${key}: draws nothing when every field is empty`, async ({ page }) => {
      await page.goto(`/${slugOf(key, 'blank')}/`);
      await expect(page.locator(sel(key))).toHaveCount(0);
    });

    test(`${key}: shows typed markup as text and runs no script`, async ({ page }) => {
      await page.goto(`/${slugOf(key, 'evil')}/`);
      await expect(page.locator(sel(key))).toHaveCount(1);
      await page.evaluate(() => new Promise((r) => setTimeout(r, 200)));
      expect(await page.evaluate(() => window.x)).toBeUndefined();
    });
  }

  test('intro: heading, tags one per line, and the text beside them', async ({ page }) => {
    await page.goto(`/${slugOf('intro')}/`);
    const s = page.locator(sel('intro'));
    await expect(s.locator('h2')).toContainText('WSO workshops take the guesswork');
    await expect(s.locator('h2 strong')).toHaveText('informed and have the best possible preparation.');
    await expect(s.locator('.wso-intro__tags-label')).toHaveText('Designed for');
    await expect(s.locator('.wso-intro__tags li')).toHaveText(['REFEREES', 'APPRAISERS', 'COACHES']);
    await expect(s.locator('.wso-intro__text')).toContainText('expert referees or coaches');
  });

  test('catalogue: a card per workshop, with its details, price and button', async ({ page }) => {
    await page.goto(`/${slugOf('catalogue')}/`);
    const s = page.locator(sel('catalogue'));
    await expect(s).toHaveAttribute('id', 'workshops');
    const cards = s.locator('.wso-catalogue__card');
    await expect(cards).toHaveCount(2);
    const first = cards.first();
    await expect(first.locator('.wso-catalogue__number')).toHaveText('01');
    await expect(first.locator('.wso-catalogue__level')).toHaveText('ENTRY LEVEL');
    await expect(first.locator('h3')).toHaveText('Calling the Shots');
    await expect(first.locator('.wso-catalogue__details dt')).toHaveText(['Duration', 'Group size', 'Format']);
    // A line without "|" is a label with no value.
    await expect(first.locator('.wso-catalogue__details dd')).toHaveText(['TBC', 'TBC', '']);
    await expect(first.locator('.wso-catalogue__price')).toHaveText('Price to be confirmed');
    await expect(first.locator('a.wso-button')).toHaveAttribute('href', '#request');
    await expect(cards.nth(1).locator('.wso-catalogue__details dd')).toHaveText(['Half day']);
    await expect(s.locator('.wso-catalogue__note')).toHaveText(CATALOGUE.note);
  });

  test('add-ons: a row per add-on, then the "something else" row', async ({ page }) => {
    await page.goto(`/${slugOf('addons')}/`);
    const s = page.locator(sel('addons'));
    await expect(s.locator('.wso-addons__item')).toHaveCount(3);
    await expect(s.locator('.wso-addons__item h3')).toHaveText(['Appraising', 'Follow-up mentoring session', 'Something else in mind?']);
    await expect(s.locator('.wso-addons__item--more')).toHaveCount(1);
    await expect(s.locator('.wso-addons__note')).toHaveText('Add-on prices to be confirmed.');
  });

  test('programme: words, ticks, outlined button, note and photo', async ({ page }) => {
    await page.goto(`/${slugOf('programme')}/`);
    const s = page.locator(sel('programme'));
    await expect(s).toHaveAttribute('id', 'custom-programme');
    await expect(s.locator('h2')).toHaveText(PROGRAMME.heading);
    await expect(s.locator('.wso-programme__ticks li')).toHaveCount(3);
    await expect(s.locator('a.wso-button--outline')).toHaveAttribute('href', '#request');
    await expect(s.locator('.wso-programme__note')).toHaveText('Quoted individually');
    await expect(s.locator('img')).toHaveAttribute('alt', PROGRAMME.imageAlt);
  });

  test('process: numbered steps in order', async ({ page }) => {
    await page.goto(`/${slugOf('process')}/`);
    const s = page.locator(sel('process'));
    const steps = s.locator('ol > li');
    await expect(steps).toHaveCount(3);
    await expect(steps.locator('.wso-process__number')).toHaveText(['1', '2', '3']);
    await expect(steps.locator('h3')).toHaveText(PROCESS.steps.map((x) => x.title));
  });

  test('testimonials: the first quote is featured, logos only where given', async ({ page }) => {
    await page.goto(`/${slugOf('testimonials')}/`);
    const s = page.locator(sel('testimonials'));
    const quotes = s.locator('figure.wso-testimonials__quote');
    await expect(quotes).toHaveCount(4);
    await expect(quotes.first()).toHaveClass(/wso-testimonials__quote--featured/);
    await expect(quotes.first().locator('blockquote')).toContainText('inclusive nature');
    await expect(quotes.first().locator('img')).toHaveAttribute('alt', 'Northern Rebound logo');
    await expect(quotes.nth(1).locator('.wso-testimonials__role')).toHaveText('Director of Squash, Bee Squash');
    await expect(quotes.nth(3).locator('img')).toHaveCount(0);
    await expect(quotes.nth(3).locator('.wso-testimonials__name')).toHaveText('Gabor Bary');
  });

  test('request: with no form chosen, shows the fallback button and no shortcode', async ({ page }) => {
    await page.goto(`/${slugOf('request')}/`);
    const s = page.locator(sel('request'));
    await expect(s).toHaveAttribute('id', 'request');
    await expect(s.locator('h2')).toHaveText('REQUEST A WORKSHOP');
    await expect(s.locator('a.wso-button')).toHaveAttribute('href', '/contact/');
    await expect(page.locator('body')).not.toContainText('[sureforms');
  });

  test('request: with a form ID but SureForms off, still shows the fallback button', async ({ page }) => {
    const slug = slugOf('request', 'noplugin');
    createPageWithBlocks(slug, 'WS request no plugin', blockMarkup('wso/section-request', { ...REQUEST, formId: 99 }));
    try {
      await page.goto(`/${slug}/`);
      await expect(page.locator(`${sel('request')} a.wso-button`)).toHaveCount(1);
      await expect(page.locator('body')).not.toContainText('[sureforms');
    } finally {
      deletePageBySlug(slug);
    }
  });
});

test.describe('Request section with SureForms', () => {
  const slug = 'blocks-ws-request-sureforms';
  let formId = 0;

  test.beforeAll(() => {
    test.setTimeout(300000);
    activateWpOrgPlugin('sureforms', 'sureforms/sureforms.php');
    formId = parseInt(
      wpEval(
        `$id = wp_insert_post( array(
          'post_type'    => 'sureforms_form',
          'post_status'  => 'publish',
          'post_title'   => 'Workshop request',
          'post_content' => '<!-- wp:srfm/input {"block_id":"wsorg01","label":"Organisation"} /--><!-- wp:srfm/email {"block_id":"wsmail1","label":"Email"} /-->',
        ) );
        echo (int) $id;`
      ).trim(),
      10
    );
    createPageWithBlocks(slug, 'WS request form', blockMarkup('wso/section-request', { ...REQUEST, formId }));
  });

  test.afterAll(() => {
    deletePageBySlug(slug);
    wpEval(`wp_delete_post( ${formId}, true );`);
    deactivateWpOrgPlugin('sureforms/sureforms.php');
  });

  test('draws the chosen form in place of the fallback button', async ({ page }) => {
    expect(formId).toBeGreaterThan(0);
    await page.goto(`/${slug}/`);
    const s = page.locator(sel('request'));
    await expect(s.locator('.wso-request__form form')).toHaveCount(1);
    await expect(s.locator('.wso-request__form')).toContainText('Organisation');
    await expect(s.locator('a.wso-button')).toHaveCount(0);
  });
});
