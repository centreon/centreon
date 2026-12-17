/* eslint-disable @typescript-eslint/no-unused-vars */
/* eslint-disable import/extensions */
/* eslint-disable import/no-unresolved */

import { execSync } from 'child_process';

import { defineConfig } from 'cypress';
import installLogsPrinter from 'cypress-terminal-report/src/installLogsPrinter';
import { config as configDotenv } from 'dotenv';

import esbuildPreprocessor from './esbuild-preprocessor';
import plugins, { isCI } from './plugins';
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
    IS_CI: isCI,
    LDAP_IMAGE_VERSION: process.env.MAJOR || '26.05',
    OPENID_IMAGE_VERSION: process.env.MAJOR || '24.04',
    SAML_IMAGE_VERSION: process.env.MAJOR || '24.04',
    STABILITY: 'unstable',
    TARGET_STABILITY: 'unstable',
    WEB_IMAGE_OS: 'alma9',
    WEB_IMAGE_VERSION: webImageVersion
  };

  // Only known names: exposed values are readable from the browser.
  const exposedNames = [
    ...Object.keys(defaults),
    'IS_CLOUD',
    'MYSQL_DB_CONFIGURATION',
    'MYSQL_DB_STORAGE'
  ];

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
        // CYPRESS_<NAME>, --env and cypress.env.json values land in env, typed
        // as Cypress.env() returned them: they override the defaults, unless
        // the name is set explicitly with --expose.
        const { resolved } = config as unknown as {
          resolved?: Record<string, Record<string, { from: string }>>;
        };
        exposedNames.forEach((name) => {
          if (
            config.env[name] !== undefined &&
            resolved?.expose?.[name]?.from !== 'cli'
          ) {
            config.expose[name] = config.env[name];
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
    expose: defaults,
    requestTimeout: 20000,
    retries: {
      openMode: 0,
      runMode: isCI ? 2 : 0
    },
    screenshotsFolder: `${resultsFolder}/screenshots`,
    // Ensure previous run assets are removed to avoid accumulation
    trashAssetsBeforeRuns: true,
    video: true,
    // Keep files small in CI, but fast locally
    videoCompression: isCI ? 32 : 0,
    videosFolder: `${resultsFolder}/videos`,
    viewportHeight: 1080,
    viewportWidth: 1920
  });
};
