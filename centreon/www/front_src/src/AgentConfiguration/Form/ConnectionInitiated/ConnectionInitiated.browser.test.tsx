import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { ConnectionMode } from '../../models';
import { getInput, queryInput, renderInForm } from '../../Specs/renderInForm';
import {
  labelByAgent,
  labelByAgentTooltip,
  labelByPoller,
  labelCaCertificate,
  labelEnable,
  labelMonitoredHosts,
  labelPrivateKey,
  labelPublicCertificate,
  labelSelectExistingCMATokens,
  labelSelectHost
} from '../../translatedLabels';
import { emptyHost } from '../defaultValues';
import ConnectionInitiated from './ConnectionInitiated';

const initialize = (
  configuration: object = {},
  connectionMode = ConnectionMode.secure
): void => {
  renderInForm({
    children: <ConnectionInitiated />,
    values: {
      configuration: {
        agentInitiated: false,
        hosts: [],
        otelCaCertificate: '',
        otelPrivateKey: '',
        otelPublicCertificate: '',
        pollerInitiated: false,
        tokens: [],
        ...configuration
      },
      connectionMode: { id: connectionMode, name: connectionMode }
    }
  });
};

const openTab = (label: string): Promise<void> =>
  userEvent.click(screen.getByRole('tab', { name: label }));

// Only the panel of the selected tab is exposed.
const getPanel = (): HTMLElement => screen.getByRole('tabpanel');

const getSwitch = (): HTMLElement =>
  within(getPanel()).getByRole('checkbox', { name: labelEnable });

describe('ConnectionInitiated', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('should render the component with default tab (agent)', () => {
    initialize();

    expect(screen.getByRole('tab', { name: labelByAgent })).toHaveAttribute(
      'aria-selected',
      'true'
    );
    expect(screen.getByRole('tab', { name: labelByPoller })).toHaveAttribute(
      'aria-selected',
      'false'
    );
    expect(getSwitch()).not.toBeChecked();
    expect(screen.getByText(labelEnable)).toBeVisible();
  });

  it('should switch between tabs', async () => {
    initialize();

    await openTab(labelByPoller);
    expect(within(getPanel()).getByTestId('enable_poller')).toBeVisible();

    await openTab(labelByAgent);
    expect(within(getPanel()).getByTestId('enable_agent')).toBeVisible();
  });

  it('should show done icon when agent configuration is enabled', () => {
    initialize({ agentInitiated: true });

    expect(screen.getByTestId(`${labelByAgent} selected`)).toBeVisible();
    expect(
      screen.queryByTestId(`${labelByPoller} selected`)
    ).not.toBeInTheDocument();
  });

  it('should show done icon when poller configuration is enabled', () => {
    initialize({ hosts: [emptyHost], pollerInitiated: true });

    expect(screen.getByTestId(`${labelByPoller} selected`)).toBeVisible();
    expect(
      screen.queryByTestId(`${labelByAgent} selected`)
    ).not.toBeInTheDocument();
  });

  it('should enable agent initiated configuration', async () => {
    initialize();

    await userEvent.click(getSwitch());

    expect(getSwitch()).toBeChecked();
    expect(getInput(labelPublicCertificate)).toBeVisible();
    expect(getInput(labelCaCertificate)).toBeVisible();
    expect(getInput(labelPrivateKey)).toBeVisible();
    expect(
      screen.getAllByTestId(labelSelectExistingCMATokens)[0]
    ).toBeVisible();
  });

  it('should disable agent initiated configuration', async () => {
    initialize({ agentInitiated: true });

    await userEvent.click(getSwitch());

    expect(getSwitch()).not.toBeChecked();
    expect(queryInput(labelPublicCertificate)).not.toBeInTheDocument();
  });

  it('should enable poller initiated configuration', async () => {
    initialize();

    await openTab(labelByPoller);
    await userEvent.click(getSwitch());

    expect(getSwitch()).toBeChecked();
    expect(getPanel()).toHaveTextContent(labelMonitoredHosts);
    expect(getPanel()).toHaveTextContent(labelSelectHost);
  });

  it('should disable poller initiated configuration', async () => {
    initialize({ hosts: [emptyHost], pollerInitiated: true });

    await openTab(labelByPoller);
    await userEvent.click(getSwitch());

    expect(getSwitch()).not.toBeChecked();
    expect(getPanel()).not.toHaveTextContent(labelMonitoredHosts);
  });

  it('should show tooltip icons for both tabs', async () => {
    initialize();

    const icons = screen.getAllByTestId('InfoOutlinedIcon');

    expect(icons).toHaveLength(2);

    await userEvent.hover(icons[0]);

    await waitFor(() =>
      expect(screen.getByText(labelByAgentTooltip)).toBeVisible()
    );
  });

  it('should not render AgentInitiated when connection mode is not secure or insecure', () => {
    initialize({ agentInitiated: true }, ConnectionMode.noTLS);

    expect(getSwitch()).toBeChecked();
    expect(queryInput(labelPublicCertificate)).not.toBeInTheDocument();
  });

  it('should render AgentInitiated when connection mode is secure', () => {
    initialize({ agentInitiated: true });

    expect(getInput(labelPublicCertificate)).toBeVisible();
  });

  it('should maintain tab state when switching between tabs', async () => {
    initialize();

    await userEvent.click(getSwitch());
    await openTab(labelByPoller);
    expect(getSwitch()).not.toBeChecked();

    await openTab(labelByAgent);
    expect(getSwitch()).toBeChecked();
    expect(getInput(labelPublicCertificate)).toBeVisible();
  });
});
