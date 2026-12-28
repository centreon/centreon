import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { omit } from 'ramda';

import { panelDataTestIds } from '../../Configuration/ConfigurationBase/Panel/dataTestIds';
import {
  labelActions,
  labelAdd,
  labelClear,
  labelDeleteResource,
  labelFilters,
  labelSearch
} from '../../Configuration/ConfigurationBase/translatedLabels';
import { ResourceType } from '../../Configuration/models';
import {
  labelAddAgentConfiguration,
  labelAgents,
  labelAgentsDescription,
  labelAgentType,
  labelCancel,
  labelCMA,
  labelCommand,
  labelDelete,
  labelDeletePoller,
  labelName,
  labelPoller,
  labelTelegraf,
  labelWelcomeToTheAgentsConfigurationPage
} from '../translatedLabels';
import initialize from './initialize';
import { agents } from './utils';

const labelDeleteAgent = labelDeleteResource(ResourceType.AgentConfiguration);

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<URLSearchParams> => {
  initialize(props);

  const { request } = await waitForRequest('@getAgentConfigurations');
  await screen.findByText('AC 0');

  return request.url.searchParams;
};

const getLastListingRequest = (): URL =>
  getRequestCalls('getAgentConfigurations').at(-1)?.request.url as URL;

const expectSentFilters = (filters: object): Promise<void> =>
  waitFor(() =>
    expect(
      omit(
        ['itemsPerPage', 'page', 'sort[name]'],
        Object.fromEntries(getLastListingRequest().searchParams)
      )
    ).toEqual(filters)
  );

const openFilters = async (): Promise<HTMLElement> => {
  await userEvent.click(screen.getByTestId(labelFilters));

  const panel = await screen.findByTestId('advanced-filters');
  await waitFor(() => expect(panel).toBeVisible());

  return panel;
};

const pickFilter = async (
  panel: HTMLElement,
  label: string,
  option: string
): Promise<void> => {
  await userEvent.click(within(panel).getByRole('combobox', { name: label }));
  await userEvent.click(await screen.findByRole('option', { name: option }));
  await userEvent.keyboard('{Escape}');
};

const getNameFilter = (panel: HTMLElement): HTMLElement =>
  within(panel).getAllByRole('textbox')[0];

const getDialog = (): Promise<HTMLElement> => screen.findByRole('dialog');

const clickInDialog = async (label: string): Promise<void> => {
  await userEvent.click(
    within(await getDialog()).getByRole('button', { name: label })
  );
};

const expandPollers = async (agentId: number): Promise<void> => {
  await userEvent.click(await screen.findByTestId(`Expand ${agentId}`));
};

// Proves that an earlier click had the time to open something.
const openFirstAgent = async (): Promise<void> => {
  await userEvent.click(screen.getByText('AC 1'));
  await waitForRequest('@getAgentConfiguration1');
  expect(await screen.findByTestId(panelDataTestIds.content)).toBeVisible();
};

const getRemovalCount = (): number =>
  agents.reduce(
    (count, { id }) =>
      count +
      getRequestCalls(`deleteAgent${id}`).length +
      getRequestCalls(`deletePollerOfAgent${id}`).length,
    0
  );

describe('Agent configurations', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('displays a welcome label when the listing is empty', async () => {
    initialize({ isListingEmpty: true });

    await waitForRequest('@getAgentConfigurations');

    expect(
      await screen.findByText(labelWelcomeToTheAgentsConfigurationPage)
    ).toBeVisible();
    expect(screen.getByText(labelAgents)).toBeVisible();
    expect(screen.getByText(labelAgentsDescription)).toBeVisible();
    expect(screen.getByText(labelAddAgentConfiguration)).toBeVisible();
  });

  it('displays the listing', async () => {
    const parameters = await initializeListing();

    expect(Object.fromEntries(parameters)).toEqual({
      itemsPerPage: '10',
      page: '1',
      'sort[name]': 'asc'
    });

    [
      labelAgents,
      labelName,
      labelAgentType,
      labelPoller,
      labelActions,
      'AC 0'
    ].forEach((text) => {
      expect(screen.getByText(text)).toBeVisible();
    });
    expect(screen.getByRole('button', { name: labelAdd })).toBeVisible();
    expect(screen.getAllByText(labelTelegraf)).toHaveLength(8);
    expect(screen.getAllByText(labelCMA)).toHaveLength(2);
    expect(screen.getAllByText('2 pollers')).toHaveLength(9);
    expect(screen.getByText('0 pollers')).toBeVisible();
    agents.forEach(({ id }) => {
      expect(
        screen.getByTestId(`listing-action-delete_${id}`)
      ).toBeInTheDocument();
    });
  });

  it('sends a request when a column sort is clicked', async () => {
    const parameters = await initializeListing();

    expect(parameters.get('sort[name]')).toBe('asc');

    await userEvent.click(screen.getByText(labelName));

    const { request } = await waitForRequest('@getAgentConfigurations');

    expect(request.url.searchParams.get('sort[name]')).toBe('desc');
  });

  it('sends a listing request with the search bar content when after a delay', async () => {
    await initializeListing();

    await userEvent.type(screen.getByPlaceholderText(labelSearch), 'My agent');

    await expectSentFilters({ 'name[lk]': 'My agent' });
  });

  it('sends a listing request when the filters are updated and search button clicked', async () => {
    await initializeListing();

    const panel = await openFilters();

    await pickFilter(panel, labelPoller, 'poller6');
    await pickFilter(panel, labelAgentType, labelTelegraf);
    await userEvent.type(getNameFilter(panel), 'My agent');
    await userEvent.click(screen.getByTestId(labelSearch));

    await expectSentFilters({
      'name[lk]': 'My agent',
      'poller_id[]': '6',
      'type[]': 'telegraf'
    });
  });

  it('sends every value of a filter that has several', async () => {
    await initializeListing();

    const panel = await openFilters();

    await pickFilter(panel, labelPoller, 'poller6');
    await pickFilter(panel, labelPoller, 'poller7');
    await pickFilter(panel, labelAgentType, labelTelegraf);
    await pickFilter(panel, labelAgentType, labelCMA);
    await userEvent.click(screen.getByTestId(labelSearch));

    await waitFor(() => {
      const { searchParams } = getLastListingRequest();

      expect(searchParams.getAll('poller_id[]')).toEqual(['6', '7']);
      expect(searchParams.getAll('type[]')).toEqual([
        'telegraf',
        'centreon-agent'
      ]);
    });
  });

  it('goes back to the first page when a filter changes', async () => {
    await initializeListing();

    await userEvent.click(screen.getByRole('button', { name: 'Next page' }));
    await waitFor(() =>
      expect(getLastListingRequest().searchParams.get('page')).toBe('2')
    );

    await userEvent.type(screen.getByPlaceholderText(labelSearch), 'My agent');

    await waitFor(() => {
      const { searchParams } = getLastListingRequest();

      expect(searchParams.get('name[lk]')).toBe('My agent');
      expect(searchParams.get('page')).toBe('1');
    });
  });

  it('applies the filters stored by the former page', async () => {
    initialize({
      storedFilters: {
        name: 'My agent',
        'poller.id': [{ id: 6, name: 'poller6' }],
        type: []
      }
    });
    await screen.findByText('AC 0');

    await waitFor(() =>
      expect(
        Object.fromEntries(getLastListingRequest().searchParams)
      ).toMatchObject({ 'name[lk]': 'My agent', 'poller_id[]': '6' })
    );

    const panel = await openFilters();

    expect(within(panel).getByText('poller6')).toBeVisible();

    // Nothing is asked before the search is.
    await pickFilter(panel, labelPoller, 'poller7');
    expect(getRequestCalls('getAgentConfigurations')).toHaveLength(1);

    await userEvent.click(screen.getByTestId(labelSearch));
    await waitFor(() =>
      expect(
        getLastListingRequest().searchParams.getAll('poller_id[]')
      ).toEqual(['6', '7'])
    );
  });

  it('waits for the search to list again, from the first page', async () => {
    await initializeListing();
    await userEvent.click(screen.getByRole('button', { name: 'Next page' }));
    await waitFor(() =>
      expect(getLastListingRequest().searchParams.get('page')).toBe('2')
    );

    const panel = await openFilters();
    await pickFilter(panel, labelPoller, 'poller6');
    await userEvent.type(getNameFilter(panel), 'My agent');
    expect(getRequestCalls('getAgentConfigurations')).toHaveLength(2);

    await userEvent.click(screen.getByTestId(labelSearch));
    await expectSentFilters({ 'name[lk]': 'My agent', 'poller_id[]': '6' });
    expect(getLastListingRequest().searchParams.get('page')).toBe('1');
    expect(getRequestCalls('getAgentConfigurations')).toHaveLength(3);

    await userEvent.click(screen.getByRole('button', { name: 'Next page' }));
    await waitFor(() =>
      expect(getLastListingRequest().searchParams.get('page')).toBe('2')
    );

    await openFilters();
    await userEvent.click(screen.getByTestId(labelClear));
    await expectSentFilters({});
    expect(getLastListingRequest().searchParams.get('page')).toBe('1');
  });

  it('displays the columns stored by the former page', async () => {
    await initializeListing({ storedColumnIds: ['name', 'actions'] });

    expect(screen.getByText(labelName)).toBeVisible();
    expect(screen.queryByText(labelAgentType)).not.toBeInTheDocument();
  });

  it('shows as selected a poller whose name has an underscore', async () => {
    await initializeListing();

    const panel = await openFilters();

    await pickFilter(panel, labelPoller, 'poller_10');
    await userEvent.click(
      within(panel).getByRole('combobox', { name: labelPoller })
    );

    expect(
      await screen.findByRole('option', { name: 'poller_10' })
    ).toHaveAttribute('aria-selected', 'true');
    expect(screen.getByRole('option', { name: 'poller6' })).toHaveAttribute(
      'aria-selected',
      'false'
    );
  });

  it('deletes a selected poller when the icon is clicked', async () => {
    await initializeListing();

    const panel = await openFilters();

    await pickFilter(panel, labelPoller, 'poller6');
    expect(await within(panel).findByText('poller6')).toBeVisible();

    await userEvent.click(within(panel).getByTestId('CancelIcon'));

    await waitFor(() =>
      expect(within(panel).queryByText('poller6')).not.toBeInTheDocument()
    );
  });

  it('deletes a selected agent type when the icon is clicked', async () => {
    await initializeListing();

    const panel = await openFilters();

    await pickFilter(panel, labelAgentType, labelTelegraf);
    expect(await within(panel).findByText(labelTelegraf)).toBeVisible();

    await userEvent.click(within(panel).getByTestId('CancelIcon'));

    await waitFor(() =>
      expect(within(panel).queryByText(labelTelegraf)).not.toBeInTheDocument()
    );
  });

  it('clears filters when filters are populated and the corresponding button is clicked', async () => {
    await initializeListing();

    const panel = await openFilters();

    await pickFilter(panel, labelAgentType, labelTelegraf);
    await pickFilter(panel, labelPoller, 'poller6');
    await userEvent.type(getNameFilter(panel), 'My agent');
    await userEvent.click(screen.getByTestId(labelSearch));
    await expectSentFilters({
      'name[lk]': 'My agent',
      'poller_id[]': '6',
      'type[]': 'telegraf'
    });

    await userEvent.click(screen.getByTestId(labelClear));

    await expectSentFilters({});
    expect(getNameFilter(panel)).toHaveValue('');
    expect(within(panel).queryByText('poller6')).not.toBeInTheDocument();
    expect(within(panel).queryByText(labelTelegraf)).not.toBeInTheDocument();
  });

  it('keeps the agent when its removal is cancelled', async () => {
    await initializeListing();

    await userEvent.click(screen.getByTestId('listing-action-delete_0'));

    const dialog = await getDialog();

    expect(within(dialog).getByText(labelDeleteAgent)).toBeVisible();
    expect(dialog).toHaveTextContent(
      'You are about to delete the AC 0 agent configuration. This action cannot be undone.'
    );

    await clickInDialog(labelCancel);

    await waitFor(() => expect(dialog).not.toBeInTheDocument());
    expect(getRemovalCount()).toBe(0);
  });

  it('keeps the poller when its removal is cancelled', async () => {
    await initializeListing();

    await expandPollers(0);
    await userEvent.click(await screen.findByTestId('agent-poller-delete_0_1'));

    const dialog = await getDialog();

    expect(within(dialog).getByText(labelDeletePoller)).toBeVisible();

    await clickInDialog(labelCancel);

    await waitFor(() => expect(dialog).not.toBeInTheDocument());
    expect(getRemovalCount()).toBe(0);
    expect(screen.getByText('poller 1')).toBeVisible();
  });

  it('deletes an agent when the corresponding action icon is clicked and the corresponding button is clicked', async () => {
    await initializeListing();

    await userEvent.click(screen.getByTestId('listing-action-delete_0'));

    const dialog = await getDialog();

    expect(dialog).toHaveTextContent('AC 0');

    await clickInDialog(labelDelete);

    await waitForRequest('@deleteAgent0');
    await waitForRequest('@getAgentConfigurations');
    await waitFor(() => expect(dialog).not.toBeInTheDocument());
    expect(getRemovalCount()).toBe(1);
  });

  it('deletes a poller when the corresponding icon is clicked and the corresponding is clicked', async () => {
    await initializeListing();

    await expandPollers(0);

    expect(await screen.findByText('poller 1')).toBeVisible();
    expect(screen.getByText('poller 2')).toBeVisible();

    await userEvent.click(screen.getByTestId('agent-poller-delete_0_1'));

    const dialog = await getDialog();

    expect(within(dialog).getByText(labelDeletePoller)).toBeVisible();
    expect(dialog).toHaveTextContent(
      'You are going to delete the configuration for the poller 1 poller from the AC 0 agent configuration. All configuration parameters for this poller will be deleted. This action cannot be undone.'
    );

    await clickInDialog(labelDelete);

    await waitForRequest('@deletePollerOfAgent0');
    await waitForRequest('@getAgentConfigurations');
    await waitFor(() => expect(dialog).not.toBeInTheDocument());

    // The agent itself, and the one whose id is the poller's, stay.
    expect(getRemovalCount()).toBe(1);
  });

  it('displays the reason when the server refuses to remove a poller', async () => {
    await initializeListing({ refusesPollerRemoval: true });

    await expandPollers(0);
    await userEvent.click(await screen.findByTestId('agent-poller-delete_0_1'));
    await clickInDialog(labelDelete);

    expect(
      await screen.findByText('You cannot remove this poller')
    ).toBeVisible();
    expect(getRequestCalls('getAgentConfigurations')).toHaveLength(1);
  });

  it('only offers the actions of a poller on its row', async () => {
    await initializeListing();

    await expandPollers(2);

    expect(
      await screen.findByTestId('agent-poller-delete_2_1')
    ).toBeInTheDocument();
    // A poller row carrying the agent action would delete the agent that has
    // the id of the poller.
    expect(screen.getAllByTestId('listing-action-delete_1')).toHaveLength(1);
    expect(screen.getByTestId('agent-poller-command_2_1')).toBeInTheDocument();
  });

  it('does not offer the installation command on the pollers of an agent they connect to', async () => {
    await initializeListing();

    await expandPollers(3);

    expect(
      await screen.findByTestId('agent-poller-delete_3_1')
    ).toBeInTheDocument();
    expect(
      screen.queryByTestId('agent-poller-command_3_1')
    ).not.toBeInTheDocument();
  });

  it('does not offer the installation command on the pollers of a Telegraf agent', async () => {
    await initializeListing();

    await expandPollers(0);

    expect(
      await screen.findByTestId('agent-poller-delete_0_1')
    ).toBeInTheDocument();
    expect(
      screen.queryByTestId('agent-poller-command_0_1')
    ).not.toBeInTheDocument();
  });

  it('does not open a form when the row of a poller is clicked', async () => {
    await initializeListing();

    await expandPollers(0);
    await userEvent.click(await screen.findByText('poller 2'));

    await openFirstAgent();
    expect(getRequestCalls('getAgentConfiguration2')).toHaveLength(0);
  });

  describe('on a cloud platform', () => {
    it('keeps an agent linked to the central away from a user who is not an administrator', async () => {
      await initializeListing({ isAdmin: false, isCloudPlatform: true });

      expect(
        screen.queryByTestId('listing-action-delete_2')
      ).not.toBeInTheDocument();
      expect(screen.getByTestId('listing-action-delete_1')).toBeInTheDocument();

      await userEvent.click(screen.getByText('AC 2'));

      await openFirstAgent();
      expect(getRequestCalls('getAgentConfiguration2')).toHaveLength(0);

      await expandPollers(2);

      expect(
        await screen.findByTestId('agent-poller-command_2_1')
      ).toBeInTheDocument();
      expect(
        screen.queryByTestId('agent-poller-delete_2_1')
      ).not.toBeInTheDocument();
    });

    it('lets an administrator manage an agent linked to the central', async () => {
      await initializeListing({ isCloudPlatform: true });

      expect(screen.getByTestId('listing-action-delete_2')).toBeInTheDocument();

      await userEvent.click(screen.getByText('AC 2'));

      expect(await screen.findByTestId(panelDataTestIds.content)).toBeVisible();
    });
  });

  it('shows the installation command button next to the Add button', async () => {
    await initializeListing();

    expect(screen.getByRole('button', { name: labelCommand })).toBeVisible();
  });
});
