import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { panelDataTestIds } from '../../ConfigurationBase/Panel/dataTestIds';
import {
  labelGeographicCoordinates,
  labelMustBeIntegerOfAtLeastOne
} from '../../ResourceForm/translatedLabels';
import {
  labelMonitoringEngine,
  labelMonitoringEngineSchedulingOptions,
  labelSchedulingOptions
} from '../translatedLabels';
import initialize from './initialize';

const testIds = {
  actionUrl: 'service-template-form-extended-infos-actionUrl',
  altIcon: 'service-template-form-extended-infos-altIcon',
  geoCoordinates: 'service-template-form-extended-infos-geoCoordinates',
  icon: 'service-template-form-extended-infos-icon',
  iconPreview: 'service-template-form-extended-infos-icon-preview',
  note: 'service-template-form-extended-infos-note',
  noteUrl: 'service-template-form-extended-infos-noteUrl'
};

const schedulingTestId = (field: string): string =>
  `service-template-form-scheduling-options-${field}`;

const triStateFields = [
  'activeCheckEnabled',
  'passiveCheckEnabled',
  'isVolatile'
];

// What a template sends when none of this section's fields is set.
const defaultMonitoringEngine = {
  action_url: null,
  active_check_enabled: 'use_default',
  alt_icon: null,
  check_timeperiod_id: null,
  icon_id: null,
  is_volatile: 'use_default',
  max_check_attempts: null,
  normal_check_interval: null,
  note: null,
  note_url: null,
  passive_check_enabled: 'use_default',
  retry_check_interval: null
};

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAllServiceTemplates');
};

const openRow = async (name: string, id: number): Promise<void> => {
  await userEvent.click(await screen.findByText(name));

  await waitForRequest(`@getServiceTemplate${id}`);
};

const openCreationForm = async (): Promise<void> => {
  await userEvent.click(await screen.findByTestId('add-resource'));
};

// `@centreon/ui` text fields put the test id on the wrapper and the input.
const getInput = async (testId: string): Promise<HTMLInputElement> =>
  (await screen.findAllByTestId(testId))[1] as HTMLInputElement;

const getName = (): Promise<HTMLInputElement> =>
  getInput('service-template-form-name');

// The last one opened: a closing popper may still be in the page.
const getPopper = async (): Promise<HTMLElement> => {
  await waitFor(() =>
    expect(document.querySelector('.MuiAutocomplete-popper')).not.toBeNull()
  );

  return [
    ...document.querySelectorAll<HTMLElement>('.MuiAutocomplete-popper')
  ].at(-1) as HTMLElement;
};

const pickOption = async (testId: string, option: string): Promise<void> => {
  await userEvent.click(screen.getByTestId(testId));
  await userEvent.click(await within(await getPopper()).findByText(option));
  await waitFor(() => expect(screen.getByTestId(testId)).toHaveValue(option));
};

const clickClearIndicator = async (testId: string): Promise<void> => {
  // The clear indicator only shows on hover; userEvent clicks it anyway.
  await userEvent.click(
    screen
      .getByTestId(testId)
      .closest('.MuiAutocomplete-root')
      ?.querySelector('.MuiAutocomplete-clearIndicator') as HTMLElement
  );
};

const getIconPreview = (): Element | null =>
  screen.getByTestId(testIds.iconPreview).querySelector('img');

const getSaveButton = (): HTMLButtonElement | null =>
  document.querySelector<HTMLButtonElement>(
    `button[data-testid="${panelDataTestIds.save}"]`
  );

const save = async (): Promise<void> => {
  await waitFor(() => expect(getSaveButton()).toBeEnabled());
  await userEvent.click(getSaveButton() as HTMLButtonElement);
};

const leave = (element: HTMLElement): void => {
  act(() => {
    element.focus();
    element.blur();
  });
};

const getFieldError = (element: HTMLElement, message: string) =>
  within(element.closest('.MuiFormControl-root') as HTMLElement).findByText(
    message
  );

const getMonitoringEngine = async (
  alias: string
): Promise<Record<string, unknown>> => {
  const { request } = await waitForRequest(alias);
  const body = request.body as Record<string, unknown>;

  // A template has no extended informations group of its own.
  expect(body).not.toHaveProperty('extended_informations');

  return body.monitoring_engine as Record<string, unknown>;
};

const expectTriState = (field: string, value: string): void => {
  expect(
    screen.getByTestId(schedulingTestId(`${field}-${value}`))
  ).toHaveAttribute('aria-pressed', 'true');
};

export default () => {
  describe('Monitoring engine / Scheduling options: ', () => {
    it('opens a template on its monitoring engine and scheduling options', async () => {
      await initializeListing();

      await openRow('generic-service-custom', 1);

      const note = await getInput(testIds.note);

      await waitFor(() => expect(note).toHaveValue('Generic service'));
      // The section heading, apart from its tab once the form has several.
      expect(
        screen.getByText(labelMonitoringEngineSchedulingOptions, {
          selector: 'h6'
        })
      ).toBeInTheDocument();
      expect(screen.getByText(labelMonitoringEngine)).toBeInTheDocument();
      expect(screen.getByText(labelSchedulingOptions)).toBeInTheDocument();
      // Left out of the detail, so still empty.
      expect(await getInput(testIds.noteUrl)).toHaveValue('');
      expect(await getInput(testIds.altIcon)).toHaveValue('Generic');
      expect(await getInput(testIds.actionUrl)).toHaveValue(
        'https://example.com/actions/generic'
      );
      expect(screen.getByTestId(testIds.icon)).toHaveValue('cpu.png');
      await waitFor(() =>
        expect(getIconPreview()).toHaveAttribute('alt', 'cpu.png')
      );
      expect(screen.getByTestId(schedulingTestId('checkPeriod'))).toHaveValue(
        'workhours'
      );
      expect(await getInput(schedulingTestId('maxCheckAttempts'))).toHaveValue(
        3
      );
      expect(
        await getInput(schedulingTestId('normalCheckInterval'))
      ).toHaveValue(5);
      expect(
        await getInput(schedulingTestId('retryCheckInterval'))
      ).toHaveValue(null);
      expectTriState('activeCheckEnabled', 'false');
      expectTriState('passiveCheckEnabled', 'use_default');
      expectTriState('isVolatile', 'true');
    });

    it('never shows nor sends geographic coordinates', async () => {
      await initializeListing();

      await openRow('generic-service-custom', 1);

      const name = await getName();

      await waitFor(() => expect(name).toHaveValue('generic-service-custom'));
      expect(
        screen.queryByTestId(testIds.geoCoordinates)
      ).not.toBeInTheDocument();
      expect(
        screen.queryByLabelText(labelGeographicCoordinates)
      ).not.toBeInTheDocument();

      await userEvent.type(name, '-2');
      await save();

      const monitoringEngine = await getMonitoringEngine(
        '@updateServiceTemplate1'
      );

      expect(monitoringEngine).not.toHaveProperty('geo_coordinates');
      // What it opened on, sent back as it was.
      expect(monitoringEngine).toEqual({
        action_url: 'https://example.com/actions/generic',
        active_check_enabled: 'false',
        alt_icon: 'Generic',
        check_timeperiod_id: 21,
        icon_id: 12,
        is_volatile: 'true',
        max_check_attempts: 3,
        normal_check_interval: 5,
        note: 'Generic service',
        note_url: null,
        passive_check_enabled: 'use_default',
        retry_check_interval: null
      });
    });

    it('opens a template without any of these fields on the defaults, and sends them', async () => {
      // A parent template: its name is in two rows, so opened from a link.
      initialize({ search: '?mode=edit&id=2' });
      await waitForRequest('@getServiceTemplate2');

      const name = await getName();

      await waitFor(() => expect(name).toHaveValue('generic-service'));
      expect(await getInput(testIds.note)).toHaveValue('');
      expect(screen.getByTestId(testIds.icon)).toHaveValue('');
      expect(getIconPreview()).not.toBeInTheDocument();
      expect(screen.getByTestId(schedulingTestId('checkPeriod'))).toHaveValue(
        ''
      );
      expect(await getInput(schedulingTestId('maxCheckAttempts'))).toHaveValue(
        null
      );
      triStateFields.forEach((field) => {
        expectTriState(field, 'use_default');
      });

      // The detail sends no alias: one is needed to save.
      await userEvent.type(
        await getInput('service-template-form-alias'),
        'Generic'
      );
      await save();

      expect(await getMonitoringEngine('@updateServiceTemplate2')).toEqual(
        defaultMonitoringEngine
      );
    });

    it('creates a template with its monitoring engine and scheduling options', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.type(await getName(), 'generic-active');
      await userEvent.type(
        await getInput('service-template-form-alias'),
        'Generic active'
      );
      expectTriState('isVolatile', 'use_default');

      await userEvent.type(await getInput(testIds.note), '  CPU load  ');
      await userEvent.type(
        await getInput(testIds.noteUrl),
        'https://example.com/notes'
      );
      await userEvent.type(
        await getInput(testIds.actionUrl),
        'https://example.com/actions'
      );
      await userEvent.type(await getInput(testIds.altIcon), 'CPU');

      await userEvent.click(screen.getByTestId(testIds.icon));
      const { request: mediasRequest } =
        await waitForRequest('@getForm-medias');

      expect(mediasRequest.url.pathname).toContain(
        '/api/configuration/service_templates/medias'
      );
      await userEvent.click(
        await within(await getPopper()).findByText('disk.png')
      );
      await waitFor(() =>
        expect(getIconPreview()).toHaveAttribute('alt', 'disk.png')
      );

      await pickOption(schedulingTestId('checkPeriod'), '24x7');
      const { request: timePeriodsRequest } = await waitForRequest(
        '@getForm-timeperiods'
      );

      expect(timePeriodsRequest.url.pathname).toContain(
        '/api/configuration/service_templates/timeperiods'
      );

      await userEvent.type(
        await getInput(schedulingTestId('maxCheckAttempts')),
        '4'
      );
      await userEvent.type(
        await getInput(schedulingTestId('normalCheckInterval')),
        '10'
      );
      await userEvent.type(
        await getInput(schedulingTestId('retryCheckInterval')),
        '2'
      );
      await userEvent.click(
        screen.getByTestId(schedulingTestId('activeCheckEnabled-true'))
      );
      await userEvent.click(
        screen.getByTestId(schedulingTestId('passiveCheckEnabled-false'))
      );
      await userEvent.click(
        screen.getByTestId(schedulingTestId('isVolatile-true'))
      );

      await save();

      expect(await getMonitoringEngine('@createServiceTemplate')).toEqual({
        action_url: 'https://example.com/actions',
        active_check_enabled: 'true',
        alt_icon: 'CPU',
        check_timeperiod_id: 20,
        icon_id: 13,
        is_volatile: 'true',
        max_check_attempts: 4,
        normal_check_interval: 10,
        note: 'CPU load',
        note_url: 'https://example.com/notes',
        passive_check_enabled: 'false',
        retry_check_interval: 2
      });
    });

    it('clears the monitoring engine and scheduling options of a template', async () => {
      await initializeListing();

      await openRow('generic-service-custom', 1);

      const note = await getInput(testIds.note);

      await waitFor(() => expect(note).toHaveValue('Generic service'));
      await userEvent.clear(note);
      await userEvent.clear(await getInput(testIds.altIcon));
      // Blank is no value: sent as null.
      const actionUrl = await getInput(testIds.actionUrl);

      await userEvent.clear(actionUrl);
      await userEvent.type(actionUrl, '   ');
      await clickClearIndicator(testIds.icon);
      await waitFor(() => expect(getIconPreview()).not.toBeInTheDocument());
      await clickClearIndicator(schedulingTestId('checkPeriod'));
      await userEvent.clear(
        await getInput(schedulingTestId('maxCheckAttempts'))
      );
      await userEvent.clear(
        await getInput(schedulingTestId('normalCheckInterval'))
      );
      for (const field of triStateFields) {
        await userEvent.click(
          screen.getByTestId(schedulingTestId(`${field}-use_default`))
        );
      }

      await save();

      expect(await getMonitoringEngine('@updateServiceTemplate1')).toEqual(
        defaultMonitoringEngine
      );
    });

    it('refuses a check attempt count or an interval below 1', async () => {
      await initializeListing();
      await openCreationForm();

      const maxCheckAttempts = await getInput(
        schedulingTestId('maxCheckAttempts')
      );
      const retryCheckInterval = await getInput(
        schedulingTestId('retryCheckInterval')
      );

      await userEvent.type(maxCheckAttempts, '0');
      await userEvent.type(retryCheckInterval, '0');
      leave(maxCheckAttempts);
      leave(retryCheckInterval);

      expect(
        await getFieldError(maxCheckAttempts, labelMustBeIntegerOfAtLeastOne)
      ).toBeVisible();
      expect(
        await getFieldError(retryCheckInterval, labelMustBeIntegerOfAtLeastOne)
      ).toBeVisible();
    });

    it('refuses an alt icon longer than 200 characters', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.click(await getInput(testIds.altIcon));
      await userEvent.paste('a'.repeat(201));
      await userEvent.tab();

      expect(
        await screen.findByText('Alt icon can be at most 200 characters')
      ).toBeVisible();
    });

    it('lets a locked template change none of these fields', async () => {
      await initializeListing();

      await openRow('OS-Linux-SNMP-cpu-custom', 3);

      const note = await getInput(testIds.note);

      await waitFor(() => expect(note).toHaveValue('CPU load'));
      expect(screen.getByTestId(schedulingTestId('checkPeriod'))).toHaveValue(
        '24x7'
      );
      expect(note).toBeDisabled();
      expect(await getInput(testIds.actionUrl)).toBeDisabled();
      expect(screen.getByTestId(testIds.icon)).toBeDisabled();
      expect(
        screen.getByTestId(schedulingTestId('checkPeriod'))
      ).toBeDisabled();
      expect(
        await getInput(schedulingTestId('normalCheckInterval'))
      ).toBeDisabled();
      expect(
        screen.getByTestId(schedulingTestId('isVolatile-true'))
      ).toBeDisabled();
    });

    it('sends a user who may only look at templates to no selector', async () => {
      await initializeListing({ hasWriteAccess: false });

      await openRow('generic-service-custom', 1);

      const checkPeriod = await screen.findByTestId(
        schedulingTestId('checkPeriod')
      );

      await waitFor(() => expect(checkPeriod).toHaveValue('workhours'));
      expect(checkPeriod).toBeDisabled();
      expect(screen.getByTestId(testIds.icon)).toBeDisabled();

      await userEvent.click(checkPeriod);
      await userEvent.click(screen.getByTestId(testIds.icon));

      expect(getRequestCalls('getForm-timeperiods')).toHaveLength(0);
      expect(getRequestCalls('getForm-medias')).toHaveLength(0);
    });

    it('offers no Yes / No / Default buttons nor alt icon on a cloud platform, and sends none', async () => {
      await initializeListing({ isCloudPlatform: true });
      await openCreationForm();

      await userEvent.type(await getName(), 'generic-active');
      await userEvent.type(
        await getInput('service-template-form-alias'),
        'Generic active'
      );

      expect(await getInput(testIds.note)).toBeVisible();
      expect(
        await getInput(schedulingTestId('maxCheckAttempts'))
      ).toBeVisible();
      expect(screen.queryByTestId(testIds.altIcon)).not.toBeInTheDocument();
      triStateFields.forEach((field) => {
        expect(
          screen.queryByTestId(schedulingTestId(`${field}-use_default`))
        ).not.toBeInTheDocument();
      });

      await userEvent.type(await getInput(testIds.note), 'CPU load');
      await userEvent.type(
        await getInput(schedulingTestId('maxCheckAttempts')),
        '2'
      );

      await save();

      // Refused by the API on cloud, so never sent.
      expect(await getMonitoringEngine('@createServiceTemplate')).toEqual({
        action_url: null,
        check_timeperiod_id: null,
        icon_id: null,
        max_check_attempts: 2,
        normal_check_interval: null,
        note: 'CPU load',
        note_url: null,
        retry_check_interval: null
      });
    });
  });
};
