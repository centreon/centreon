import { getRequestCalls, waitForRequest } from '@test-setup/api';
import {
  act,
  fireEvent,
  screen,
  waitFor,
  within
} from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { formPanelTestId } from '../../shared/Form/FormPanel';
import {
  labelAdd,
  labelClose,
  labelComment,
  labelDiscard,
  labelHosts,
  labelKeepEditing,
  labelRightsNotLoaded,
  labelServerUnreachable,
  labelServices
} from '../../shared/translatedLabels';
import { isAddFormOpenAtom } from '../atoms';
import type { AddDowntimesPayload } from '../models';
import {
  labelDiscardChangesTitle,
  labelDowntimeRequested,
  labelDuration,
  labelDurationFitsWindow,
  labelDurationPositive,
  labelEnd,
  labelEndAfterStart,
  labelFixed,
  labelFlexible,
  labelHostGroups,
  labelInvalidDowntimeLink,
  labelNewDowntime,
  labelNotAllowedToScheduleDowntime,
  labelPollers,
  labelResourcesHelp,
  labelSchedule,
  labelServiceGroups,
  labelStart,
  labelWithServices
} from '../translatedLabels';
import initialize, { addRefusedMessage } from './initialize';

const openForm = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);
  await waitForRequest('@getDowntimes');

  await userEvent.click(await screen.findByRole('button', { name: labelAdd }));
  await screen.findByText(labelNewDowntime);
};

const pick = async (
  label: string,
  alias: string,
  option: string
): Promise<void> => {
  await userEvent.click(screen.getByLabelText(label));
  await waitForRequest(alias);
  await userEvent.click(await screen.findByRole('option', { name: option }));
  // A multiple selection keeps its options open: closed to reach the next field.
  await userEvent.click(screen.getByText(labelNewDowntime));
};

const pickHost = (name = 'web-01'): Promise<void> =>
  pick(labelHosts, '@getHostChoices', name);

const dateField = (label: string): HTMLElement =>
  screen.getByRole('textbox', { name: label });

// Typed as the field shows it, in the user's time zone.
const setDate = async (label: string, value: string): Promise<void> => {
  await userEvent.click(dateField(label));
  await userEvent.keyboard('{Control>}a{/Control}');
  await userEvent.paste(value);
};

const typeDuration = async (value: string): Promise<void> => {
  const field = await screen.findByLabelText(labelDuration);
  await userEvent.clear(field);
  await userEvent.type(field, value);
};

const getSubmitButton = (): HTMLElement =>
  screen.getByRole('button', { name: labelSchedule });

const getPanel = (): HTMLElement => screen.getByTestId(formPanelTestId);

const submit = async (): Promise<AddDowntimesPayload> => {
  await waitFor(() => {
    expect(getSubmitButton()).toBeEnabled();
  });
  await userEvent.click(getSubmitButton());
  const { request } = await waitForRequest('@addDowntimes');

  return request.body as AddDowntimesPayload;
};

const isoWithOffset = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:00[+-]\d{2}:\d{2}$/;

const secondsBetween = ({
  end_time,
  start_time
}: AddDowntimesPayload): number =>
  (Date.parse(end_time) - Date.parse(start_time)) / 1000;

// The dates picked are in the coming year, so that they stay ahead of the
// clock whenever the tests run.
const year = new Date().getFullYear() + 1;
const pad = (value: number): string => String(value).padStart(2, '0');

// A date and time as the picker shows them, `MM/DD/YYYY hh:mm AM`.
const pickerDate = (
  month: number,
  dayOfMonth: number,
  hours: number,
  minutes = 0,
  onYear = year
): string =>
  `${pad(month)}/${pad(dayOfMonth)}/${onYear} ${pad(hours % 12 || 12)}:${pad(
    minutes
  )} ${hours < 12 ? 'AM' : 'PM'}`;

// The last Sunday of a month, when Europe changes its clocks: March (from
// 02:00 to 03:00) and October (from 03:00 back to 02:00).
const lastSunday = (month: number): number => {
  const lastDay = new Date(Date.UTC(year, month, 0));

  return lastDay.getUTCDate() - lastDay.getUTCDay();
};
const springForward = lastSunday(3);

export default () => {
  describe('Add form: ', () => {
    it('schedules a fixed downtime on the hosts picked, from now for the default duration', async () => {
      await openForm();

      await pickHost();
      const payload = await submit();

      // No duration: the API takes the window of a fixed downtime.
      expect(payload).toEqual({
        comment: 'Downtime set by admin',
        end_time: expect.stringMatching(isoWithOffset),
        fixed: true,
        host_group_ids: [],
        poller_ids: [],
        resources: [{ host_id: 10 }],
        service_group_ids: [],
        start_time: expect.stringMatching(isoWithOffset),
        with_services: false
      });
      expect(secondsBetween(payload)).toBe(3600);
      expect(
        Math.abs(Date.parse(payload.start_time) - Date.now())
      ).toBeLessThan(120_000);
      expect(
        await screen.findByText(labelDowntimeRequested)
      ).toBeInTheDocument();
      await waitFor(() => {
        expect(screen.queryByText(labelNewDowntime)).not.toBeInTheDocument();
      });
    });

    it('schedules a downtime on each kind of target', async () => {
      await openForm();

      await pickHost();
      await pick(labelServices, '@getServiceChoices', 'db-01 / MySQL');
      await pick(labelHostGroups, '@getHostGroupChoices', 'Linux servers');
      await pick(labelServiceGroups, '@getServiceGroupChoices', 'Web checks');
      await pick(labelPollers, '@getPollerChoices', 'Poller Paris');
      const payload = await submit();

      expect(payload).toMatchObject({
        host_group_ids: [3],
        poller_ids: [5],
        resources: [{ host_id: 10 }, { host_id: 11, service_id: 21 }],
        service_group_ids: [4]
      });
      // The selectors filter with the operator the API takes.
      await userEvent.click(
        await screen.findByRole('button', { name: labelAdd })
      );
      await userEvent.type(screen.getByLabelText(labelPollers), 'par');
      await waitFor(() => {
        expect(
          getRequestCalls('@getPollerChoices').some(
            ({ request }) => request.url.searchParams.get('name[lk]') === 'par'
          )
        ).toBe(true);
      });
    });

    it('explains what is scheduled, and opens with the comment Resource Status writes', async () => {
      await openForm();

      expect(screen.getByText(labelResourcesHelp)).toBeVisible();
      expect(
        screen.getByText(
          'Alerts and notifications are suspended from the start to the end (1h).'
        )
      ).toBeVisible();
      expect(screen.getByLabelText(labelComment)).toHaveValue(
        'Downtime set by admin'
      );
    });

    it('lays the targets and the dates out two by two', async () => {
      await openForm();

      const box = (element: HTMLElement): DOMRect =>
        (
          element.closest('.MuiFormControl-root') as HTMLElement
        ).getBoundingClientRect();

      expect(box(screen.getByLabelText(labelServices)).left).toBeGreaterThan(
        box(screen.getByLabelText(labelHosts)).right
      );
      expect(box(dateField(labelEnd)).left).toBeGreaterThan(
        box(dateField(labelStart)).right
      );
    });

    it('cannot be sent without a target', async () => {
      await openForm();

      await waitFor(() => {
        expect(getSubmitButton()).toBeDisabled();
      });

      await pickHost();
      await waitFor(() => {
        expect(getSubmitButton()).toBeEnabled();
      });
    });

    it('sends the dates picked with the offset of the time zone of the user', async () => {
      await openForm({ timezone: 'Pacific/Kiritimati' });

      await pickHost();
      await setDate(labelStart, pickerDate(1, 10, 10));
      await setDate(labelEnd, pickerDate(1, 10, 12, 30));

      expect(
        await screen.findByText(/from the start to the end \(2h 30m\)/)
      ).toBeVisible();
      const payload = await submit();

      expect(payload.start_time).toBe(`${year}-01-10T10:00:00+14:00`);
      expect(payload.end_time).toBe(`${year}-01-10T12:30:00+14:00`);
      expect(payload).not.toHaveProperty('duration');
    });

    it('schedules across a daylight saving change', async () => {
      await openForm({ timezone: 'Europe/Paris' });

      // From 01:00 to 04:00 on the night the clocks go from 02:00 to 03:00:
      // two hours, not three.
      await pickHost();
      await setDate(labelStart, pickerDate(3, springForward, 1));
      await setDate(labelEnd, pickerDate(3, springForward, 4));

      expect(
        await screen.findByText(/from the start to the end \(2h\)/)
      ).toBeVisible();

      await userEvent.click(
        screen.getByRole('button', { name: labelFlexible })
      );
      await typeDuration('3');
      expect(await screen.findByText(labelDurationFitsWindow)).toBeVisible();
      await waitFor(() => {
        expect(getSubmitButton()).toBeDisabled();
      });

      await typeDuration('2');
      const payload = await submit();

      expect(payload.start_time).toBe(
        `${year}-03-${pad(springForward)}T01:00:00+01:00`
      );
      expect(payload.end_time).toBe(
        `${year}-03-${pad(springForward)}T04:00:00+02:00`
      );
      expect(payload.duration).toBe(7200);
    });

    it('sends a summer and a winter date with their own offsets', async () => {
      await openForm({ timezone: 'Europe/Paris' });

      await pickHost();
      await setDate(labelStart, pickerDate(7, 10, 10));
      await setDate(labelEnd, pickerDate(1, 10, 10, 0, year + 1));
      const payload = await submit();

      expect(payload.start_time).toBe(`${year}-07-10T10:00:00+02:00`);
      expect(payload.end_time).toBe(`${year + 1}-01-10T10:00:00+01:00`);
    });

    it('moves a start at a time skipped by the daylight saving change to the hour after', async () => {
      await openForm({ timezone: 'Europe/Paris' });

      // 02:30 does not exist on the night the clocks go from 02:00 to 03:00:
      // it becomes 03:30, which the field then shows.
      await pickHost();
      await setDate(labelStart, pickerDate(3, springForward, 2, 30));
      await setDate(labelEnd, pickerDate(3, springForward, 5));

      await waitFor(() => {
        expect(dateField(labelStart)).toHaveValue(
          pickerDate(3, springForward, 3, 30)
        );
      });
      const payload = await submit();

      expect(payload.start_time).toBe(
        `${year}-03-${pad(springForward)}T03:30:00+02:00`
      );
      expect(secondsBetween(payload)).toBe(5400);
    });

    it('schedules a window inside the skipped hour one hour later', async () => {
      await openForm({ timezone: 'Europe/Paris' });

      await pickHost();
      await setDate(labelStart, pickerDate(3, springForward, 2, 3));
      await setDate(labelEnd, pickerDate(3, springForward, 2, 33));

      await waitFor(() => {
        expect(dateField(labelEnd)).toHaveValue(
          pickerDate(3, springForward, 3, 33)
        );
      });
      const payload = await submit();

      expect(payload.start_time).toBe(
        `${year}-03-${pad(springForward)}T03:03:00+02:00`
      );
      expect(payload.end_time).toBe(
        `${year}-03-${pad(springForward)}T03:33:00+02:00`
      );
    });

    it('refuses an end before the start', async () => {
      await openForm();

      await pickHost();
      await setDate(labelEnd, pickerDate(1, 1, 10, 0, year - 3));

      expect(await screen.findByText(labelEndAfterStart)).toBeVisible();
      await waitFor(() => {
        expect(getSubmitButton()).toBeDisabled();
      });
      expect(getRequestCalls('@addDowntimes')).toHaveLength(0);
    });

    it('asks for a duration for a flexible downtime only', async () => {
      await openForm();

      expect(screen.getByRole('button', { name: labelFixed })).toHaveAttribute(
        'aria-pressed',
        'true'
      );
      expect(screen.queryByLabelText(labelDuration)).not.toBeInTheDocument();

      await userEvent.click(
        screen.getByRole('button', { name: labelFlexible })
      );

      expect(await screen.findByLabelText(labelDuration)).toHaveValue(1);
      expect(screen.getByText(/from when a resource goes down/)).toBeVisible();

      await userEvent.click(screen.getByRole('button', { name: labelFixed }));
      await waitFor(() => {
        expect(screen.queryByLabelText(labelDuration)).not.toBeInTheDocument();
      });
    });

    it('schedules a flexible downtime for the duration typed', async () => {
      await openForm({ defaults: { duration: 1800, fixed: false } });

      expect(
        screen.getByRole('button', { name: labelFlexible })
      ).toHaveAttribute('aria-pressed', 'true');
      // The default duration in the largest unit holding it.
      expect(screen.getByLabelText(labelDuration)).toHaveValue(30);

      await pickHost();
      await typeDuration('20');
      const payload = await submit();

      expect(payload.fixed).toBe(false);
      expect(payload.duration).toBe(1200);
      expect(secondsBetween(payload)).toBe(1800);
    });

    it('refuses a flexible duration longer than the window', async () => {
      await openForm();

      await pickHost();
      await userEvent.click(
        screen.getByRole('button', { name: labelFlexible })
      );
      await typeDuration('2');

      expect(await screen.findByText(labelDurationFitsWindow)).toBeVisible();
      await waitFor(() => {
        expect(getSubmitButton()).toBeDisabled();
      });
    });

    it('reports a flexible duration that new dates no longer fit', async () => {
      await openForm({ defaults: { fixed: false } });

      // An hour by default; the duration itself is not touched.
      await pickHost();
      await setDate(labelStart, pickerDate(1, 15, 10));
      await setDate(labelEnd, pickerDate(1, 15, 10, 30));

      expect(await screen.findByText(labelDurationFitsWindow)).toBeVisible();
      await waitFor(() => {
        expect(getSubmitButton()).toBeDisabled();
      });
    });

    it.each(['1.5', '2e1'])(
      'reports a duration of %s rather than cutting it',
      async (typed) => {
        await openForm({ defaults: { fixed: false } });

        await pickHost();
        // Set at once: typed key by key, the test library drops the
        // intermediate `2e` a browser keeps.
        fireEvent.change(await screen.findByLabelText(labelDuration), {
          target: { value: typed }
        });

        expect(await screen.findByText(labelDurationPositive)).toBeVisible();
        // The header gets the form state once the form has rendered it.
        await waitFor(() => {
          expect(getSubmitButton()).toBeDisabled();
        });
      }
    );

    it('offers the services of the hosts once hosts are picked', async () => {
      await openForm();

      expect(
        screen.queryByLabelText(labelWithServices)
      ).not.toBeInTheDocument();

      await pick(labelServices, '@getServiceChoices', 'web-01 / HTTP');
      expect(
        screen.queryByLabelText(labelWithServices)
      ).not.toBeInTheDocument();

      await pick(labelHostGroups, '@getHostGroupChoices', 'Linux servers');
      await userEvent.click(await screen.findByLabelText(labelWithServices));
      const payload = await submit();

      expect(payload.with_services).toBe(true);
      expect(payload.host_group_ids).toEqual([3]);
    });

    it('never asks for the services of the hosts without the service right', async () => {
      await openForm({
        canScheduleServices: false,
        defaults: { with_services: true }
      });

      await pickHost();
      expect(
        screen.queryByLabelText(labelWithServices)
      ).not.toBeInTheDocument();
      const payload = await submit();

      expect(payload.with_services).toBe(false);
    });

    it('keeps the form and what was typed when the add is refused', async () => {
      await openForm({ addFailsWith: 422 });

      await pickHost();
      await userEvent.clear(screen.getByLabelText(labelComment));
      await userEvent.type(screen.getByLabelText(labelComment), 'Kept');
      await submit();

      expect(await screen.findByText(addRefusedMessage)).toBeInTheDocument();
      expect(screen.getByText(labelNewDowntime)).toBeInTheDocument();
      expect(screen.getByLabelText(labelComment)).toHaveValue('Kept');
      expect(
        screen.queryByText(labelDowntimeRequested)
      ).not.toBeInTheDocument();
    });

    it('asks before discarding a started downtime', async () => {
      await openForm();

      await userEvent.type(screen.getByLabelText(labelComment), ' and more');
      await userEvent.click(screen.getByRole('button', { name: labelClose }));

      expect(
        await screen.findByText(labelDiscardChangesTitle)
      ).toBeInTheDocument();
      await userEvent.click(screen.getByRole('button', { name: labelDiscard }));

      await waitFor(() => {
        expect(screen.queryByText(labelNewDowntime)).not.toBeInTheDocument();
      });
    });

    it('closes untouched without asking', async () => {
      await openForm();

      await userEvent.click(screen.getByRole('button', { name: labelClose }));

      await waitFor(() => {
        expect(screen.queryByText(labelNewDowntime)).not.toBeInTheDocument();
      });
    });

    it('keeps what was typed when the discard is declined', async () => {
      await openForm();

      await userEvent.type(screen.getByLabelText(labelComment), ' and more');
      await userEvent.click(screen.getByRole('button', { name: labelClose }));
      await userEvent.click(
        await screen.findByRole('button', { name: labelKeepEditing })
      );

      await waitFor(() => {
        expect(screen.queryByText(labelDiscardChangesTitle)).toBeNull();
      });
      expect(
        (screen.getByLabelText(labelComment) as HTMLTextAreaElement).value
      ).toMatch(/ and more$/);
    });

    it('does not keep the resource of a deep link for the next add', async () => {
      initialize({ search: '?mode=add&host_id=10&name=web-01' });

      await screen.findByText(labelNewDowntime);
      expect(within(getPanel()).getByText('web-01')).toBeInTheDocument();
      await userEvent.click(screen.getByRole('button', { name: labelClose }));
      await waitFor(() => {
        expect(screen.queryByText(labelNewDowntime)).not.toBeInTheDocument();
      });

      await userEvent.click(screen.getByRole('button', { name: labelAdd }));
      await screen.findByText(labelNewDowntime);

      expect(within(getPanel()).queryByText('web-01')).toBeNull();
      await waitFor(() => {
        expect(getSubmitButton()).toBeDisabled();
      });
    });

    it('closes the form when the page is left', async () => {
      const { store, unmount } = initialize();
      await waitForRequest('@getDowntimes');
      await userEvent.click(
        await screen.findByRole('button', { name: labelAdd })
      );
      await screen.findByText(labelNewDowntime);

      unmount();

      expect(store.get(isAddFormOpenAtom)).toBe(false);
    });

    it('opens from the empty page', async () => {
      initialize({ isEmpty: true });
      await waitForRequest('@getDowntimes');

      await userEvent.click(await screen.findByTestId('create-downtime'));

      expect(await screen.findByTestId(formPanelTestId)).toBeInTheDocument();
    });

    it('opens on the host a deep link names, ready to be sent', async () => {
      initialize({ search: '?mode=add&host_id=10&name=web-01' });

      expect(await screen.findByText(labelNewDowntime)).toBeInTheDocument();
      expect(within(getPanel()).getByText('web-01')).toBeInTheDocument();
      // Read once: a reload does not open the form again.
      expect(window.location.search).toBe('');

      const payload = await submit();
      expect(payload.resources).toEqual([{ host_id: 10 }]);
    });

    it('takes the platform defaults arriving after a deep link opened the form', async () => {
      const { receiveDefaults } = initialize({
        search: '?mode=add&host_id=10&name=web-01'
      });

      expect(await screen.findByText(labelNewDowntime)).toBeInTheDocument();
      expect(screen.getByRole('button', { name: labelFixed })).toHaveAttribute(
        'aria-pressed',
        'true'
      );

      act(() => {
        receiveDefaults({ duration: 1800, fixed: false });
      });

      await waitFor(() => {
        expect(
          screen.getByRole('button', { name: labelFlexible })
        ).toHaveAttribute('aria-pressed', 'true');
      });
      expect(screen.getByLabelText(labelDuration)).toHaveValue(30);
      expect(within(getPanel()).getByText('web-01')).toBeVisible();

      const payload = await submit();
      expect(payload.fixed).toBe(false);
      expect(payload.duration).toBe(1800);
      expect(payload.resources).toEqual([{ host_id: 10 }]);
    });

    it('keeps what the user changed when the platform defaults arrive late', async () => {
      const { receiveDefaults } = initialize({
        search: '?mode=add&host_id=10&name=web-01'
      });

      await screen.findByText(labelNewDowntime);
      const comment = screen.getByLabelText(labelComment);
      await userEvent.clear(comment);
      await userEvent.type(comment, 'Maintenance');

      act(() => {
        receiveDefaults({ fixed: false });
      });

      expect(screen.getByLabelText(labelComment)).toHaveValue('Maintenance');
      expect(screen.getByRole('button', { name: labelFixed })).toHaveAttribute(
        'aria-pressed',
        'true'
      );
    });

    it('opens an empty form on a link naming no resource', async () => {
      initialize({ search: '?mode=add' });

      expect(await screen.findByText(labelNewDowntime)).toBeInTheDocument();
      expect(window.location.search).toBe('');
      await waitFor(() => {
        expect(getSubmitButton()).toBeDisabled();
      });
    });

    it('opens on the service a deep link names, once the rights have arrived', async () => {
      const { grantPermissions } = initialize({
        permissionsArriveLater: true,
        search: '?mode=add&host_id=10&service_id=20&name=web-01%20%2F%20HTTP'
      });
      await waitForRequest('@getDowntimes');

      // Kept until the rights are known.
      expect(window.location.search).not.toBe('');
      grantPermissions();

      expect(await screen.findByText(labelNewDowntime)).toBeInTheDocument();
      expect(screen.getByText('web-01 / HTTP')).toBeInTheDocument();
      expect(window.location.search).toBe('');

      const payload = await submit();
      expect(payload.resources).toEqual([{ host_id: 10, service_id: 20 }]);
    });

    it('does not open on a service for a user scheduling on hosts only, and says why', async () => {
      initialize({
        canScheduleServices: false,
        search: '?mode=add&host_id=10&service_id=20&name=web-01%20%2F%20HTTP'
      });
      await waitForRequest('@getDowntimes');

      expect(
        await screen.findByText(labelNotAllowedToScheduleDowntime)
      ).toBeInTheDocument();
      expect(screen.queryByText(labelNewDowntime)).not.toBeInTheDocument();
      expect(window.location.search).toBe('');
    });

    it('does not open on a host for a user scheduling on services only, and says why', async () => {
      initialize({
        canScheduleHosts: false,
        search: '?mode=add&host_id=10&name=web-01'
      });
      await waitForRequest('@getDowntimes');

      expect(
        await screen.findByText(labelNotAllowedToScheduleDowntime)
      ).toBeInTheDocument();
      expect(screen.queryByText(labelNewDowntime)).not.toBeInTheDocument();
    });

    it('does not open for a user with the page in read-only mode, and says why', async () => {
      initialize({
        canWrite: false,
        search: '?mode=add&host_id=10&name=web-01'
      });
      await waitForRequest('@getDowntimes');

      expect(
        await screen.findByText(labelNotAllowedToScheduleDowntime)
      ).toBeInTheDocument();
      expect(screen.queryByText(labelNewDowntime)).not.toBeInTheDocument();
      expect(window.location.search).toBe('');
    });

    it('opens no form on a link whose service it cannot read', async () => {
      // The service id a legacy page leaves empty for a service not monitored
      // yet: the link must not become one to the host.
      initialize({ search: '?mode=add&host_id=10&service_id=&name=web-01' });
      await waitForRequest('@getDowntimes');

      expect(
        await screen.findByText(labelInvalidDowntimeLink)
      ).toBeInTheDocument();
      expect(screen.queryByText(labelNewDowntime)).not.toBeInTheDocument();
    });

    it('shows on its fields what the API refuses, the rest in a message', async () => {
      await openForm({
        addFailsWith: 422,
        addMessage:
          '[end_time] The end must be in the future.\n[resources] One or more resources do not exist or are not accessible.\n[with_services] Not allowed here.\n'
      });

      await pickHost();
      await submit();

      expect(
        await screen.findByText('The end must be in the future.')
      ).toBeVisible();
      expect(
        screen.getAllByText(
          'One or more resources do not exist or are not accessible.'
        )[0]
      ).toBeVisible();
      // What no field shows, without its property.
      expect(await screen.findByText('Not allowed here.')).toBeInTheDocument();
      expect(screen.queryByText(/\[end_time\]/)).not.toBeInTheDocument();
      expect(screen.getByText(labelNewDowntime)).toBeInTheDocument();
    });

    it('says when the server could not be reached, keeping the form', async () => {
      await openForm({ addNetworkFails: true });

      await pickHost();
      await submit();

      expect(
        await screen.findByText(labelServerUnreachable)
      ).toBeInTheDocument();
      expect(screen.getByText(labelNewDowntime)).toBeInTheDocument();

      // Nothing to change before trying again.
      await submit();
      expect(getRequestCalls('@addDowntimes')).toHaveLength(2);
    });

    it('labels the resource of a deep link as the API names it, whatever the link says', async () => {
      initialize({ search: '?mode=add&host_id=10&name=evil' });

      expect(await screen.findByText(labelNewDowntime)).toBeInTheDocument();
      const { request } = await waitForRequest('@resolveHost');
      expect(request.url.searchParams.get('id')).toBe('10');
      expect(await within(getPanel()).findByText('web-01')).toBeInTheDocument();
      expect(screen.queryByText('evil')).not.toBeInTheDocument();
    });

    it('looks up again the resource of another link followed while the first answer is fresh', async () => {
      // As the application's query client: an answer stays fresh 5 s.
      initialize({ search: '?mode=add&host_id=10', staleTime: 5_000 });

      expect(
        await within(await screen.findByTestId(formPanelTestId)).findByText(
          'web-01'
        )
      ).toBeInTheDocument();
      await userEvent.click(screen.getByRole('button', { name: labelClose }));
      await waitFor(() => {
        expect(screen.queryByText(labelNewDowntime)).not.toBeInTheDocument();
      });

      act(() => {
        window.history.pushState({}, '', '?mode=add&host_id=99');
        window.dispatchEvent(new PopStateEvent('popstate'));
      });

      await waitForRequest('@resolveUnknownHost');
      expect(
        await screen.findByText(labelInvalidDowntimeLink)
      ).toBeInTheDocument();
      expect(screen.queryByText(labelNewDowntime)).not.toBeInTheDocument();
    });

    it('opens no form on a link to a resource the API does not give', async () => {
      initialize({ search: '?mode=add&host_id=99&name=ghost' });

      expect(
        await screen.findByText(labelInvalidDowntimeLink)
      ).toBeInTheDocument();
      expect(screen.queryByText(labelNewDowntime)).not.toBeInTheDocument();
      expect(window.location.search).toBe('');
    });

    it('gives up a link to the form when the rights never arrive, and says why', async () => {
      initialize({
        permissionsArriveLater: true,
        search: '?mode=add&host_id=10'
      });
      await waitForRequest('@getDowntimes');

      expect(
        await screen.findByText(labelRightsNotLoaded, {}, { timeout: 8000 })
      ).toBeInTheDocument();
      expect(window.location.search).toBe('');
      expect(screen.queryByText(labelNewDowntime)).not.toBeInTheDocument();
    }, 12_000);
  });
};
