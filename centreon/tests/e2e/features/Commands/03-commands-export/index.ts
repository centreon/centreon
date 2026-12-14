import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';

import {
  buildMultiLineCommandLine,
  extractCommandLine,
  generatedCommandsFile,
  multiLineCommandOptions
} from '../common';

let commandName = '';

before(() => {
  cy.startContainers();
});

after(() => {
  cy.stopContainers();
});

Given('an administrator is logged in a Centreon server', () => {
  cy.loginAsAdminViaApiV2();
});

Given(
  'a check command whose command line spans several lines with shell {string}',
  (shell: string) => {
    commandName = `multiline_cmd_shell_${shell}`;

    cy.addSubjectViaApiV2(
      {
        command_line: buildMultiLineCommandLine(),
        is_activated: true,
        is_shell_enabled: shell === 'enabled',
        name: commandName,
        type: 'Check'
      },
      INTERCEPTORS.api.commands_configuration
    );
  }
);

Given('a host monitored by the Central poller uses this command', () => {
  cy.addHost({
    activeCheckEnabled: false,
    checkCommand: commandName,
    name: `${commandName}_host`
  });
});

When(
  'the administrator exports the configuration of the Central poller',
  () => {
    cy.applyPollerConfiguration('Central');
  }
);

Then(
  'the command line of the command in commands.cfg is on a single line without a backslash',
  () => {
    cy.execInContainer({
      command: `cat ${generatedCommandsFile}`,
      name: 'web'
    }).then(({ exitCode, output }) => {
      expect(exitCode).to.eq(0);

      const commandLine = extractCommandLine(output, commandName);

      expect(commandLine, `command_line of ${commandName}`).to.be.a('string');
      expect(commandLine).not.to.match(/(^|\s)\\(\s|'|$)/);
    });
  }
);

Then('the command line still holds the warning and critical options', () => {
  cy.execInContainer({
    command: `cat ${generatedCommandsFile}`,
    name: 'web'
  }).then(({ output }) => {
    const commandLine = extractCommandLine(output, commandName) ?? '';

    multiLineCommandOptions.forEach((option) => {
      expect(commandLine).to.contain(option);
    });
  });
});
