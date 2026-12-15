import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { formPanelTestId } from '../../shared/Form/FormPanel';
import {
  labelAdd,
  labelClose,
  labelComment,
  labelDiscard,
  labelHosts,
  labelKeepEditing,
  labelSave,
  labelServices
} from '../../shared/translatedLabels';
import { commentFormActionsAtom, isAddFormOpenAtom } from '../atoms';
import {
  labelAddComment,
  labelCommentAdditionRequested,
  labelDiscardChangesTitle,
  labelInvalidCommentLink,
  labelKeepOnRestart,
  labelNotAllowedToComment
} from '../translatedLabels';
import initialize, { addRefusedMessage } from './initialize';

const openForm = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);
  await waitForRequest('@getComments');

  await userEvent.click(await screen.findByRole('button', { name: labelAdd }));
  await screen.findByText(labelAddComment);
};

const pickHost = async (name: string): Promise<void> => {
  await userEvent.click(screen.getByLabelText(labelHosts));
  await waitForRequest('@getHostChoices');
  await userEvent.click(await screen.findByRole('option', { name }));
  // A multiple selection keeps its options open: closed to reach the next field.
  await userEvent.click(screen.getByText(labelAddComment));
};

// Resolves with the search the selector sent for what was typed.
const pickService = async (name: string): Promise<string | null> => {
  await userEvent.type(screen.getByLabelText(labelServices), 'http');
  // The first request may leave on focus, before anything is typed.
  await waitFor(() => {
    expect(
      getRequestCalls('@getServiceChoices').some(({ request }) =>
        request.url.searchParams.has('name[lk]')
      )
    ).toBe(true);
  });
  await userEvent.click(await screen.findByRole('option', { name }));
  await userEvent.click(screen.getByText(labelAddComment));

  return (
    getRequestCalls('@getServiceChoices')
      .map(({ request }) => request.url.searchParams.get('name[lk]'))
      .findLast((value) => value !== null) ?? null
  );
};

const getSubmitButton = (): HTMLElement =>
  screen.getByRole('button', { name: labelSave });

const getPanel = (): HTMLElement => screen.getByTestId(formPanelTestId);

// What the add answers when refused without a body: the default message of
// the request.
const defaultFailureMessage = 'Something went wrong';

export default () => {
  describe('Add form: ', () => {
    it('adds the comment to the resources picked, on one line', async () => {
      await openForm();

      await pickHost('web-01');
      await userEvent.type(
        screen.getByLabelText(labelComment),
        'Disk replaced{enter}by the vendor'
      );
      await userEvent.click(getSubmitButton());

      const { request } = await waitForRequest('@addComments');
      expect(request.body).toEqual({
        persistent: true,
        resources: [{ host_id: 10 }],
        text: 'Disk replaced by the vendor'
      });
      expect(
        await screen.findByText(labelCommentAdditionRequested)
      ).toBeInTheDocument();
      await waitFor(() => {
        expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
      });
    });

    it('cannot be sent without a resource or without a text', async () => {
      await openForm();

      expect(getSubmitButton()).toBeDisabled();

      await userEvent.type(screen.getByLabelText(labelComment), 'Note');
      await waitFor(() => {
        expect(getSubmitButton()).toBeDisabled();
      });

      await pickHost('web-01');
      await waitFor(() => {
        expect(getSubmitButton()).toBeEnabled();
      });
    });

    it('offers only the kind of resource the user may comment', async () => {
      await openForm({ canCommentServices: false });

      expect(screen.getByLabelText(labelHosts)).toBeInTheDocument();
      expect(screen.queryByLabelText(labelServices)).not.toBeInTheDocument();
    });

    it('asks before discarding a started comment', async () => {
      await openForm();

      await userEvent.type(screen.getByLabelText(labelComment), 'Draft');
      await userEvent.click(screen.getByRole('button', { name: labelClose }));

      expect(
        await screen.findByText(labelDiscardChangesTitle)
      ).toBeInTheDocument();
      await userEvent.click(screen.getByRole('button', { name: labelDiscard }));

      await waitFor(() => {
        expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
      });
    });

    it('closes an untouched form without asking', async () => {
      await openForm();

      await userEvent.click(screen.getByRole('button', { name: labelClose }));

      await waitFor(() => {
        expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
      });
      expect(screen.queryByText(labelDiscardChangesTitle)).toBeNull();
    });

    it('keeps what was typed when the discard is declined', async () => {
      await openForm();

      await userEvent.type(screen.getByLabelText(labelComment), 'Draft');
      await userEvent.click(screen.getByRole('button', { name: labelClose }));
      await userEvent.click(
        await screen.findByRole('button', { name: labelKeepEditing })
      );

      await waitFor(() => {
        expect(screen.queryByText(labelDiscardChangesTitle)).toBeNull();
      });
      expect(screen.getByLabelText(labelComment)).toHaveValue('Draft');

      // Still changed: a second close asks again.
      await userEvent.click(screen.getByRole('button', { name: labelClose }));
      expect(
        await screen.findByText(labelDiscardChangesTitle)
      ).toBeInTheDocument();
    });

    it('closes on Escape, asking first when something was typed', async () => {
      await openForm();

      await userEvent.type(screen.getByLabelText(labelComment), 'Draft');
      await userEvent.keyboard('{Escape}');
      await userEvent.click(
        await screen.findByRole('button', { name: labelDiscard })
      );
      await waitFor(() => {
        expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
      });

      // Hidden from assistive technologies while the confirmation closes.
      await userEvent.click(
        await screen.findByRole('button', { name: labelAdd })
      );
      await screen.findByText(labelAddComment);
      await userEvent.keyboard('{Escape}');

      await waitFor(() => {
        expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
      });
      expect(screen.queryByText(labelDiscardChangesTitle)).toBeNull();
    });

    it('takes the focus as it opens and gives it back as it closes', async () => {
      await openForm();

      const panel = screen.getByRole('region', { name: labelAddComment });
      expect(panel).toHaveFocus();

      await userEvent.click(screen.getByRole('button', { name: labelClose }));

      await waitFor(() => {
        expect(screen.getByRole('button', { name: labelAdd })).toHaveFocus();
      });
    });

    it('opens afresh after a discard', async () => {
      await openForm();

      await userEvent.type(screen.getByLabelText(labelComment), 'Draft');
      await userEvent.click(screen.getByRole('button', { name: labelClose }));
      await userEvent.click(
        await screen.findByRole('button', { name: labelDiscard })
      );
      await waitFor(() => {
        expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
      });

      // Hidden from assistive technologies while the confirmation closes.
      await userEvent.click(
        await screen.findByRole('button', { name: labelAdd })
      );
      await screen.findByText(labelAddComment);

      expect(screen.getByLabelText(labelComment)).toHaveValue('');
      // Nothing typed any more: closing does not ask.
      await userEvent.click(screen.getByRole('button', { name: labelClose }));
      await waitFor(() => {
        expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
      });
      expect(screen.queryByText(labelDiscardChangesTitle)).toBeNull();
    });

    it('does not keep the resource of a deep link for the next add', async () => {
      initialize({ search: '?mode=add&host_id=10&name=web-01' });

      await screen.findByText(labelAddComment);
      expect(within(getPanel()).getByText('web-01')).toBeInTheDocument();
      await userEvent.click(screen.getByRole('button', { name: labelClose }));
      await waitFor(() => {
        expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
      });

      await userEvent.click(screen.getByRole('button', { name: labelAdd }));
      await screen.findByText(labelAddComment);

      expect(within(getPanel()).queryByText('web-01')).toBeNull();
      await userEvent.type(screen.getByLabelText(labelComment), 'Check');
      await waitFor(() => {
        expect(getSubmitButton()).toBeDisabled();
      });
    });

    it('closes the form when the page is left', async () => {
      const { store, unmount } = initialize();
      await waitForRequest('@getComments');
      await userEvent.click(
        await screen.findByRole('button', { name: labelAdd })
      );
      await screen.findByText(labelAddComment);

      unmount();

      expect(store.get(isAddFormOpenAtom)).toBe(false);
    });

    it('stays within a page narrower than the window', async () => {
      await openForm({ pageWidth: 400 });

      const panel = screen.getByRole('region', { name: labelAddComment });
      expect(panel.getBoundingClientRect().width).toBeLessThanOrEqual(400);
    });

    it('opens from the empty page', async () => {
      initialize({ isEmpty: true });
      await waitForRequest('@getComments');

      await userEvent.click(await screen.findByTestId('create-comment'));

      expect(await screen.findByTestId(formPanelTestId)).toBeInTheDocument();
    });

    it('can be sent again once an add was refused', async () => {
      await openForm({ addFailsWith: 503 });

      await pickHost('web-01');
      await userEvent.type(screen.getByLabelText(labelComment), 'Kept');
      await userEvent.click(getSubmitButton());
      await waitForRequest('@addComments');

      await waitFor(() => {
        expect(getSubmitButton()).toBeEnabled();
      });
      await userEvent.click(getSubmitButton());

      await waitForRequest('@addComments');
      expect(getRequestCalls('@addComments')).toHaveLength(2);
    });

    it('sends the comment once, however fast Save is clicked again', async () => {
      const { store } = initialize({ addDelay: 500 });
      await waitForRequest('@getComments');
      await userEvent.click(
        await screen.findByRole('button', { name: labelAdd })
      );
      await screen.findByText(labelAddComment);

      await pickHost('web-01');
      await userEvent.type(screen.getByLabelText(labelComment), 'Once');
      await waitFor(() => {
        expect(getSubmitButton()).toBeEnabled();
      });
      // Two clicks before the header learns of the first one.
      const formActions = store.get(commentFormActionsAtom);
      formActions?.submit();
      formActions?.submit();

      await waitFor(() => {
        expect(getSubmitButton()).toBeDisabled();
      });
      expect(
        await screen.findByText(labelCommentAdditionRequested)
      ).toBeInTheDocument();
      expect(getRequestCalls('@addComments')).toHaveLength(1);
    });

    it('opens on the service a deep link names', async () => {
      initialize({
        search: '?mode=add&host_id=10&service_id=20&name=web-01%20%2F%20HTTP'
      });

      expect(await screen.findByText(labelAddComment)).toBeInTheDocument();
      expect(screen.getByText('web-01 / HTTP')).toBeInTheDocument();
      // Read once: a reload does not open the form again.
      expect(window.location.search).toBe('');

      await userEvent.type(screen.getByLabelText(labelComment), 'Check');
      await userEvent.click(getSubmitButton());

      const { request } = await waitForRequest('@addComments');
      expect(request.body).toEqual({
        persistent: true,
        resources: [{ host_id: 10, service_id: 20 }],
        text: 'Check'
      });
    });
    it('adds the comment to hosts and services alike, not persistent when unchecked', async () => {
      await openForm();

      await pickHost('web-01');
      const typedSearch = await pickService('web-01 / HTTP');
      await userEvent.click(screen.getByLabelText(labelKeepOnRestart));
      await userEvent.type(screen.getByLabelText(labelComment), 'Check');
      await userEvent.click(getSubmitButton());

      // The selector filters with the operator the API takes.
      expect(typedSearch).toBe('http');
      const { request } = await waitForRequest('@addComments');
      expect(request.body).toEqual({
        persistent: false,
        resources: [{ host_id: 10 }, { host_id: 10, service_id: 20 }],
        text: 'Check'
      });
    });

    it('keeps the form and what was typed when the add is refused', async () => {
      await openForm({ addFailsWith: 422 });

      await pickHost('web-01');
      await userEvent.type(screen.getByLabelText(labelComment), 'Kept');
      await userEvent.click(getSubmitButton());

      await waitForRequest('@addComments');
      expect(await screen.findByText(addRefusedMessage)).toBeInTheDocument();
      expect(screen.getByText(labelAddComment)).toBeInTheDocument();
      expect(screen.getByLabelText(labelComment)).toHaveValue('Kept');
      expect(
        screen.queryByText(labelCommentAdditionRequested)
      ).not.toBeInTheDocument();
    });

    it.each([401, 503] as const)(
      'keeps the form and what was typed when the add is refused with a %d without body',
      async (status) => {
        await openForm({ addFailsWith: status });

        await pickHost('web-01');
        await userEvent.type(screen.getByLabelText(labelComment), 'Kept');
        await userEvent.click(getSubmitButton());

        await waitForRequest('@addComments');
        expect(
          await screen.findByText(defaultFailureMessage)
        ).toBeInTheDocument();
        expect(screen.getByText(labelAddComment)).toBeInTheDocument();
        expect(screen.getByLabelText(labelComment)).toHaveValue('Kept');
        expect(
          screen.queryByText(labelCommentAdditionRequested)
        ).not.toBeInTheDocument();
      }
    );

    it('opens an empty form on a deep link naming no resource', async () => {
      initialize({ search: '?mode=add' });

      expect(await screen.findByText(labelAddComment)).toBeInTheDocument();
      expect(window.location.search).toBe('');
      expect(screen.getByLabelText(labelComment)).toHaveValue('');
      expect(getSubmitButton()).toBeDisabled();
    });

    it.each([
      ['an exponent', '?mode=add&host_id=1e1&name=web-01'],
      ['a hexadecimal number', '?mode=add&host_id=0x10&name=web-01'],
      ['spaces around the id', '?mode=add&host_id=%207%20&name=web-01'],
      ['a service without its host', '?mode=add&service_id=20&name=HTTP'],
      [
        'a service id with an exponent',
        '?mode=add&host_id=10&service_id=2e1&name=web-01'
      ]
    ])('opens no form on a link with %s', async (_, search) => {
      initialize({ search });
      await waitForRequest('@getComments');

      expect(
        await screen.findByText(labelInvalidCommentLink)
      ).toBeInTheDocument();
      expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
      expect(window.location.search).toBe('');
    });

    it('does not open on a deep link the user may not use', async () => {
      initialize({
        canWrite: false,
        search: '?mode=add&host_id=10&name=web-01'
      });
      await waitForRequest('@getComments');
      await screen.findByText('Disk replaced');

      expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
      // Consumed all the same.
      expect(window.location.search).toBe('');
    });

    it('does not open on a service for a user commenting only hosts', async () => {
      initialize({
        canCommentServices: false,
        search: '?mode=add&host_id=10&service_id=20&name=web-01%20%2F%20HTTP'
      });
      await waitForRequest('@getComments');
      await screen.findByText('Disk replaced');

      expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
      expect(getRequestCalls('@addComments')).toHaveLength(0);
    });
    it('opens on the host a deep link names, once the rights have arrived', async () => {
      const { grantPermissions } = initialize({
        permissionsArriveLater: true,
        search: '?mode=add&host_id=10&name=web-01'
      });
      await waitForRequest('@getComments');

      // Kept until the rights are known.
      expect(window.location.search).not.toBe('');
      grantPermissions();

      expect(await screen.findByText(labelAddComment)).toBeInTheDocument();
      expect(window.location.search).toBe('');
      await userEvent.type(screen.getByLabelText(labelComment), 'Check');
      await userEvent.click(getSubmitButton());

      const { request } = await waitForRequest('@addComments');
      expect(request.body).toEqual({
        persistent: true,
        resources: [{ host_id: 10 }],
        text: 'Check'
      });
    });

    it('opens no form on a link whose service it cannot read', async () => {
      // The service id a legacy page leaves empty for a service not monitored
      // yet: the link must not become one to the host.
      initialize({ search: '?mode=add&host_id=10&service_id=&name=web-01' });
      await waitForRequest('@getComments');

      expect(
        await screen.findByText(labelInvalidCommentLink)
      ).toBeInTheDocument();
      expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
    });

    it('tells a user following a deep link they may not use why no form opens', async () => {
      initialize({
        canCommentHosts: false,
        search: '?mode=add&host_id=10&name=web-01'
      });
      await waitForRequest('@getComments');

      expect(
        await screen.findByText(labelNotAllowedToComment)
      ).toBeInTheDocument();
      expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
    });

    it('labels the resource of a deep link as the API names it, whatever the link says', async () => {
      initialize({ search: '?mode=add&host_id=10&name=evil' });

      expect(await screen.findByText(labelAddComment)).toBeInTheDocument();
      const { request } = await waitForRequest('@resolveHost');
      expect(request.url.searchParams.get('id')).toBe('10');
      expect(await within(getPanel()).findByText('web-01')).toBeInTheDocument();
      expect(screen.queryByText('evil')).not.toBeInTheDocument();
    });

    it('opens no form on a link to a resource the API does not give', async () => {
      initialize({ search: '?mode=add&host_id=99&name=ghost' });

      expect(
        await screen.findByText(labelInvalidCommentLink)
      ).toBeInTheDocument();
      expect(screen.queryByText(labelAddComment)).not.toBeInTheDocument();
    });
  });
};
