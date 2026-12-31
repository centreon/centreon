import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelAdd,
  labelAlias,
  labelName,
  labelSave
} from '../../ConfigurationBase/translatedLabels';
import {
  labelContactAdditiveInheritance,
  labelContactGroupAdditiveInheritance,
  labelCritical,
  labelDefault,
  labelFirstNotificationDelay,
  labelInheritContactsFromHost,
  labelLinkedContactGroups,
  labelLinkedContacts,
  labelMustBePositiveIntegerOrZero,
  labelNo,
  labelNone,
  labelNotificationEnabled,
  labelNotificationInterval,
  labelNotificationPeriod,
  labelRecoveryNotificationDelay,
  labelUnknown,
  labelWarning,
  labelYes
} from '../../ResourceForm/translatedLabels';
import {
  labelDowntimeScheduled,
  labelFlapping,
  labelNotifications,
  labelRecovery
} from '../translatedLabels';
import initialize from './initialize';
import { untouchedNotificationsPayload } from './utils';

interface RequestBody {
  notifications?: Record<string, unknown>;
}

const getNumberField = (name: string): Promise<HTMLInputElement> =>
  screen.findByRole('spinbutton', { name });

const getSelector = (name: string): HTMLElement =>
  screen.getByRole('combobox', { name });

const getOption = (name: string): HTMLElement =>
  screen.getByRole('button', { name });

const getSwitch = (name: string): HTMLElement =>
  screen.getByRole('checkbox', { name });

const getSaveButton = (): HTMLElement =>
  screen.getByRole('button', { name: labelSave });

// A click before the form has validated what was typed last is lost.
const save = async (): Promise<void> => {
  await waitFor(() => expect(getSaveButton()).toBeEnabled());
  await userEvent.click(getSaveButton());
};

const pickOption = async (name: string): Promise<void> => {
  await userEvent.click(await screen.findByRole('option', { name }));
};

const getChips = (label: string): NodeListOf<Element> =>
  (
    screen.getByLabelText(label).closest('.MuiAutocomplete-root') as Element
  ).querySelectorAll('.MuiChip-root');

const expectSingleChip = async (label: string, chip: string): Promise<void> => {
  await waitFor(() => {
    const chips = getChips(label);

    expect(chips).toHaveLength(1);
    expect(chips[0]).toHaveTextContent(new RegExp(`^${chip}$`));
  });
};

const getEnabledButton = (name: string): HTMLElement =>
  within(
    screen.getByRole('group', { name: labelNotificationEnabled })
  ).getByRole('button', { name });

const clickEnabled = (label: string): Promise<void> =>
  userEvent.click(getEnabledButton(label));

const expectEnabled = async (label: string): Promise<void> => {
  await waitFor(() =>
    expect(getEnabledButton(label)).toHaveAttribute('aria-pressed', 'true')
  );
};

const getTextField = (name: string): Promise<HTMLInputElement> =>
  screen.findByRole('textbox', { name });

const openNewTemplate = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAllServiceTemplates');

  await userEvent.click(await screen.findByRole('button', { name: labelAdd }));

  // Without a name and an alias the form cannot be saved.
  await userEvent.type(await getTextField(labelName), 'new-template');
  await userEvent.type(await getTextField(labelAlias), 'New template');
};

const openTemplate = async (
  props: Parameters<typeof initialize>[0] = {},
  { id, name }: { id: number; name: string } = {
    id: 1,
    name: 'generic-service-custom'
  }
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAllServiceTemplates');

  // A parent's name also shows as a link in its child's row: the row's own
  // name comes last.
  const [row] = (await screen.findAllByText(name)).slice(-1);

  await userEvent.click(row as HTMLElement);

  await waitForRequest(`@getServiceTemplate${id}`);
  await screen.findByDisplayValue(name);
};

const getRequestBody = async (alias: string): Promise<RequestBody> => {
  const { request } = await waitForRequest(alias);

  return request.body as RequestBody;
};

// The notification selectors answer 403 without write access.
const getSelectorCallCount = (): number =>
  ['getForm-contacts', 'getForm-contact_groups', 'getForm-timeperiods'].reduce(
    (count, alias) => count + getRequestCalls(alias).length,
    0
  );

export default () => {
  describe('Detail: ', () => {
    it('opens a template on its notification settings', async () => {
      await openTemplate({ isAdditiveInheritanceEnabled: true });

      await expectEnabled(labelNo);

      await expectSingleChip(labelLinkedContacts, 'admin');
      await expectSingleChip(labelLinkedContactGroups, 'Supervisors');

      expect(await getNumberField(labelNotificationInterval)).toHaveValue(3);
      expect(await getNumberField(labelFirstNotificationDelay)).toHaveValue(1);
      // Left out of the response, so still empty.
      expect(await getNumberField(labelRecoveryNotificationDelay)).toHaveValue(
        null
      );
      expect(getSelector(labelNotificationPeriod)).toHaveValue('24x7');

      expect(getOption(labelWarning)).toHaveAttribute('aria-pressed', 'true');
      expect(getOption(labelCritical)).toHaveAttribute('aria-pressed', 'true');
      expect(getOption(labelRecovery)).toHaveAttribute('aria-pressed', 'true');
      expect(getOption(labelUnknown)).toHaveAttribute('aria-pressed', 'false');

      expect(getSwitch(labelContactAdditiveInheritance)).toBeChecked();
      expect(getSwitch(labelContactGroupAdditiveInheritance)).not.toBeChecked();
    });

    it('opens a template with no notification settings on their defaults', async () => {
      await openTemplate({}, { id: 2, name: 'generic-service' });

      await expectEnabled(labelDefault);
      expect(await getNumberField(labelNotificationInterval)).toHaveValue(null);

      // Template 2 has no alias: it is required to save.
      await userEvent.type(await getTextField(labelAlias), 'Generic');
      await clickEnabled(labelYes);

      await save();

      const body = await getRequestBody('@updateServiceTemplate2');

      expect(body.notifications).toEqual({
        ...untouchedNotificationsPayload,
        enabled: 'true'
      });
    });

    it('sends the notification settings a template was opened with', async () => {
      await openTemplate({ isAdditiveInheritanceEnabled: true });

      await expectSingleChip(labelLinkedContacts, 'admin');

      const interval = await getNumberField(labelNotificationInterval);

      await userEvent.clear(interval);
      await userEvent.type(interval, '4');

      await save();

      const body = await getRequestBody('@updateServiceTemplate1');

      expect(body.notifications).toEqual({
        contact_additive_inheritance: true,
        contact_group_additive_inheritance: false,
        contact_groups: [3],
        contacts: [1],
        enabled: 'false',
        first_delay: 1,
        interval: 4,
        options: ['warning', 'critical', 'recovery'],
        recovery_delay: null,
        timeperiod_id: 20
      });
    });
  });

  describe('Recipients and options: ', () => {
    it('creates a template with its notification settings', async () => {
      await openNewTemplate();

      await clickEnabled(labelYes);

      await userEvent.click(getSelector(labelLinkedContacts));
      const { request: contactsRequest } =
        await waitForRequest('@getForm-contacts');

      expect(contactsRequest.url.pathname).toContain(
        '/api/configuration/service_templates/contacts'
      );
      await pickOption('admin');
      // A multi-select stays open after a pick.
      await userEvent.keyboard('{Escape}');

      await userEvent.click(getSelector(labelLinkedContactGroups));
      const { request: contactGroupsRequest } = await waitForRequest(
        '@getForm-contact_groups'
      );

      expect(contactGroupsRequest.url.pathname).toContain(
        '/api/configuration/service_templates/contact_groups'
      );
      await pickOption('Supervisors');
      await userEvent.keyboard('{Escape}');

      await userEvent.type(
        await getNumberField(labelNotificationInterval),
        '5'
      );

      await userEvent.click(getSelector(labelNotificationPeriod));
      const { request: timePeriodsRequest } = await waitForRequest(
        '@getForm-timeperiods'
      );

      expect(timePeriodsRequest.url.pathname).toContain(
        '/api/configuration/service_templates/timeperiods'
      );
      await pickOption('workhours');

      for (const option of [
        labelWarning,
        labelUnknown,
        labelFlapping,
        labelDowntimeScheduled
      ]) {
        await userEvent.click(getOption(option));
      }

      await userEvent.type(
        await getNumberField(labelFirstNotificationDelay),
        '0'
      );
      await userEvent.type(
        await getNumberField(labelRecoveryNotificationDelay),
        '2'
      );

      await save();

      const body = await getRequestBody('@createServiceTemplate');

      // No additive inheritance: the platform does not use it. Never
      // `use_only_contacts_from_host`: a template has no host.
      expect(body.notifications).toEqual({
        contact_groups: [3],
        contacts: [1],
        enabled: 'true',
        first_delay: 0,
        interval: 5,
        options: ['warning', 'unknown', 'flapping', 'downtime_scheduled'],
        recovery_delay: 2,
        timeperiod_id: 21
      });
    });

    it('sends None alone once it is chosen', async () => {
      await openNewTemplate();

      await userEvent.click(getOption(labelWarning));
      await userEvent.click(getOption(labelCritical));
      await userEvent.click(screen.getByLabelText(labelNone));

      await waitFor(() =>
        expect(getOption(labelWarning)).toHaveAttribute('aria-pressed', 'false')
      );

      await save();

      const body = await getRequestBody('@createServiceTemplate');

      expect(body.notifications?.options).toEqual(['none']);
    });

    it('has no "inherit only contacts from host" switch', async () => {
      await openTemplate({ isAdditiveInheritanceEnabled: true });

      await expectSingleChip(labelLinkedContacts, 'admin');

      expect(
        screen.queryByText(labelInheritContactsFromHost)
      ).not.toBeInTheDocument();
      // Never disabled by a host's recipients.
      expect(getSelector(labelLinkedContacts)).toBeEnabled();
    });
  });

  describe('Additive inheritance: ', () => {
    it('hides the additive inheritance toggles the platform does not use', async () => {
      await openNewTemplate();

      expect(
        screen.queryByRole('checkbox', {
          name: labelContactAdditiveInheritance
        })
      ).not.toBeInTheDocument();
      expect(
        screen.queryByRole('checkbox', {
          name: labelContactGroupAdditiveInheritance
        })
      ).not.toBeInTheDocument();
    });

    it('sends the additive inheritance toggles where the platform uses them', async () => {
      await openNewTemplate({ isAdditiveInheritanceEnabled: true });

      await userEvent.click(getSwitch(labelContactGroupAdditiveInheritance));

      await save();

      const body = await getRequestBody('@createServiceTemplate');

      expect(body.notifications).toEqual({
        ...untouchedNotificationsPayload,
        contact_additive_inheritance: false,
        contact_group_additive_inheritance: true
      });
    });
  });

  describe('Delays: ', () => {
    it('refuses a negative notification interval or delay', async () => {
      await openNewTemplate();

      await userEvent.type(
        await getNumberField(labelNotificationInterval),
        '-1'
      );
      const recoveryDelay = await getNumberField(
        labelRecoveryNotificationDelay
      );

      await userEvent.type(recoveryDelay, '-3');
      act(() => {
        recoveryDelay.blur();
      });

      // Each message shows once its field is blurred.
      await waitFor(() =>
        expect(
          screen.getAllByText(labelMustBePositiveIntegerOrZero)
        ).toHaveLength(2)
      );
    });
  });

  describe('Read-only: ', () => {
    it('opens the notification settings read-only without write access', async () => {
      await openTemplate({
        hasWriteAccess: false,
        isAdditiveInheritanceEnabled: true
      });

      await expectSingleChip(labelLinkedContacts, 'admin');

      expect(await getNumberField(labelNotificationInterval)).toBeDisabled();
      expect(getSelector(labelLinkedContacts)).toBeDisabled();
      expect(getSelector(labelLinkedContactGroups)).toBeDisabled();
      expect(getSelector(labelNotificationPeriod)).toBeDisabled();
      expect(getSwitch(labelContactAdditiveInheritance)).toBeDisabled();
      expect(getOption(labelWarning)).toHaveAttribute('aria-disabled', 'true');

      await userEvent.click(getSelector(labelLinkedContacts));

      expect(getSelectorCallCount()).toBe(0);
    });

    it('opens the notification settings of a locked template read-only', async () => {
      await openTemplate({}, { id: 3, name: 'OS-Linux-SNMP-cpu-custom' });

      await waitFor(async () =>
        expect(await getNumberField(labelNotificationInterval)).toHaveValue(5)
      );
      expect(await getNumberField(labelNotificationInterval)).toBeDisabled();
      expect(getSelector(labelLinkedContacts)).toBeDisabled();
    });
  });

  describe('Cloud: ', () => {
    it('has no notification settings on a cloud platform', async () => {
      await openNewTemplate({ isCloudPlatform: true });

      expect(screen.queryByText(labelNotifications)).not.toBeInTheDocument();
      expect(
        screen.queryByRole('group', { name: labelNotificationEnabled })
      ).not.toBeInTheDocument();

      await save();

      const body = await getRequestBody('@createServiceTemplate');

      expect(body).not.toHaveProperty('notifications');
    });
  });
};
