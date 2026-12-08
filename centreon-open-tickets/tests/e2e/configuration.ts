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
    ...env,
    DATABASE_IMAGE: 'bitnamilegacy/mariadb:10.5',
    OPENID_IMAGE_VERSION: process.env.MAJOR || '24.04',
    SAML_IMAGE_VERSION: process.env.MAJOR || '24.04',
    WEB_IMAGE_OS: 'alma9',
    WEB_IMAGE_VERSION: webImageVersion
  };

  // Exposed values are readable from the browser: the env option and the
  // defaults above, plus the MySQL overrides.
  const exposedNames = [
    ...Object.keys(defaults),
    'MYSQL_DB_CONFIGURATION',
    'MYSQL_DB_STORAGE'
  ];

  return defineConfig({
    chromeWebSecurity: false,
    defaultCommandTimeout: 15000,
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
        installLogsPrinter(on);
        // CYPRESS_<NAME>, --env and cypress.env.json values land in env, typed
        // as Cypress.env() returned them: they override the defaults, but not
        // a value passed with --expose.
        exposedNames.forEach((name) => {
          if (
            config.env[name] !== undefined &&
            config.expose[name] === defaults[name]
          ) {
            config.expose[name] = config.env[name];
          }
        });
        await esbuildPreprocessor(on, config);
        tasks(on);

        return plugins(on, config);
      },
      specPattern,
      supportFile: 'support/e2e.{js,jsx,ts,tsx}'
    },
    expose: defaults,
    taskTimeout: 120000,
    requestTimeout: 10000,
    retries: {
      openMode: 0,
      runMode: 2
    },
    screenshotsFolder: `${resultsFolder}/screenshots`,
    video: isDevelopment,
    videoCompression: 0,
    videosFolder: `${resultsFolder}/videos`
  });
};
