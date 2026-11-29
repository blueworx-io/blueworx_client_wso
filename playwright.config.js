// @ts-check
const { defineConfig, devices } = require('@playwright/test');

// The suite runs against a disposable real WordPress that the run provisions
// itself (PHP + SQLite — see `npm run wp:up`), never a hosted staging site.
// PLAYWRIGHT_BASE_URL points at it.
const baseURL = process.env.PLAYWRIGHT_BASE_URL || process.env.BASE_URL || 'http://127.0.0.1:8881';

module.exports = defineConfig({
  testDir: './tests',
  // Signs in once for the whole run and adds the test site's helper mu-plugin.
  globalSetup: require.resolve('./tests/global-setup.js'),
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  reporter: 'list',
  // The harness is PHP's built-in single-threaded server, and wp-admin screens
  // (the block editor especially) pull a lot of assets through it one at a
  // time. The default 30s is not enough for those on a cold cache.
  timeout: 90_000,
  // The specs sign in as an administrator and read site-wide screens. Parallel
  // workers against one WordPress make one spec's "off" another spec's "on",
  // and PHP's built-in server is single-threaded anyway.
  workers: 1,
  use: {
    baseURL,
    trace: 'on-first-retry',
  },
  projects: [
    {
      name: 'wordpress',
      use: {
        ...devices['Desktop Chrome'],
        // The support chat is on by default and is somebody else's service. Make its hosts unresolvable in the test browser
        // so no spec can reach the live service: the name does not resolve at all, so it fails at once. The
        // support chat spec answers these hosts itself.
        launchOptions: {
          args: [
            '--host-resolver-rules=MAP handover.support ~NOTFOUND, MAP *.handover.support ~NOTFOUND',
            // A web proxy would otherwise carry these requests out to the live service.
            '--proxy-bypass-list=handover.support;*.handover.support',
          ],
        },
      },
    },
  ],
});
