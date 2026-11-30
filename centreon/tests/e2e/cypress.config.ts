import configuration from '../../tests/e2e-config/cypress/e2e/configuration';

export default configuration({
  envFile: `${__dirname}/../../../.version`,
  specPattern: 'features/**/*.feature'
});
