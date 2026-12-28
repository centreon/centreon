import { Method } from '@centreon/ui';

import {
  getRequestCalls,
  interceptAPIRequest,
  waitForRequest
} from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { omit } from 'ramda';

import { panelDataTestIds } from '../../Configuration/ConfigurationBase/Panel/dataTestIds';
import {
  labelAlreadyExists,
  labelClose,
  labelReset,
  labelResourceCreated,
  labelResourceUpdated
} from '../../Configuration/ConfigurationBase/translatedLabels';
import {
  agentConfigurationsEndpoint,
  getAgentConfigurationEndpoint,
  getInstallationCommandEndpoint
} from '../api/endpoints';
import {
  labelAddAHost,
  labelAddAtLeastOneHost,
  labelAgents,
  labelAgentType,
  labelByAgent,
  labelByPoller,
  labelCACommonName,
  labelCaCertificate,
  labelCMA,
  labelCommand,
  labelCommandWarning,
  labelConfigurationServer,
  labelConnectionInitiated,
  labelCreateHostAutomatically,
  labelDelete,
  labelDeletePoller,
  labelDNSIP,
  labelEnable,
  labelEncryptionLevel,
  labelExecuteTheScript,
  labelGenerateInstallationCommand,
  labelHiddenHosts,
  labelInsecure,
  labelInvalidExtension,
  labelInvalidPath,
  labelMonitoredHosts,
  labelName,
  labelNoTLS,
  labelOTLPReceiver,
  labelPollers,
  labelPort,
  labelPortExpectedAtMost,
  labelPortMustStartFrom1,
  labelPrivateKey,
  labelPublicCertificate,
  labelRelativePathAreNotAllowed,
  labelRequired,
  labelSelectExistingCMAToken,
  labelSelectExistingCMATokens,
  labelSelectHost,
  labelSelectOperatingSystem,
  labelSelectPollerThatWillMonitor,
  labelTelegraf,
  labelTLS,
  labelWarningEncryptionLevelCMA,
  labelWarningEncryptionLevelTelegraf
} from '../translatedLabels';
import initialize from './initialize';
import {
  agents,
  agentsWithoutCentral,
  cmaAgent,
  getAgentsResponse,
  linuxCommandLine,
  otherWindowsCommandLine,
  telegrafAgent,
  windowsCommandLine
} from './utils';

const labelAgentConfigurationCreated = labelResourceCreated(
  'Agent configuration'
);
const labelAgentConfigurationUpdated = labelResourceUpdated(
  'Agent configuration'
);

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAgentConfigurations');
  await screen.findByText('AC 0');
};

const openCreationForm = async (
  type?: string,
  props?: Parameters<typeof initialize>[0]
): Promise<void> => {
  await initializeListing(props);

  await userEvent.click(screen.getByTestId('add-resource'));
  await screen.findByTestId(panelDataTestIds.content);

  if (type) {
    await pickOption(labelAgentType, type);
  }
};

const openAgent = async (
  name: string,
  id: number,
  props?: Parameters<typeof initialize>[0]
): Promise<void> => {
  await initializeListing(props);

  await userEvent.click(screen.getByText(name));
  await waitForRequest(`@getAgentConfiguration${id}`);
  await waitFor(() => expect(getInput(labelName)).not.toHaveValue(''));
};

const getForm = (): HTMLElement => screen.getByTestId(panelDataTestIds.content);

// The fields of a label, required ones included, in the order of the form.
const queryInputs = (label: string): Array<HTMLInputElement> =>
  Array.from(getForm().querySelectorAll('input')).filter(
    (input) =>
      input.getAttribute('aria-label') === label ||
      Array.from(input.labels ?? []).some(
        ({ textContent }) => textContent?.replace(/\s*\*$/, '').trim() === label
      )
  );

const getInput = (label: string, index = 0): HTMLInputElement => {
  const input = queryInputs(label)[index];

  if (!input) {
    throw new Error(`No input ${index} labelled "${label}"`);
  }

  return input;
};

const fill = async (label: string, value: string, index = 0): Promise<void> => {
  await userEvent.clear(getInput(label, index));
  await userEvent.type(getInput(label, index), value);
};

const pickOption = async (label: string, option: string): Promise<void> => {
  await userEvent.click(getInput(label));
  await userEvent.click(await screen.findByRole('option', { name: option }));
};

// A field of several values keeps its list open.
const pickOptionOfSeveral = async (
  label: string,
  option: string
): Promise<void> => {
  await pickOption(label, option);
  await userEvent.keyboard('{Escape}');
  await waitFor(() =>
    expect(screen.queryByRole('option')).not.toBeInTheDocument()
  );
};

const openTab = (label: string): Promise<void> =>
  userEvent.click(screen.getByRole('tab', { name: label }));

const toggleConnection = (): Promise<void> =>
  userEvent.click(screen.getByRole('checkbox', { name: labelEnable }));

const enablePollerConnection = async (): Promise<void> => {
  await openTab(labelByPoller);
  await toggleConnection();
};

const getSaveButton = (): HTMLElement =>
  screen
    .getAllByTestId(panelDataTestIds.save)
    .find((element) => element.tagName === 'BUTTON') as HTMLElement;

const save = async (): Promise<void> => {
  await waitFor(() => expect(getSaveButton()).toBeEnabled());
  await userEvent.click(getSaveButton());
};

const close = (): Promise<void> =>
  userEvent.click(screen.getByRole('button', { name: labelClose }));

const getSentBody = async (alias: string): Promise<unknown> => {
  const { request } = await waitForRequest(alias);

  return request.body;
};

const updatedTelegrafAgent = {
  connection_mode: 'secure',
  name: 'agent updated',
  poller_ids: [1, 2],
  telegraf: telegrafAgent.telegraf
};

const openInstallationCommand = async (): Promise<void> => {
  await userEvent.click(screen.getByRole('button', { name: labelCommand }));
  await waitForRequest('@getCommandDetails');
  await screen.findByText(labelGenerateInstallationCommand);
};

const getSelectPoller = (): HTMLElement =>
  within(screen.getByRole('dialog')).getByRole('combobox');

const backToForm = async (): Promise<void> => {
  const question = await screen.findByText('Do you want to save the changes?');

  await userEvent.keyboard('{Escape}');
  await waitFor(() => expect(question).not.toBeInTheDocument());
};

const pickPollerOfCommand = async (poller: string): Promise<void> => {
  await userEvent.click(getSelectPoller());
  await userEvent.click(await screen.findByRole('option', { name: poller }));
};

const agentsWithPollers = agents.map((agent) => ({
  ...agent,
  pollers: agents[0].pollers
}));

const expectCommand = async (command: string): Promise<void> => {
  const dialog = within(screen.getByRole('dialog'));

  await waitFor(() =>
    expect(dialog.getByTestId(labelCommand)).toHaveTextContent(command, {
      normalizeWhitespace: false
    })
  );
};

describe('Agent configurations modal', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('does not validate the form when fields contain errors', async () => {
    await openCreationForm(labelTelegraf);

    await userEvent.click(getInput(labelName));
    await userEvent.click(getInput(labelPollers));
    await userEvent.tab();
    await fill(labelPort, '123456');
    await fill(labelPublicCertificate, './test.cer');
    await fill(labelCaCertificate, '//test.crt');
    await fill(labelPrivateKey, 'test.abc');
    await fill(labelPrivateKey, 'test.xyz', 1);
    await userEvent.tab();

    expect(getInput(labelAgentType)).toHaveValue(labelTelegraf);
    await waitFor(() =>
      expect(screen.getAllByText(labelRequired)).toHaveLength(2)
    );
    expect(screen.getAllByText(labelPortExpectedAtMost)).toHaveLength(1);
    expect(screen.getAllByText(labelRelativePathAreNotAllowed)).toHaveLength(1);
    expect(screen.getAllByText(labelInvalidPath)).toHaveLength(1);
    expect(screen.getAllByText(labelInvalidExtension)).toHaveLength(2);
    expect(getSaveButton()).toBeDisabled();
  });

  it('leaves the form when the "Leave" button of the popup is clicked', async () => {
    await openCreationForm();

    await fill(labelName, 'agent');
    await close();
    await userEvent.click(await screen.findByText('Leave'));

    await waitFor(() =>
      expect(screen.queryByTestId(panelDataTestIds.content)).toBeNull()
    );
  });

  it('backs to the form when the "Stay" button of the popup is clicked', async () => {
    await openCreationForm();

    await fill(labelName, 'agent');
    await close();
    await userEvent.click(await screen.findByText('Stay'));

    await waitFor(() =>
      expect(screen.queryByText('Stay')).not.toBeInTheDocument()
    );
    expect(getInput(labelName)).toHaveValue('agent');
  });

  it('sends the form when fields are valid and the corresponding button is clicked', async () => {
    await openCreationForm(labelTelegraf);

    await fill(labelName, 'agent');
    await pickOptionOfSeveral(labelPollers, 'poller1');
    await fill(labelPort, '1234');
    await fill(labelPublicCertificate, 'test.crt');
    await fill(labelPrivateKey, '/sub/test.key');
    await fill(labelPrivateKey, '/sub/test.key', 1);
    await fill(labelPublicCertificate, 'test.cer', 1);
    await save();

    expect(await getSentBody('@postAgentConfiguration')).toEqual({
      connection_mode: 'secure',
      name: 'agent',
      poller_ids: [1],
      telegraf: {
        conf_certificate: 'test.cer',
        conf_private_key: '/sub/test.key',
        conf_server_port: 1234,
        otel_ca_certificate: null,
        otel_private_key: '/sub/test.key',
        otel_public_certificate: 'test.crt'
      }
    });
    expect(
      await screen.findByText(labelAgentConfigurationCreated)
    ).toBeVisible();
  });

  it('sends the form when a listing row is clicked, fields are valid and the corresponding button is clicked', async () => {
    await openAgent('AC 1', 1);

    await userEvent.type(getInput(labelName), ' updated');
    await save();

    expect(await getSentBody('@putAgentConfiguration1')).toEqual(
      updatedTelegrafAgent
    );
    expect(
      await screen.findByText(labelAgentConfigurationUpdated)
    ).toBeVisible();
  });

  it('sends the form when a listing row is clicked, fields are valid, the cancel button is clicked and the corresponding button is clicked', async () => {
    await openAgent('AC 1', 1);

    await userEvent.type(getInput(labelName), ' updated');
    await close();
    await userEvent.click(await screen.findByTestId('confirm'));

    expect(await getSentBody('@putAgentConfiguration1')).toEqual(
      updatedTelegrafAgent
    );
    expect(
      await screen.findByText(labelAgentConfigurationUpdated)
    ).toBeVisible();
  });

  it('disables the agent type field when editing an existing configuration', async () => {
    await openAgent('AC 1', 1);

    expect(getInput(labelAgentType)).toBeDisabled();
    expect(getInput(labelAgentType)).toHaveValue(labelTelegraf);
  });

  it('displays the CMA form when the CMA agent type is selected', async () => {
    await openCreationForm(labelCMA);

    expect(
      await screen.findByTestId(`${labelByAgent} selected`)
    ).toBeInTheDocument();
    expect(
      screen.queryByTestId(`${labelByPoller} selected`)
    ).not.toBeInTheDocument();
    expect(screen.getByText(labelConnectionInitiated)).toBeInTheDocument();
    expect(screen.getByText(labelOTLPReceiver)).toBeInTheDocument();
    expect(getInput(labelPublicCertificate)).toHaveValue('');
    expect(getInput(labelCaCertificate)).toHaveValue('');
    expect(getInput(labelPrivateKey)).toHaveValue('');
  });

  it('resets the form when a different agent type is selected', async () => {
    await openCreationForm(labelCMA);

    await fill(labelName, 'My agent');
    await fill(labelPublicCertificate, 'something');
    await userEvent.clear(getInput(labelPublicCertificate));
    await fill(labelPrivateKey, 'filename.abc');

    expect(await screen.findByText(labelInvalidExtension)).toBeVisible();

    await pickOption(labelAgentType, labelTelegraf);

    expect(await screen.findByText(labelConfigurationServer)).toBeVisible();
    expect(screen.queryByText(labelMonitoredHosts)).not.toBeInTheDocument();
    expect(screen.queryByText(labelRequired)).not.toBeInTheDocument();
    expect(screen.queryByText(labelInvalidExtension)).not.toBeInTheDocument();
    expect(getInput(labelName)).toHaveValue('My agent');
  });

  it('does not validate the form when there mode "By poller" is enabled and there no host configuration', async () => {
    await openCreationForm(labelCMA);

    await fill(labelName, 'My agent');
    await pickOptionOfSeveral(labelPollers, 'poller1');

    expect(getSaveButton()).toBeDisabled();

    await fill(labelPublicCertificate, 'test.crt');
    await fill(labelCaCertificate, 'test.crt');
    await fill(labelPrivateKey, 'test.key');
    await pickOptionOfSeveral(labelSelectExistingCMATokens, 'token 1');
    await waitFor(() => expect(getSaveButton()).toBeEnabled());

    await enablePollerConnection();
    await waitFor(() => expect(getSaveButton()).toBeDisabled());

    await toggleConnection();
    await waitFor(() => expect(getSaveButton()).toBeEnabled());
  });

  it('validates the form when fields are filled and the only "By agent" mode is unchecked', async () => {
    await openCreationForm(labelCMA);

    await fill(labelName, 'My agent');
    await pickOptionOfSeveral(labelPollers, 'poller1');
    await fill(labelPublicCertificate, '/certificate/test.crt');
    await fill(labelCaCertificate, 'test.crt');
    await fill(labelPrivateKey, 'privateKey.key');
    await pickOptionOfSeveral(labelSelectExistingCMATokens, 'token 1');
    await save();

    expect(await getSentBody('@postAgentConfiguration')).toEqual({
      centreon_agent: {
        agent_initiated: true,
        create_host_auto: false,
        hosts: [],
        otel_ca_certificate: 'test.crt',
        otel_private_key: 'privateKey.key',
        otel_public_certificate: '/certificate/test.crt',
        poller_initiated: false,
        port: 4317,
        tokens: [{ creator_id: 1, name: 'token 1' }]
      },
      connection_mode: 'secure',
      name: 'My agent',
      poller_ids: [1]
    });
  });

  it('configures the host address and port when a host is selected', async () => {
    await openCreationForm(labelCMA);
    await enablePollerConnection();

    await pickOption(labelSelectHost, 'central');

    await waitFor(() => expect(getInput(labelDNSIP)).toHaveValue('127.0.0.2'));
    expect(getInput(labelPort)).toHaveValue(4317);
  });

  it('splits the address and the port when a full address is pasted in the address field', async () => {
    await openCreationForm(labelCMA);
    await enablePollerConnection();

    await userEvent.click(getInput(labelDNSIP));
    await userEvent.paste('127.0.0.1:8');

    await waitFor(() => expect(getInput(labelDNSIP)).toHaveValue('127.0.0.1'));
    expect(getInput(labelPort)).toHaveValue(8);
  });

  it('adds a new host configuration when the corresponding button is clicked', async () => {
    await openCreationForm(labelCMA);
    await enablePollerConnection();

    await userEvent.click(screen.getByTestId(labelAddAHost));

    expect(
      screen.getByTestId('delete-host-configuration-0')
    ).toBeInTheDocument();
    expect(
      screen.getByTestId('delete-host-configuration-1')
    ).toBeInTheDocument();
  });

  it('removes a host configuration when the corresponding button is clicked', async () => {
    await openCreationForm(labelCMA);
    await enablePollerConnection();

    await userEvent.click(screen.getByTestId(labelAddAHost));
    await userEvent.click(screen.getByTestId('delete-host-configuration-1'));

    expect(screen.getByTestId('delete-host-configuration-0')).toBeDisabled();
    expect(
      screen.queryByTestId('delete-host-configuration-1')
    ).not.toBeInTheDocument();
  });

  it('sends the CMA agent type when the form is valid and the save button is clicked', async () => {
    await openCreationForm(labelCMA);

    await fill(labelName, 'My agent');
    await pickOptionOfSeveral(labelPollers, 'poller1');
    await fill(labelPublicCertificate, '/test.cer');
    await fill(labelCaCertificate, 'test.crt');
    await fill(labelPrivateKey, 'private.key');
    await pickOptionOfSeveral(labelSelectExistingCMATokens, 'token 1');

    await enablePollerConnection();
    await pickOption(labelSelectHost, 'central');
    await fill(labelCaCertificate, 'test.crt');
    expect(queryInputs(labelCACommonName)).toHaveLength(0);
    await pickOption(labelSelectExistingCMAToken, 'token 1');
    await save();

    expect(await getSentBody('@postAgentConfiguration')).toEqual({
      centreon_agent: {
        agent_initiated: true,
        create_host_auto: false,
        hosts: [
          {
            address: '127.0.0.2',
            id: 1,
            poller_ca_certificate: 'test.crt',
            poller_ca_name: '',
            port: 4317,
            token: { creator_id: 1, name: 'token 1' }
          }
        ],
        otel_ca_certificate: 'test.crt',
        otel_private_key: 'private.key',
        otel_public_certificate: '/test.cer',
        poller_initiated: true,
        port: 4317,
        tokens: [{ creator_id: 1, name: 'token 1' }]
      },
      connection_mode: 'secure',
      name: 'My agent',
      poller_ids: [1]
    });
    expect(
      await screen.findByText(labelAgentConfigurationCreated)
    ).toBeVisible();
  });

  it('displays the encryption level field with TLS preselected as the default value', async () => {
    await openCreationForm();

    expect(getInput(labelEncryptionLevel)).toHaveValue(labelTLS);
  });

  it('displays a warning message when switching the encryption level to No TLS for Telegraf and CMA agents', async () => {
    await openCreationForm(labelTelegraf);

    await pickOption(labelEncryptionLevel, labelNoTLS);
    expect(
      await screen.findByText(labelWarningEncryptionLevelTelegraf)
    ).toBeVisible();

    await pickOption(labelAgentType, labelCMA);
    expect(
      await screen.findByText(labelWarningEncryptionLevelCMA)
    ).toBeVisible();
  });

  it('handle the form without certificate fields when setting encryption level to No TLS for Telegraf agent', async () => {
    await openCreationForm(labelTelegraf);

    await pickOption(labelEncryptionLevel, labelNoTLS);
    await fill(labelName, 'My agent');
    await pickOptionOfSeveral(labelPollers, 'poller1');
    await fill(labelPort, '1234');

    [labelPublicCertificate, labelCaCertificate, labelPrivateKey].forEach(
      (label) => {
        expect(queryInputs(label)).toHaveLength(0);
      }
    );

    await save();

    expect(await getSentBody('@postAgentConfiguration')).toEqual({
      connection_mode: 'no-tls',
      name: 'My agent',
      poller_ids: [1],
      telegraf: {
        conf_certificate: null,
        conf_private_key: null,
        conf_server_port: 1234,
        otel_ca_certificate: null,
        otel_private_key: null,
        otel_public_certificate: null
      }
    });
    expect(
      await screen.findByText(labelAgentConfigurationCreated)
    ).toBeVisible();
  });

  it('handle the form without certificate fields when setting encryption level to No TLS for CMA agent', async () => {
    await openCreationForm(labelCMA);

    await fill(labelName, 'My agent');
    await pickOptionOfSeveral(labelPollers, 'poller1');
    await pickOption(labelEncryptionLevel, labelNoTLS);

    await waitFor(() =>
      expect(queryInputs(labelPublicCertificate)).toHaveLength(0)
    );
    expect(queryInputs(labelCaCertificate)).toHaveLength(0);
    expect(queryInputs(labelPrivateKey)).toHaveLength(0);

    await pickOptionOfSeveral(labelSelectExistingCMATokens, 'token 1');
    await enablePollerConnection();
    await pickOption(labelSelectHost, 'central');
    expect(queryInputs(labelCACommonName)).toHaveLength(0);
    await pickOption(labelSelectExistingCMAToken, 'token 1');
    await save();

    expect(await getSentBody('@postAgentConfiguration')).toEqual({
      centreon_agent: {
        agent_initiated: true,
        create_host_auto: false,
        hosts: [
          {
            address: '127.0.0.2',
            id: 1,
            poller_ca_certificate: null,
            poller_ca_name: null,
            port: 4317,
            token: { creator_id: 1, name: 'token 1' }
          }
        ],
        otel_ca_certificate: null,
        otel_private_key: null,
        otel_public_certificate: null,
        poller_initiated: true,
        port: 4317,
        tokens: [{ creator_id: 1, name: 'token 1' }]
      },
      connection_mode: 'no-tls',
      name: 'My agent',
      poller_ids: [1]
    });
    expect(
      await screen.findByText(labelAgentConfigurationCreated)
    ).toBeVisible();
  });

  it('saves the form with certificate fields when connection mode is insecure', async () => {
    await openCreationForm(labelTelegraf);

    await pickOption(labelEncryptionLevel, labelInsecure);
    await fill(labelName, 'Insecure Agent');
    await pickOptionOfSeveral(labelPollers, 'poller1');
    await fill(labelPort, '1234');

    expect(queryInputs(labelPrivateKey)).toHaveLength(2);

    await fill(labelPublicCertificate, 'test.crt');
    await fill(labelCaCertificate, 'ca.crt');
    await fill(labelPrivateKey, 'test.key');
    await fill(labelPrivateKey, 'test.key', 1);
    await fill(labelPublicCertificate, 'test.cer', 1);
    await save();

    expect(await getSentBody('@postAgentConfiguration')).toEqual({
      connection_mode: 'insecure',
      name: 'Insecure Agent',
      poller_ids: [1],
      telegraf: {
        conf_certificate: 'test.cer',
        conf_private_key: 'test.key',
        conf_server_port: 1234,
        otel_ca_certificate: 'ca.crt',
        otel_private_key: 'test.key',
        otel_public_certificate: 'test.crt'
      }
    });
    expect(
      await screen.findByText(labelAgentConfigurationCreated)
    ).toBeVisible();
  });

  it('sends an update request with certificate fields when connection mode is insecure', async () => {
    await openAgent('AC 1', 1);

    await pickOption(labelEncryptionLevel, labelInsecure);
    await fill(labelName, 'Insecure Agent');
    await save();

    expect(await getSentBody('@putAgentConfiguration1')).toEqual({
      ...updatedTelegrafAgent,
      connection_mode: 'insecure',
      name: 'Insecure Agent'
    });
    expect(
      await screen.findByText(labelAgentConfigurationUpdated)
    ).toBeVisible();
  });

  it('displays the CA common name field when connection mode is set to insecure', async () => {
    await openCreationForm(labelCMA);

    await pickOption(labelEncryptionLevel, labelInsecure);
    await fill(labelName, 'My agent');
    await pickOptionOfSeveral(labelPollers, 'poller1');
    await fill(labelPublicCertificate, '/test.cer');
    await fill(labelCaCertificate, 'test.crt');
    await fill(labelPrivateKey, 'private.key');
    await pickOptionOfSeveral(labelSelectExistingCMATokens, 'token 1');

    await enablePollerConnection();
    await pickOption(labelSelectHost, 'central');
    await fill(labelCaCertificate, 'test.crt');
    await fill(labelCACommonName, 'test.crt');
    await pickOption(labelSelectExistingCMAToken, 'token 1');
    await save();

    expect(await getSentBody('@postAgentConfiguration')).toEqual({
      centreon_agent: {
        agent_initiated: true,
        create_host_auto: false,
        hosts: [
          {
            address: '127.0.0.2',
            id: 1,
            poller_ca_certificate: 'test.crt',
            poller_ca_name: 'test.crt',
            port: 4317,
            token: { creator_id: 1, name: 'token 1' }
          }
        ],
        otel_ca_certificate: 'test.crt',
        otel_private_key: 'private.key',
        otel_public_certificate: '/test.cer',
        poller_initiated: true,
        port: 4317,
        tokens: [{ creator_id: 1, name: 'token 1' }]
      },
      connection_mode: 'insecure',
      name: 'My agent',
      poller_ids: [1]
    });
    expect(
      await screen.findByText(labelAgentConfigurationCreated)
    ).toBeVisible();
  });

  it('opens modal from global command button and shows values for central poller', async () => {
    await initializeListing();

    expect(screen.getByText(labelAgents)).toBeVisible();

    await openInstallationCommand();

    [
      labelCommandWarning,
      labelSelectPollerThatWillMonitor,
      labelSelectOperatingSystem,
      labelExecuteTheScript
    ].forEach((label) => {
      expect(screen.getByText(label)).toBeInTheDocument();
    });
    expect(getSelectPoller()).toHaveValue('Central');
    expect(screen.getByTestId('Windows')).toHaveAttribute(
      'data-selected',
      'true'
    );
    expect(screen.getByTestId('Linux')).toBeVisible();
    await expectCommand(windowsCommandLine);
  });

  it('opens modal from row command icon and display the values for the selected poller', async () => {
    await initializeListing();

    await userEvent.click(screen.getByTestId('Expand 2'));

    expect(
      await screen.findByTestId('agent-poller-command_2_2')
    ).toBeInTheDocument();

    await userEvent.click(screen.getByTestId('agent-poller-command_2_1'));
    await waitForRequest('@getCommandDetails');

    expect(
      await screen.findByText(labelGenerateInstallationCommand)
    ).toBeVisible();
    expect(getSelectPoller()).toHaveValue('Central');
  });

  it('updates displayed command when changing operating system', async () => {
    await initializeListing();
    await openInstallationCommand();

    expect(screen.getByText(labelSelectOperatingSystem)).toBeVisible();
    expect(screen.getByTestId('Windows')).toHaveAttribute(
      'data-selected',
      'true'
    );
    expect(screen.getByTestId('Linux')).toHaveAttribute(
      'data-selected',
      'false'
    );
    await expectCommand(windowsCommandLine);

    await userEvent.click(screen.getByTestId('Linux'));

    expect(screen.getByTestId('Linux')).toHaveAttribute(
      'data-selected',
      'true'
    );
    await expectCommand(linuxCommandLine);
  });

  it('opens the form of the agent the URL names', async () => {
    await initializeListing({ search: '?mode=edit&id=1' });

    await waitForRequest('@getAgentConfiguration1');

    await waitFor(() => expect(getInput(labelName)).toHaveValue('agent'));
  });

  it('sends back every parameter of a CMA agent that is only renamed', async () => {
    await openAgent('AC 2', 2);

    expect(
      screen.getByRole('checkbox', { name: labelCreateHostAutomatically })
    ).toBeChecked();

    await userEvent.type(getInput(labelName), ' renamed');
    await save();

    expect(await getSentBody('@putAgentConfiguration2')).toEqual({
      centreon_agent: {
        ...cmaAgent.centreon_agent,
        // The server names the hosts itself.
        hosts: cmaAgent.centreon_agent.hosts.map(omit(['name'])),
        otel_ca_certificate: null
      },
      connection_mode: 'insecure',
      name: 'AC 2 renamed',
      poller_ids: [1]
    });
  });

  it('drops what only an agent that connects by itself needs once it no longer does', async () => {
    await openAgent('AC 2', 2);

    await toggleConnection();
    await save();

    expect(await getSentBody('@putAgentConfiguration2')).toMatchObject({
      centreon_agent: {
        agent_initiated: false,
        create_host_auto: false,
        port: null,
        tokens: []
      }
    });
  });

  it('sends no host once the poller no longer connects to the agents', async () => {
    await openAgent('AC 2', 2);

    await enablePollerConnection();
    await save();

    expect(await getSentBody('@putAgentConfiguration2')).toMatchObject({
      centreon_agent: { hosts: [], poller_initiated: false }
    });
  });

  it('replaces the port of the receiver by the one typed', async () => {
    await openCreationForm(labelCMA);

    await userEvent.clear(getInput(labelPort));
    expect(getInput(labelPort)).toHaveValue(null);
    expect(await screen.findByText(labelPortMustStartFrom1)).toBeVisible();

    await userEvent.type(getInput(labelPort), '4318');
    expect(getInput(labelPort)).toHaveValue(4318);
  });

  it.each([
    ['a creation', 'postAgentConfiguration'],
    ['an update', 'putAgentConfiguration1']
  ])(
    'shows on its field that the name of %s is already used',
    async (_, alias) => {
      const props = {
        saveError: { message: 'The name exists', statusCode: 409 }
      };

      if (alias === 'postAgentConfiguration') {
        await openCreationForm(labelTelegraf, props);
        await pickOption(labelEncryptionLevel, labelNoTLS);
        await pickOptionOfSeveral(labelPollers, 'poller1');
      } else {
        await openAgent('AC 1', 1, props);
      }

      await fill(labelName, 'used');
      await save();
      await waitForRequest(`@${alias}`);

      expect(await screen.findByText(labelAlreadyExists)).toBeVisible();
      expect(getInput(labelName)).toBeInvalid();
      expect(getInput(labelName)).toHaveValue('used');
    }
  );

  it('keeps what was typed when the server refuses it', async () => {
    await openAgent('AC 1', 1, {
      saveError: { message: 'This poller is refused', statusCode: 422 }
    });

    await fill(labelName, 'refused');
    await save();

    expect(await screen.findByText(/This poller is refused/)).toBeVisible();
    expect(getInput(labelName)).toHaveValue('refused');
    await waitFor(() => expect(getSaveButton()).toBeEnabled());
  });

  it('shows what is to be corrected in a host stored by a former version', async () => {
    await openAgent('AC 2', 2, {
      agent: {
        ...cmaAgent,
        centreon_agent: {
          agent_initiated: false,
          hosts: [{ address: '10.0.0.1', port: 0 }],
          poller_initiated: true
        }
      }
    });

    expect(await screen.findAllByText(labelRequired)).toHaveLength(2);
    expect(screen.getByText(labelPortMustStartFrom1)).toBeVisible();
    expect(getInput(labelDNSIP)).toHaveValue('10.0.0.1');
    expect(getSaveButton()).toBeDisabled();

    await pickOption(labelSelectHost, 'central');
    await pickOption(labelSelectExistingCMAToken, 'token 1');
    await save();

    expect(await getSentBody('@putAgentConfiguration2')).toMatchObject({
      centreon_agent: {
        hosts: [
          {
            address: '127.0.0.2',
            id: 1,
            port: 4317,
            token: { creator_id: 1, name: 'token 1' }
          }
        ]
      }
    });
  });

  it('shows what is to be corrected in a Telegraf agent stored by a former version', async () => {
    await openAgent('AC 1', 1, {
      agent: {
        ...telegrafAgent,
        telegraf: { ...telegrafAgent.telegraf, conf_server_port: 0 }
      }
    });

    expect(await screen.findByText(labelPortMustStartFrom1)).toBeVisible();

    await fill(labelPort, '1443');
    await waitFor(() =>
      expect(screen.queryByText(labelPortMustStartFrom1)).toBeNull()
    );

    await userEvent.click(screen.getByTestId(panelDataTestIds.reset));
    await userEvent.click(
      within(await screen.findByRole('dialog')).getByRole('button', {
        name: labelReset
      })
    );
    expect(await screen.findByText(labelPortMustStartFrom1)).toBeVisible();

    await fill(labelPort, '1443');
    await save();

    expect(await getSentBody('@putAgentConfiguration1')).toMatchObject({
      telegraf: { conf_server_port: 1443 }
    });
  });

  it('tells how many hosts of the agent are not displayed and keeps their connection', async () => {
    await openAgent('AC 2', 2, {
      agent: {
        ...cmaAgent,
        centreon_agent: {
          ...cmaAgent.centreon_agent,
          hidden_hosts_count: 2,
          hosts: []
        }
      }
    });

    await openTab(labelByPoller);

    expect(
      await screen.findByText(labelHiddenHosts.replace('{{ count }}', '2'))
    ).toBeVisible();
    expect(screen.getByRole('checkbox', { name: labelEnable })).toBeDisabled();

    await userEvent.type(getInput(labelName), ' renamed');
    await save();

    const body = await getSentBody('@putAgentConfiguration2');

    expect(body).toMatchObject({
      centreon_agent: { hosts: [], poller_initiated: true }
    });
    expect(body).not.toHaveProperty('centreon_agent.hidden_hosts_count');
  });

  it('asks for a host when the only one of the agent was deleted', async () => {
    await openAgent('AC 2', 2, {
      agent: {
        ...cmaAgent,
        centreon_agent: { ...cmaAgent.centreon_agent, hosts: [] }
      }
    });
    await openTab(labelByPoller);

    expect(await screen.findByText(labelAddAtLeastOneHost)).toBeVisible();
    await userEvent.type(getInput(labelName), ' renamed');
    expect(getSaveButton()).toBeDisabled();

    await userEvent.click(screen.getByTestId(labelAddAHost));
    await pickOption(labelSelectHost, 'central');
    await pickOption(labelSelectExistingCMAToken, 'token 1');

    expect(screen.queryByText(labelAddAtLeastOneHost)).toBeNull();
    await save();
    expect(await getSentBody('@putAgentConfiguration2')).toMatchObject({
      centreon_agent: { hosts: [{ id: 1 }] }
    });
  });

  it('asks for a poller to generate the command when the listing shows no central', async () => {
    await initializeListing({ listing: agentsWithoutCentral });

    await userEvent.click(screen.getByRole('button', { name: labelCommand }));
    await screen.findByText(labelGenerateInstallationCommand);

    expect(getSelectPoller()).toHaveValue('');
    expect(
      within(screen.getByRole('dialog')).queryByTestId(labelCommand)
    ).not.toBeInTheDocument();
    expect(getRequestCalls('getCommandDetails')).toHaveLength(0);

    await pickPollerOfCommand('poller1');
    await expectCommand(windowsCommandLine);

    await pickPollerOfCommand('poller2');
    await expectCommand(otherWindowsCommandLine);
  });

  it('shows no command when the one of the poller cannot be generated', async () => {
    await initializeListing();
    interceptAPIRequest({
      alias: 'getRefusedCommandDetails',
      method: Method.GET,
      path: `**${getInstallationCommandEndpoint(2)}`,
      response: { code: 500, message: 'No command' },
      statusCode: 500
    });
    await openInstallationCommand();
    await expectCommand(windowsCommandLine);

    await pickPollerOfCommand('poller2');
    await waitForRequest('@getRefusedCommandDetails');

    expect(await screen.findByText('No command')).toBeVisible();
    expect(
      within(screen.getByRole('dialog')).queryByTestId(labelCommand)
    ).not.toBeInTheDocument();
  });

  it.each([
    ['of a new host', false],
    ['once a host is selected', true]
  ])('searches the typed host %s', async (_, isSelected) => {
    await openCreationForm(labelCMA);
    await enablePollerConnection();
    if (isSelected) {
      await pickOption(labelSelectHost, 'central');
    }

    await fill(labelSelectHost, 'web');

    await waitFor(() =>
      expect(
        getRequestCalls('getHosts')
          .at(-1)
          ?.request.url.searchParams.get('search')
      ).toContain('{"$lk":"%web%"}')
    );
  });

  it('generates the command of the central of the last listing loaded', async () => {
    await initializeListing({ listing: agentsWithoutCentral });

    interceptAPIRequest({
      alias: 'getAgentConfigurations',
      method: Method.GET,
      path: `**/api${agentConfigurationsEndpoint}?**`,
      response: getAgentsResponse(agents, 20)
    });
    await userEvent.click(screen.getByText(labelName));
    await waitForRequest('@getAgentConfigurations');
    await waitFor(() =>
      expect(screen.getAllByText(labelCMA).length).toBeGreaterThan(0)
    );

    await openInstallationCommand();

    expect(getSelectPoller()).toHaveValue('Central');
  });

  it('asks before leaving unsaved changes for another agent', async () => {
    await openAgent('AC 1', 1);

    await fill(labelName, 'changed');
    await userEvent.click(screen.getByText('AC 2'));

    await backToForm();

    expect(getInput(labelName)).toHaveValue('changed');
    expect(getRequestCalls('getAgentConfiguration2')).toHaveLength(0);
  });

  it('asks before removing a poller of the agent that has unsaved changes', async () => {
    await openAgent('AC 1', 1, { listing: agentsWithPollers });

    await fill(labelName, 'changed');
    await userEvent.click(screen.getByTestId('Expand 1'));
    await userEvent.click(await screen.findByTestId('agent-poller-delete_1_1'));

    await backToForm();

    expect(screen.queryByText(labelDeletePoller)).not.toBeInTheDocument();
    expect(getInput(labelName)).toHaveValue('changed');
  });

  it('keeps the unsaved changes of an agent when a poller of another is removed', async () => {
    await openAgent('AC 1', 1);

    await fill(labelName, 'changed');
    await userEvent.click(screen.getByTestId('Expand 0'));
    await userEvent.click(await screen.findByTestId('agent-poller-delete_0_1'));
    await userEvent.click(
      within(await screen.findByRole('dialog')).getByRole('button', {
        name: labelDelete
      })
    );
    await waitForRequest('@deletePollerOfAgent0');
    await waitFor(() =>
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    );

    expect(getInput(labelName)).toHaveValue('changed');
    expect(getRequestCalls('getAgentConfiguration1')).toHaveLength(1);
  });

  it('reloads the open agent when one of its pollers is removed', async () => {
    await openAgent('AC 1', 1, { listing: agentsWithPollers });
    expect(within(getForm()).getByText('poller 1')).toBeVisible();

    interceptAPIRequest({
      alias: 'getAgentWithoutPoller',
      method: Method.GET,
      path: `**/api${getAgentConfigurationEndpoint({ id: 1 })}`,
      response: { ...telegrafAgent, pollers: [telegrafAgent.pollers[1]] }
    });
    await userEvent.click(screen.getByTestId('Expand 1'));
    await userEvent.click(await screen.findByTestId('agent-poller-delete_1_1'));
    await userEvent.click(
      within(await screen.findByRole('dialog')).getByRole('button', {
        name: labelDelete
      })
    );
    await waitForRequest('@getAgentWithoutPoller');

    await waitFor(() =>
      expect(within(getForm()).queryByText('poller 1')).toBeNull()
    );
    expect(await within(getForm()).findByText('poller 2')).toBeVisible();
  });

  it('offers neither to save nor to delete an agent the user may not manage', async () => {
    await initializeListing({
      isAdmin: false,
      isCloudPlatform: true,
      search: '?mode=edit&id=2'
    });
    await waitForRequest('@getAgentConfiguration2');
    await waitFor(() => expect(getInput(labelName)).toHaveValue('AC 2'));

    expect(screen.queryByTestId(panelDataTestIds.save)).toBeNull();
    expect(screen.queryByTestId(panelDataTestIds.delete)).toBeNull();
  });

  it('offers to delete the agent the URL names once it is loaded', async () => {
    await initializeListing({ detailDelay: 1000, search: '?mode=edit&id=1' });

    expect(await screen.findByTestId(panelDataTestIds.header)).toBeVisible();
    expect(screen.queryAllByTestId(panelDataTestIds.delete)).toHaveLength(0);

    await waitForRequest('@getAgentConfiguration1');

    expect(
      (await screen.findAllByTestId(panelDataTestIds.delete))[0]
    ).toBeVisible();
  });

  it('saves nothing while the form is left untouched', async () => {
    await openAgent('AC 1', 1);

    expect(getSaveButton()).toBeDisabled();
    expect(getRequestCalls('putAgentConfiguration1')).toHaveLength(0);
  });
});
