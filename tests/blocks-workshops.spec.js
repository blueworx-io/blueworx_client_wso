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
          'post_content' => '<!-- wp:srfm/input {"block_id":"wsorg01","label":"Organisation"} /--><!-- wp:srfm/email {"block_id":"wsmail1","label":"Email"} /--><!-- wp:srfm/phone {"block_id":"wsphon1","label":"Phone"} /--><!-- wp:srfm/textarea {"block_id":"wstext1","label":"Message"} /-->',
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

  test('design: labels are 14px, the message box has 24px corners, and the dialling code can be read', async ({ page }) => {
    await page.goto(`/${slug}/`);
    const form = page.locator(`${sel('request')} .wso-request__form`);
    const code = form.locator('.iti__selected-dial-code');
    await expect(code).toHaveText(/^\+\d+$/);
    await expect(code).toHaveCSS('color', 'rgb(255, 255, 255)');
    await expect(form.locator('.srfm-block-label').first()).toHaveCSS('font-size', '14px');
    await expect(form.locator('textarea')).toHaveCSS('border-top-left-radius', '24px');
    await expect(form.locator('input[type="email"]')).toHaveCSS('height', '55px');
  });
});

// The whole page, made from the registered pattern, measured against the design
// (Figma file 2T8kLnGHB3NBbhyngS0YPJ, page "Workshops", at 1440, 768 and 375 wide).
test.describe('Workshops page design', () => {
  const slug = 'blocks-ws-design';

  test.beforeAll(() => {
    const content = Buffer.from(
      wpEval(
        `$p = WP_Block_Patterns_Registry::get_instance()->get_registered( 'wso/page-workshops' ); echo base64_encode( $p['content'] );`
      ).trim(),
      'base64'
    ).toString('utf8');
    createPageWithBlocks(slug, 'WS design', content);
  });

  test.afterAll(() => deletePageBySlug(slug));

  const open = async (page, width) => {
    await page.setViewportSize({ width, height: 900 });
    await page.goto(`/${slug}/`);
  };

  // The text size of the first match of each selector, in pixels.
  const sizes = (page, selectors) =>
    page.evaluate((list) => list.map((s) => parseFloat(getComputedStyle(document.querySelector(s)).fontSize)), selectors);

  const bands = (page) =>
    page.evaluate(() =>
      Object.fromEntries(
        ['intro', 'catalogue', 'addons', 'process', 'testimonials', 'request', 'related'].map((key) => {
          const cs = getComputedStyle(document.querySelector(`.wso-${key}`));
          return [key, `${cs.paddingTop} ${cs.borderBottomWidth}`];
        })
      )
    );

  const bandsOf = (pad) => ({
    ...Object.fromEntries(['intro', 'catalogue', 'addons', 'process', 'testimonials', 'request'].map((k) => [k, `${pad} 5px`])),
    related: '64px 5px',
  });

  const HEADINGS = ['.wso-catalogue__heading', '.wso-addons__heading', '.wso-process__heading', '.wso-request__heading'];
  const SUBHEADINGS = ['.wso-intro__heading', '.wso-programme__heading', '.wso-catalogue__number'];

  test('design: the hero is the large one, with both buttons 53px tall', async ({ page }) => {
    await open(page, 1440);
    const r = await page.evaluate(() => {
      const hero = document.querySelector('.wso-hero').getBoundingClientRect();
      const buttons = [...document.querySelectorAll('.wso-hero .wso-button')];
      return {
        height: Math.round(hero.height),
        below: Math.round(hero.bottom - document.querySelector('.wso-hero__buttons').getBoundingClientRect().bottom),
        gap: Math.round(buttons[0].getBoundingClientRect().top - document.querySelector('.wso-hero__text').getBoundingClientRect().bottom),
        buttons: buttons.map((b) => `${Math.round(b.getBoundingClientRect().height)} ${getComputedStyle(b).fontWeight}`),
      };
    });
    expect(r).toEqual({ height: 565, below: 69, gap: 16, buttons: ['53 400', '53 400'] });
  });

  for (const [width, pad, heading, subheading] of [
    [1440, '128px', 48, 36],
    [768, '96px', 40, 32],
    [375, '64px', 32, 28],
  ]) {
    test(`design: spacing and heading sizes at ${width}`, async ({ page }) => {
      await open(page, width);
      expect(await bands(page)).toEqual(bandsOf(pad));
      expect(await sizes(page, HEADINGS)).toEqual(HEADINGS.map(() => heading));
      expect(await sizes(page, SUBHEADINGS)).toEqual(SUBHEADINGS.map(() => subheading));
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    });
  }

  test('design: the intro is 600px of heading beside 520px of text', async ({ page }) => {
    await open(page, 1440);
    const r = await page.evaluate(() => {
      const w = (s) => Math.round(document.querySelector(s).getBoundingClientRect().width);
      return { heading: w('.wso-intro__heading'), side: w('.wso-intro__side'), tag: Math.round(document.querySelector('.wso-intro__tags li').getBoundingClientRect().height) };
    });
    expect(r).toEqual({ heading: 600, side: 520, tag: 42 });
    expect(await sizes(page, ['.wso-intro__tags li', '.wso-intro__text'])).toEqual([14, 14]);
  });

  test('design: workshop cards are 373px wide, 40px apart, and the facts follow the summary', async ({ page }) => {
    await open(page, 1440);
    const r = await page.evaluate(() => {
      const cards = [...document.querySelectorAll('.wso-catalogue__card')];
      const box = (el) => el.getBoundingClientRect();
      return {
        width: Math.round(box(cards[0]).width),
        across: Math.round(box(cards[1]).left - box(cards[0]).right),
        facts: cards.map((c) => Math.round(box(c.querySelector('.wso-catalogue__details')).top - box(c.querySelector('.wso-catalogue__summary')).bottom)),
        buttons: cards.map((c) => Math.round(box(c.querySelector('.wso-button')).height)),
        lastRule: getComputedStyle(cards[0].querySelector('.wso-catalogue__details')).borderBottomWidth,
        intro: Math.round(box(document.querySelector('.wso-catalogue__text')).width),
      };
    });
    expect(r).toEqual({ width: 373, across: 40, facts: [16, 16, 16, 16, 16], buttons: [53, 53, 53, 53, 53], lastRule: '0px', intro: 340 });
    expect(await sizes(page, ['.wso-catalogue__title', '.wso-catalogue__summary', '.wso-catalogue__detail dt', '.wso-catalogue__note', '.wso-catalogue__price'])).toEqual([22, 14, 12, 12, 16]);
  });

  test('design: the add-ons list is 560px wide with no rule above it', async ({ page }) => {
    await open(page, 1440);
    const r = await page.evaluate(() => {
      const list = document.querySelector('.wso-addons__list');
      return { width: Math.round(list.getBoundingClientRect().width), rule: getComputedStyle(list).borderTopWidth, tick: Math.round(document.querySelector('.wso-addons__marker').getBoundingClientRect().width) };
    });
    expect(r).toEqual({ width: 560, rule: '0px', tick: 14 });
    expect(await sizes(page, ['.wso-addons__text', '.wso-addons__note', '.wso-addons__title', '.wso-addons__item-text'])).toEqual([16, 14, 18, 14]);
  });

  test('design: the programme photo is square-cut, 36% of the width, with blue ticks', async ({ page }) => {
    await open(page, 1440);
    const r = await page.evaluate(() => {
      const q = (s) => document.querySelector(s);
      return {
        photo: Math.round(q('.wso-programme__media').getBoundingClientRect().width),
        cut: getComputedStyle(q('.wso-programme__image')).clipPath,
        tick: getComputedStyle(q('.wso-programme__ticks li'), '::before').color,
        text: Math.round(q('.wso-programme__text').getBoundingClientRect().width),
        left: Math.round(q('.wso-programme__text').getBoundingClientRect().left),
        rule: getComputedStyle(q('.wso-programme')).borderBottomWidth,
      };
    });
    expect(r).toEqual({ photo: 518, cut: 'none', tick: 'rgb(35, 170, 255)', text: 760, left: 550, rule: '5px' });
  });

  test('design: booking steps and testimonials sit in equal columns', async ({ page }) => {
    await open(page, 1440);
    const widths = (s) => page.locator(s).evaluateAll((els) => els.map((e) => Math.round(e.getBoundingClientRect().width)));
    expect(await widths('.wso-process__step')).toEqual([373, 373, 373]);
    expect(await widths('.wso-testimonials__column')).toEqual([560, 560]);
    expect(
      await sizes(page, ['.wso-process__title', '.wso-process__text', '.wso-testimonials__quote--featured p', '.wso-testimonials__more p', '.wso-testimonials__more .wso-testimonials__name', '.wso-testimonials__role'])
    ).toEqual([18, 14, 28, 14, 14, 12]);
  });

  test('design: the links to other pages are the small ones on this page only', async ({ page }) => {
    await open(page, 1440);
    expect(await sizes(page, ['.wso-related__title', '.wso-related__text'])).toEqual([18, 14]);
    const widths = await page.locator('.wso-related__item').evaluateAll((els) => els.map((e) => Math.round(e.getBoundingClientRect().width)));
    expect(widths).toEqual([434, 434]);
    // The slanted panel behind the form keeps its shape however tall the form is.
    expect(await page.evaluate(() => getComputedStyle(document.querySelector('.wso-request'), '::before').height)).toBe('469px');

    const alone = 'blocks-ws-related-alone';
    createPageWithBlocks(alone, 'WS related alone', blockMarkup('wso/section-related', { label: 'Also', items: [{ title: 'Appraisals', text: 'Words', url: '/appraisals/' }] }));
    try {
      await page.goto(`/${alone}/`);
      expect(await sizes(page, ['.wso-related__title'])).toEqual([26]);
    } finally {
      deletePageBySlug(alone);
    }
  });
});
