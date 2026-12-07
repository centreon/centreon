/* eslint-disable @typescript-eslint/no-unused-vars */
/* eslint-disable import/extensions */
/* eslint-disable import/no-unresolved */

import { execSync } from 'child_process';

import { defineConfig } from 'cypress';
import installLogsPrinter from 'cypress-terminal-report/src/installLogsPrinter';
import { config as configDotenv } from 'dotenv';

import esbuildPreprocessor from './esbuild-preprocessor';
import plugins from './plugins';
import tasks from './tasks';

interface ConfigurationOptions {
  cypressFolder?: string;
  env?: Record<string, unknown>;
  envFile?: string;
  isDevelopment?: boolean;
  specPattern: string;
}

export default ({
  specPattern,
  cypressFolder,
  isDevelopment,
  env,
  envFile
}: ConfigurationOptions): Cypress.ConfigOptions => {
  if (envFile) {
    configDotenv({ path: envFile });
  }

  const resultsFolder = `${cypressFolder || '.'}/results`;

  const webImageVersion = execSync('git rev-parse --abbrev-ref HEAD')
    .toString('utf8')
    .replace(/[\n\r\s]+$/, '');

  const defaults: Record<string, unknown> = {
    DATABASE_IMAGE: 'bitnamilegacy/mariadb:11.8',
    OPENID_IMAGE_VERSION: process.env.MAJOR || '24.04',
    SAML_IMAGE_VERSION: process.env.MAJOR || '24.04',
    STABILITY: 'unstable',
    TARGET_STABILITY: 'unstable',
    WEB_IMAGE_OS: 'alma9',
    WEB_IMAGE_VERSION: webImageVersion
  };

  // CYPRESS_<NAME> variables (CI, local runs) keep overriding the defaults.
  // Only known names: exposed values are readable from the browser.
  const exposedNames = [
    ...Object.keys(defaults),
    'IS_CLOUD',
    'MYSQL_DB_CONFIGURATION',
    'MYSQL_DB_STORAGE'
  ];
  const cypressVariables = Object.fromEntries(
    exposedNames
      .filter((name) => process.env[`CYPRESS_${name}`] !== undefined)
      .map((name) => {
        const value = process.env[`CYPRESS_${name}`] as string;

        return [
          name,
          ['true', 'false'].includes(value) ? value === 'true' : value
        ];
      })
  );

  return defineConfig({
    chromeWebSecurity: false,
    defaultCommandTimeout: 20000,
    downloadsFolder: `${resultsFolder}/downloads`,
    e2e: {
      excludeSpecPattern: ['*.js', '*.ts', '*.md'],
      fixturesFolder: 'fixtures',
      reporter: require.resolve('cypress-multi-reporters'),
      reporterOptions: {
        configFile: `${__dirname}/reporter-config.js`
      },
      setupNodeEvents: async (cypressOn, config) => {
        const on = require('cypress-on-fix')(cypressOn)
        installLogsPrinter(on, {
          commandTrimLength: 5000,
          defaultTrimLength: 5000,
        });
        on("task", {
          logVersion(message) {
            console.log(`[LOG]: ${message}`);
            return null;
          },
        });
        // --env and cypress.env.json values only land in env: keep them
        // overriding the known names, unless set explicitly with --expose.
        const { resolved } = config as unknown as {
          resolved: Record<string, Record<string, { from: string }>>;
        };
        exposedNames.forEach((name) => {
          const envSource = resolved.env?.[name]?.from;
          if (
            (envSource === 'cli' || envSource === 'envFile') &&
            resolved.expose?.[name]?.from !== 'cli'
          ) {
            const value = config.env[name];
            // Cypress turns numeric strings into numbers: keep them as strings,
            // like CYPRESS_<NAME> values.
            config.expose[name] =
              typeof value === 'number' ? String(value) : value;
          }
        });
        await esbuildPreprocessor(on, config);
        tasks(on);

        return plugins(on, config);
      },
      specPattern,
      supportFile: 'support/e2e.{js,jsx,ts,tsx}',
      testIsolation: true,
    },
    env: { ...env },
    expose: { ...defaults, ...cypressVariables },
    requestTimeout: 20000,
    retries: {
      openMode: 0,
      runMode: process.env.CI ? 2 : 0
    },
    screenshotsFolder: `${resultsFolder}/screenshots`,
    // Ensure previous run assets are removed to avoid accumulation
    trashAssetsBeforeRuns: true,
    video: true,
    // Keep files small in CI, but fast locally
    videoCompression: process.env.CI ? 32 : 0,
    videosFolder: `${resultsFolder}/videos`,
    viewportHeight: 1080,
    viewportWidth: 1920
  });
};
