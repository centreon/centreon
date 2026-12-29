import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { panelDataTestIds } from '../../ConfigurationBase/Panel/dataTestIds';
import {
  labelEventHandlerArgumentsNeedAnEventHandler,
  labelMustBeIntegerOfAtLeastOne
} from '../../ResourceForm/translatedLabels';
import {
  labelAdvanced,
  labelMustBeIntegerBetweenZeroAndOneHundred
} from '../translatedLabels';
import initialize from './initialize';

interface RequestBody {
  advanced: Record<string, unknown>;
}

const getTestId = (field: string): string =>
  `service-template-form-data-processing-${field}`;

const commentTestId = 'service-template-form-extended-infos-comment';

const getPopper = (): HTMLElement =>
  document.querySelector('.MuiAutocomplete-popper') as HTMLElement;

// `@centreon/ui` text fields put the test id on the wrapper and the input.
const getInputByTestId = async (testId: string): Promise<HTMLInputElement> =>
  (await screen.findAllByTestId(testId))[1] as HTMLInputElement;

const getInput = (field: string): Promise<HTMLInputElement> =>
  getInputByTestId(getTestId(field));

const getComment = (): Promise<HTMLInputElement> =>
  getInputByTestId(commentTestId);

const getCheckbox = (option: string): HTMLInputElement =>
  within(screen.getByTestId(getTestId(`stalkingOptions-${option}`))).getByRole(
    'checkbox'
  ) as HTMLInputElement;

const getTriStateButton = (field: string, value: string): HTMLElement =>
  screen.getByTestId(getTestId(`${field}-${value}`));

const getEventHandler = (): HTMLElement =>
  screen.getByTestId(getTestId('eventHandler'));

const leave = (element: HTMLElement): void => {
  act(() => {
    element.focus();
    element.blur();
  });
};

const getSaveButton = (): HTMLButtonElement | null =>
  document.querySelector<HTMLButtonElement>(
    `button[data-testid="${panelDataTestIds.save}"]`
  );

const save = async (): Promise<void> => {
  await waitFor(() => expect(getSaveButton()).toBeEnabled());
  await userEvent.click(getSaveButton() as HTMLButtonElement);
};

const getRequestBody = async (alias: string): Promise<RequestBody> => {
  const { request } = await waitForRequest(alias);

  return request.body as RequestBody;
};

const expectPressed = async (field: string, value: string): Promise<void> => {
  await waitFor(() =>
    expect(getTriStateButton(field, value)).toHaveAttribute(
      'aria-pressed',
      'true'
    )
  );
};

const openNewTemplate = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAllServiceTemplates');

  await userEvent.click(await screen.findByTestId('add-resource'));
  // Without a name and an alias the form cannot be saved.
  await userEvent.type(
    await getInputByTestId('service-template-form-name'),
    'http'
  );
  await userEvent.type(
    await getInputByTestId('service-template-form-alias'),
    'HTTP'
  );
};

const openTemplate = async ({
  id = 1,
  name = 'generic-service-custom',
  props = {}
}: {
  id?: number;
  name?: string;
  props?: Parameters<typeof initialize>[0];
} = {}): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAllServiceTemplates');

  await userEvent.click(await screen.findByText(name));

  await waitForRequest(`@getServiceTemplate${id}`);
};

// What the legacy form shows on-premise only: refused by a cloud platform.
const onPremiseOnlyFields = [
  'acknowledgmentTimeout',
  'flapDetectionEnabled',
  'lowFlapThreshold',
  'highFlapThreshold',
  'eventHandlerArgs',
  'obsessOverService',
  'retainStatusInformation',
  'retainNonStatusInformation',
  'stalkingOptions-ok'
];

// The service template keeps neither, as the Services form.
const expectNoPerfDataNorParallelCheck = (body: unknown): void => {
  const text = JSON.stringify(body);

  expect(text).not.toMatch(/perf_?data/i);
  expect(text).not.toMatch(/parallel/i);
};

export default () => {
  describe('Advanced: ', () => {
    it('shows the advanced section, without perf data nor parallel check', async () => {
      await openTemplate();

      await waitFor(() => expect(getEventHandler()).toBeInTheDocument());

      // The section heading, apart from its tab.
      expect(
        await screen.findByText(labelAdvanced, { selector: 'h6' })
      ).toBeInTheDocument();
      expect(screen.queryByText(/perf data/i)).not.toBeInTheDocument();
      expect(screen.queryByText(/parallel/i)).not.toBeInTheDocument();
    });

    it('opens an existing template on its advanced settings', async () => {
      await openTemplate();

      await expectPressed('eventHandlerEnabled', 'false');
      await waitFor(() =>
        expect(getEventHandler()).toHaveValue('restart-httpd')
      );
      expect(await getInput('eventHandlerArgs')).toHaveValue('!80!graceful');
      await expectPressed('checkFreshness', 'true');
      expect(await getInput('freshnessThreshold')).toHaveValue(120);
      expect(await getInput('acknowledgmentTimeout')).toHaveValue(15);
      await expectPressed('flapDetectionEnabled', 'true');
      // Left out by the server (`skip_null_values`).
      expect(await getInput('lowFlapThreshold')).toHaveValue(null);
      expect(await getInput('highFlapThreshold')).toHaveValue(50);
      await expectPressed('obsessOverService', 'false');
      await expectPressed('retainStatusInformation', 'true');
      await expectPressed('retainNonStatusInformation', 'use_default');
      expect(getCheckbox('ok')).not.toBeChecked();
      expect(getCheckbox('warning')).toBeChecked();
      expect(getCheckbox('unknown')).not.toBeChecked();
      expect(getCheckbox('critical')).toBeChecked();
      expect(await getComment()).toHaveValue('Checked by the web team');
    });

    it('opens a template without advanced settings on the defaults', async () => {
      initialize();
      await waitForRequest('@getAllServiceTemplates');
      // Its name is also the parent link of row 1: open it from that link.
      await userEvent.click(
        await screen.findByTestId('service-template-link_2')
      );
      await waitForRequest('@getServiceTemplate2');

      await expectPressed('eventHandlerEnabled', 'use_default');
      await expectPressed('checkFreshness', 'use_default');
      await expectPressed('flapDetectionEnabled', 'use_default');
      await expectPressed('obsessOverService', 'use_default');
      expect(getEventHandler()).toHaveValue('');
      expect(await getInput('acknowledgmentTimeout')).toHaveValue(null);
      expect(getCheckbox('ok')).not.toBeChecked();
      expect(await getComment()).toHaveValue('');
    });

    it('creates a template with its advanced settings', async () => {
      await openNewTemplate();

      // Every Yes/No/Default field starts on Default.
      await expectPressed('obsessOverService', 'use_default');
      await expectPressed('checkFreshness', 'use_default');

      await userEvent.click(getTriStateButton('eventHandlerEnabled', 'true'));
      await userEvent.click(getEventHandler());

      const { request: commandsRequest } =
        await waitForRequest('@getForm-commands');

      // The template routes, on API Platform.
      expect(commandsRequest.url.pathname).toContain(
        '/api/configuration/service_templates/commands'
      );
      expect(commandsRequest.url.pathname).not.toContain('/api/latest');
      // Every active command, whatever its type.
      expect(commandsRequest.url.searchParams.get('is_activated')).toBe('true');
      expect(commandsRequest.url.searchParams.getAll('type[]')).toEqual([]);
      await waitFor(() => expect(getPopper()).not.toBeNull());
      await userEvent.click(
        await within(getPopper()).findByText('restart-httpd')
      );
      await userEvent.type(await getInput('eventHandlerArgs'), '80!!graceful');

      await userEvent.click(getTriStateButton('checkFreshness', 'false'));
      await userEvent.type(await getInput('freshnessThreshold'), '0');
      await userEvent.type(await getInput('acknowledgmentTimeout'), '10');
      await userEvent.click(getTriStateButton('flapDetectionEnabled', 'true'));
      // No cross-check: the low threshold may exceed the high one.
      await userEvent.type(await getInput('lowFlapThreshold'), '60');
      await userEvent.type(await getInput('highFlapThreshold'), '40');
      await userEvent.click(getTriStateButton('obsessOverService', 'true'));
      await userEvent.click(
        getTriStateButton('retainStatusInformation', 'false')
      );
      await userEvent.click(
        getTriStateButton('retainNonStatusInformation', 'true')
      );
      // Checked out of order, sent in the API order.
      await userEvent.click(getCheckbox('critical'));
      await userEvent.click(getCheckbox('ok'));
      await userEvent.type(await getComment(), 'A template comment');

      await save();

      const body = await getRequestBody('@createServiceTemplate');

      expect(body.advanced).toEqual({
        acknowledgment_timeout: 10,
        check_freshness: 'false',
        comment: 'A template comment',
        event_handler_args: ['80', '', 'graceful'],
        event_handler_command_id: 7,
        event_handler_enabled: 'true',
        flap_detection_enabled: 'true',
        freshness_threshold: 0,
        high_flap_threshold: 40,
        low_flap_threshold: 60,
        obsess_over_service: 'true',
        retain_non_status_information: 'true',
        retain_status_information: 'false',
        stalking_options: ['ok', 'critical']
      });
      expectNoPerfDataNorParallelCheck(body);
    });

    it('saves back the advanced settings of an existing template', async () => {
      await openTemplate();

      const highFlapThreshold = await getInput('highFlapThreshold');

      await waitFor(() => expect(highFlapThreshold).toHaveValue(50));
      await userEvent.clear(highFlapThreshold);
      await userEvent.type(highFlapThreshold, '70');

      await save();

      const body = await getRequestBody('@updateServiceTemplate1');

      expect(body.advanced).toEqual({
        acknowledgment_timeout: 15,
        check_freshness: 'true',
        comment: 'Checked by the web team',
        event_handler_args: ['80', 'graceful'],
        event_handler_command_id: 7,
        event_handler_enabled: 'false',
        flap_detection_enabled: 'true',
        freshness_threshold: 120,
        high_flap_threshold: 70,
        low_flap_threshold: null,
        obsess_over_service: 'false',
        retain_non_status_information: 'use_default',
        retain_status_information: 'true',
        stalking_options: ['warning', 'critical']
      });
      expectNoPerfDataNorParallelCheck(body);
    });

    it('forces the freshness check of a Centreon Monitoring Agent command', async () => {
      initialize({ search: '?mode=edit&id=4' });

      await waitForRequest('@getServiceTemplate4');

      await waitFor(() =>
        expect(getTriStateButton('checkFreshness', 'true')).toBeDisabled()
      );
      expect(await getInput('freshnessThreshold')).toBeDisabled();
    });

    it('lets the freshness check of another command be set', async () => {
      await openTemplate();

      await expectPressed('checkFreshness', 'true');
      expect(getTriStateButton('checkFreshness', 'false')).toBeEnabled();
      expect(await getInput('freshnessThreshold')).toBeEnabled();
    });

    it('refuses a flap threshold above 100', async () => {
      await openNewTemplate();

      const lowFlapThreshold = await getInput('lowFlapThreshold');

      await userEvent.type(lowFlapThreshold, '101');
      leave(lowFlapThreshold);

      expect(
        await screen.findByText(labelMustBeIntegerBetweenZeroAndOneHundred)
      ).toBeVisible();
    });

    it('refuses an acknowledgement timeout below 1', async () => {
      await openNewTemplate();

      const acknowledgementTimeout = await getInput('acknowledgmentTimeout');

      await userEvent.type(acknowledgementTimeout, '0');
      leave(acknowledgementTimeout);

      expect(
        await screen.findByText(labelMustBeIntegerOfAtLeastOne)
      ).toBeVisible();
    });

    it('refuses event handler arguments without an event handler', async () => {
      await openNewTemplate();

      const args = await getInput('eventHandlerArgs');

      await userEvent.type(args, '!80');
      leave(args);

      expect(
        await screen.findByText(labelEventHandlerArgumentsNeedAnEventHandler)
      ).toBeVisible();
      expect(getRequestCalls('createServiceTemplate')).toHaveLength(0);
    });

    it('refuses event handler arguments holding a line break, tab or carriage return', async () => {
      await openTemplate();

      const args = await getInput('eventHandlerArgs');

      await waitFor(() => expect(args).toHaveValue('!80!graceful'));
      await userEvent.type(args, '!a#BR#b!c#T#');
      leave(args);

      // The message names the offending arguments only.
      expect(
        await screen.findByText(
          'The following arguments are not valid: a#BR#b, c#T#'
        )
      ).toBeVisible();
    });

    it('opens the advanced settings read-only without write access', async () => {
      await openTemplate({ props: { hasWriteAccess: false } });

      await waitFor(() =>
        expect(getTriStateButton('obsessOverService', 'false')).toBeDisabled()
      );
      expect(getTriStateButton('checkFreshness', 'true')).toBeDisabled();
      expect(await getInput('freshnessThreshold')).toBeDisabled();
      expect(await getInput('acknowledgmentTimeout')).toBeDisabled();
      expect(await getInput('lowFlapThreshold')).toBeDisabled();
      expect(await getInput('eventHandlerArgs')).toBeDisabled();
      expect(getEventHandler()).toBeDisabled();
      expect(await getComment()).toBeDisabled();
      // Disabled, the stalking options still show what the template sets.
      expect(getCheckbox('warning')).toBeDisabled();
      expect(getCheckbox('warning')).toBeChecked();
      // A disabled selector asks for nothing.
      expect(getRequestCalls('getForm-commands')).toHaveLength(0);
    });

    it('opens the advanced settings of a locked template read-only', async () => {
      await openTemplate({ id: 3, name: 'OS-Linux-SNMP-cpu-custom' });

      await waitFor(() =>
        expect(getEventHandler()).toHaveValue('restart-httpd')
      );
      expect(getEventHandler()).toBeDisabled();
      await expectPressed('eventHandlerEnabled', 'true');
      expect(getTriStateButton('eventHandlerEnabled', 'false')).toBeDisabled();
      expect(getCheckbox('ok')).toBeChecked();
      expect(getCheckbox('ok')).toBeDisabled();
      expect(await getComment()).toHaveValue('Shipped with the plugin pack');
      expect(await getComment()).toBeDisabled();
      expect(getSaveButton()).not.toBeInTheDocument();
    });

    it('offers only the cloud advanced settings on a cloud platform', async () => {
      await openNewTemplate({ isCloudPlatform: true });

      expect(
        await screen.findByTestId(getTestId('checkFreshness'))
      ).toBeInTheDocument();
      expect(await getInput('freshnessThreshold')).toBeInTheDocument();
      expect(
        screen.getByTestId(getTestId('eventHandlerEnabled'))
      ).toBeInTheDocument();
      expect(getEventHandler()).toBeInTheDocument();

      onPremiseOnlyFields.forEach((field) => {
        expect(screen.queryByTestId(getTestId(field))).not.toBeInTheDocument();
      });
      expect(screen.queryByTestId(commentTestId)).not.toBeInTheDocument();
    });

    it('sends only the cloud advanced settings on a cloud platform', async () => {
      await openTemplate({ props: { isCloudPlatform: true } });

      await expectPressed('checkFreshness', 'true');
      await userEvent.click(getTriStateButton('checkFreshness', 'false'));

      await save();

      const body = await getRequestBody('@updateServiceTemplate1');

      expect(body.advanced).toEqual({
        check_freshness: 'false',
        event_handler_command_id: 7,
        event_handler_enabled: 'false',
        freshness_threshold: 120
      });
      expectNoPerfDataNorParallelCheck(body);
    });
  });
};
