const { test, expect } = require('@playwright/test');
const { blockMarkup, createPageWithBlocks, createPageWithShortcode, deletePageBySlug, pageIdBySlug, wpEval } = require('./helpers');

// The Labs plugin's Pages list has a Source column that each plugin fills in for the pages it built, through the
// 'blueworx_page_source' filter. Pages built from the WSO page sections should say "WSO page"; other pages stay blank.
const SECTIONS = 'page-source-sections';
const PLAIN = 'page-source-plain';

const sourceOf = (id) => wpEval(`echo apply_filters( 'blueworx_page_source', '', ${Number(id)} );`).trim();

test.describe('Pages list Source column', () => {
  test.beforeAll(() => {
    createPageWithBlocks(SECTIONS, 'Source sections', blockMarkup('wso/section-hero', { heading: 'Hello' }));
    createPageWithShortcode(PLAIN, 'Source plain', 'Just words');
  });

  test.afterAll(() => {
    deletePageBySlug(SECTIONS);
    deletePageBySlug(PLAIN);
  });

  test('a page built from the WSO page sections is labelled "WSO page"', () => {
    expect(sourceOf(pageIdBySlug(SECTIONS))).toBe('WSO page');
  });

  test('a page without the sections keeps whatever label it already had', () => {
    expect(sourceOf(pageIdBySlug(PLAIN))).toBe('');
    expect(
      wpEval(`echo apply_filters( 'blueworx_page_source', 'Commerce page', ${Number(pageIdBySlug(PLAIN))} );`).trim()
    ).toBe('Commerce page');
  });

  test('a post that is not a page is left alone', () => {
    const id = wpEval(
      `echo wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Source post', 'post_content' => '<!-- wp:wso/section-hero /-->' ) );`
    ).trim();
    try {
      expect(sourceOf(id)).toBe('');
    } finally {
      wpEval(`wp_delete_post( ${Number(id)}, true );`);
    }
  });
});
