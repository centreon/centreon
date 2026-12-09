/* eslint-disable default-param-last */
/* eslint-disable global-require */
/* eslint-disable @typescript-eslint/no-var-requires */
/* eslint-disable no-param-reassign */

import fs from 'fs';
import path from 'path';

// An empty value, CI=0 or CI=false is a local run.
export const isCI = !/^(0|false)?$/i.test(process.env.CI ?? '');

export default (
  on: Cypress.PluginEvents,
  config: Cypress.PluginConfigOptions
): Cypress.PluginConfigOptions => {
  on('before:browser:launch', (browser, launchOptions) => {
    const width = 1920;
    const height = 1080;

    if (browser.family === 'chromium' && browser.name !== 'electron') {
      if (browser.isHeadless) {
        launchOptions.args.push('--headless=new');
      }

      // flags description : https://github.com/GoogleChrome/chrome-launcher/blob/main/docs/chrome-flags-for-tools.md
      launchOptions.args.push('--disable-gpu');
      launchOptions.args.push('--auto-open-devtools-for-tabs');
      launchOptions.args.push('--disable-extensions');
      launchOptions.args.push('--hide-scrollbars');
      launchOptions.args.push('--mute-audio');

      // force screen to be non-retina and just use our given resolution
      launchOptions.args.push('--force-device-scale-factor=1');

      launchOptions.args.push(`--window-size=${width},${height}`);
    }

    return launchOptions;
  });

  // In CI, drop the video of a spec without any failed attempt: it is not compressed nor uploaded.
  on('after:spec', (_spec, results) => {
    if (!isCI || !results?.video) {
      return;
    }

    const hasFailedAttempt = (results.tests ?? []).some((test) =>
      test.attempts.some((attempt) => attempt.state === 'failed')
    );
    const hasFailure =
      hasFailedAttempt || Boolean(results.error) || results.stats?.failures > 0;

    if (!hasFailure) {
      fs.rmSync(results.video, { force: true });
    }
  });

  on('after:run', (results) => {
    const testRetries: { [key: string]: Number } = {};
    if ('runs' in results) {
      results.runs.forEach((run) => {
        run.tests.forEach((test) => {
          console.log(test)
          if (test.attempts && test.attempts.length > 1 && test.state === 'passed') {
            const testTitle = test.title.join(' > '); // Convert the array to a string
            testRetries[testTitle] = test.attempts.length - 1;
          }
        });
      });
    }

    // Save the testRetries object in the results directory of the consuming
    // e2e project, wherever this package is installed.
    const resultsDirectory = path.join(config.projectRoot, 'results');
    fs.mkdirSync(resultsDirectory, { recursive: true });

    fs.writeFileSync(
      path.join(resultsDirectory, 'retries.json'),
      JSON.stringify(testRetries, null, 2)
    );
  });

  return config;
};
