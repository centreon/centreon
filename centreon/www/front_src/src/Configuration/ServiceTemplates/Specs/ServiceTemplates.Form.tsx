import {
  getRequestCalls,
  interceptAPIRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { pick } from 'ramda';

import { panelDataTestIds } from '../../ConfigurationBase/Panel/dataTestIds';
import {
  labelAlreadyExists,
  labelModalTitle,
  labelResourceCreated,
  labelResourceUpdated
} from '../../ConfigurationBase/translatedLabels';
import { ResourceType } from '../../models';
import {
  labelGeographicCoordinates,
  labelNameContainsForbiddenCharacters,
  labelRequired
} from '../../ResourceForm/translatedLabels';
import { labelHost, labelServiceGroups } from '../../Services/translatedLabels';
import { getServiceTemplateEndpoint } from '../api/endpoints';
import initialize from './initialize';

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAllServiceTemplates');
};

const openRow = async (name: string): Promise<void> => {
  await userEvent.click(await screen.findByText(name));
};

const openCreationForm = async (): Promise<void> => {
  await userEvent.click(await screen.findByTestId('add-resource'));
};

const getSaveButton = (): HTMLButtonElement | null =>
  document.querySelector<HTMLButtonElement>(
    `button[data-testid="${panelDataTestIds.save}"]`
  );

const save = async (): Promise<void> => {
  await waitFor(() => expect(getSaveButton()).toBeEnabled());
  await userEvent.click(getSaveButton() as HTMLButtonElement);
};

const expectHeader = async (text: string): Promise<void> => {
  const header = await screen.findByTestId(panelDataTestIds.header);

  await waitFor(() =>
    expect(header).toHaveTextContent(new RegExp(`^${text}$`))
  );
};

// `@centreon/ui` text fields put the test id on the wrapper and the input.
const getInput = async (testId: string): Promise<HTMLInputElement> =>
  (await screen.findAllByTestId(testId))[1] as HTMLInputElement;

const getName = (): Promise<HTMLInputElement> =>
  getInput('service-template-form-name');

const getAlias = (): Promise<HTMLInputElement> =>
  getInput('service-template-form-alias');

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

// The keys this section sends; the other sections' are theirs to assert.
const getIdentity = (body: unknown): Record<string, unknown> =>
  pick(['alias', 'name'], body as Record<string, unknown>);

const getWriteRequestCount = (): number =>
  [
    'createServiceTemplate',
    'updateServiceTemplate1',
    'updateServiceTemplate2',
    'updateServiceTemplate3'
  ].reduce((count, alias) => count + getRequestCalls(alias).length, 0);

const expectNoSaveOrReset = (): void => {
  expect(getSaveButton()).not.toBeInTheDocument();
  expect(screen.queryByTestId(panelDataTestIds.reset)).not.toBeInTheDocument();
};

// The form of a template that cannot be changed: every field disabled, no
// Save, and nothing sent.
const expectReadOnly = async (): Promise<void> => {
  await waitFor(async () => expect(await getName()).toBeDisabled());
  expect(await getAlias()).toBeDisabled();
  expectNoSaveOrReset();
  expect(getWriteRequestCount()).toBe(0);
};

export default () => {
  describe('Panel: ', () => {
    it('opens the creation form in a side panel', async () => {
      await initializeListing();

      await openCreationForm();

      expect(await screen.findByTestId(panelDataTestIds.content)).toBeVisible();
      expect(screen.queryByTestId('Modal')).not.toBeInTheDocument();
      await expectHeader(
        labelModalTitle({ action: 'Add', type: ResourceType.ServiceTemplate })
      );
      expect(await getName()).toHaveValue('');
      expect(await getAlias()).toHaveValue('');
    });

    it('opens a template from its row on the detail endpoint', async () => {
      await initializeListing();

      await openRow('generic-service-custom');

      const { request } = await waitForRequest('@getServiceTemplate1');

      // API Platform, not the legacy detail endpoint under `api/latest`.
      expect(request.url.pathname).toContain(
        '/api/configuration/service_templates/1'
      );
      expect(request.url.pathname).not.toContain('/api/latest');

      await expectHeader('generic-service-custom');
      await waitFor(async () =>
        expect(await getName()).toHaveValue('generic-service-custom')
      );
      expect(await getAlias()).toHaveValue('Generic service');
      await waitFor(() => expect(getSaveButton()).toBeInTheDocument());
    });

    it('opens the template a deep link names, in edit mode', async () => {
      initialize({ search: '?mode=edit&id=1' });

      await waitForRequest('@getServiceTemplate1');

      expect(await screen.findByTestId(panelDataTestIds.content)).toBeVisible();
      // Named by the detail response, there being no row to take it from.
      await expectHeader('generic-service-custom');
      await waitFor(async () =>
        expect(await getName()).toHaveValue('generic-service-custom')
      );
    });

    it('opens a parent template from the link in its child row', async () => {
      await initializeListing();

      await userEvent.click(
        await screen.findByTestId('service-template-link_2')
      );

      await waitForRequest('@getServiceTemplate2');

      await expectHeader('generic-service');
      await waitFor(async () =>
        expect(await getName()).toHaveValue('generic-service')
      );
      // The detail sends no alias: the field opens empty, to be filled in.
      expect(await getAlias()).toHaveValue('');
    });

    it('opens a template read-only from its row for a user who may only look at templates', async () => {
      await initializeListing({ hasWriteAccess: false });

      await openRow('generic-service-custom');
      await waitForRequest('@getServiceTemplate1');

      await expectHeader('generic-service-custom');
      await waitFor(async () =>
        expect(await getName()).toHaveValue('generic-service-custom')
      );
      await expectReadOnly();
    });

    it('opens a locked template read-only from its row, without delete or duplicate', async () => {
      await initializeListing();

      await openRow('OS-Linux-SNMP-cpu-custom');
      await waitForRequest('@getServiceTemplate3');

      await waitFor(async () =>
        expect(await getName()).toHaveValue('OS-Linux-SNMP-cpu-custom')
      );
      await expectReadOnly();
      expect(
        screen.queryByTestId(panelDataTestIds.delete)
      ).not.toBeInTheDocument();
      expect(
        screen.queryByTestId(panelDataTestIds.duplicate)
      ).not.toBeInTheDocument();
    });

    it('opens a locked template read-only from a deep link', async () => {
      initialize({ search: '?mode=edit&id=3' });

      await waitForRequest('@getServiceTemplate3');

      await waitFor(async () =>
        expect(await getName()).toHaveValue('OS-Linux-SNMP-cpu-custom')
      );
      await expectReadOnly();
    });

    it('offers neither delete nor duplicate on a deep link whose detail failed', async () => {
      interceptAPIRequest({
        alias: 'getServiceTemplate9',
        method: Method.GET,
        path: `**${getServiceTemplateEndpoint({ id: 9 })}`,
        response: { message: 'Internal error' },
        statusCode: 500
      });
      initialize({ search: '?mode=edit&id=9' });

      await waitForRequest('@getServiceTemplate9');
      // Checked once the page has taken the failure in, not while loading.
      await screen.findByText('Internal error');

      await screen.findByTestId(panelDataTestIds.header);
      expect(
        screen.queryByTestId(panelDataTestIds.delete)
      ).not.toBeInTheDocument();
      expect(
        screen.queryByTestId(panelDataTestIds.duplicate)
      ).not.toBeInTheDocument();
    });

    it('never shows the previous template under the id of one that failed to load', async () => {
      interceptAPIRequest({
        alias: 'getServiceTemplate9',
        method: Method.GET,
        path: `**${getServiceTemplateEndpoint({ id: 9 })}`,
        response: { message: 'Internal error' },
        statusCode: 500
      });
      initialize({ search: '?mode=edit&id=1' });

      await waitForRequest('@getServiceTemplate1');
      await expectHeader('generic-service-custom');

      // Forward to a template whose detail fails, as Back or Forward would.
      act(() => {
        window.history.pushState({}, '', '?mode=edit&id=9');
        window.dispatchEvent(new PopStateEvent('popstate'));
      });

      await waitForRequest('@getServiceTemplate9');
      await screen.findByText('Internal error');

      const header = await screen.findByTestId(panelDataTestIds.header);
      expect(header).not.toHaveTextContent('generic-service-custom');
      expect(
        screen.queryByTestId(panelDataTestIds.delete)
      ).not.toBeInTheDocument();
    });

    it('shows none of the fields only a service has', async () => {
      await initializeListing();

      await openRow('generic-service-custom');
      await waitFor(async () =>
        expect(await getName()).toHaveValue('generic-service-custom')
      );

      expect(screen.queryByLabelText(labelHost)).not.toBeInTheDocument();
      expect(
        screen.queryByLabelText(labelServiceGroups)
      ).not.toBeInTheDocument();
      expect(
        screen.queryByLabelText(labelGeographicCoordinates)
      ).not.toBeInTheDocument();
      expect(
        screen.queryByTestId('service-template-form-host')
      ).not.toBeInTheDocument();
      // A template is never enabled nor disabled.
      expect(
        screen.queryByTestId(panelDataTestIds.enable)
      ).not.toBeInTheDocument();
    });
  });

  describe('General information: ', () => {
    it('creates a template, its name and alias as the server stores them', async () => {
      await initializeListing();
      await openCreationForm();

      await userEvent.type(await getName(), '  my  generic service ');
      await userEvent.type(await getAlias(), '  My   generic service ');

      await save();

      const { request } = await waitForRequest('@createServiceTemplate');

      expect(request.method).toBe('POST');
      expect(getIdentity(request.body)).toEqual({
        alias: 'My generic service',
        name: 'my generic service'
      });
      // Never part of a template.
      expect(request.body).not.toHaveProperty('host_id');
      expect(request.body).not.toHaveProperty('is_locked');
      expect(
        await screen.findByText(labelResourceCreated('Service template'))
      ).toBeInTheDocument();
    });

    it('updates a template with a partial update', async () => {
      await initializeListing();

      await openRow('generic-service-custom');
      await waitForRequest('@getServiceTemplate1');

      const alias = await getAlias();

      await waitFor(() => expect(alias).toHaveValue('Generic service'));
      await userEvent.clear(alias);
      await userEvent.type(alias, 'Generic');

      await save();

      const { request } = await waitForRequest('@updateServiceTemplate1');

      expect(request.method).toBe('PATCH');
      expect(getIdentity(request.body)).toEqual({
        alias: 'Generic',
        name: 'generic-service-custom'
      });
      expect(request.body).not.toHaveProperty('is_locked');
      expect(
        await screen.findByText(labelResourceUpdated('Service template'))
      ).toBeInTheDocument();
    });

    it('asks for a name and an alias made of more than blanks', async () => {
      await initializeListing();
      await openCreationForm();

      const name = await getName();
      const alias = await getAlias();

      await userEvent.type(name, 'generic');
      await userEvent.type(alias, '   ');
      leave(alias);

      expect(await getFieldError(alias, labelRequired)).toBeVisible();
      expect(getSaveButton()).toBeDisabled();

      await userEvent.clear(name);
      leave(name);

      expect(await getFieldError(name, labelRequired)).toBeVisible();
    });

    it('refuses a name or an alias a service name could not hold', async () => {
      await initializeListing();
      await openCreationForm();

      const name = await getName();
      const alias = await getAlias();

      await userEvent.type(name, 'cpu|load');
      await userEvent.type(alias, 'cpu (load)');
      leave(alias);

      expect(
        await getFieldError(name, labelNameContainsForbiddenCharacters)
      ).toBeVisible();
      expect(
        await getFieldError(alias, labelNameContainsForbiddenCharacters)
      ).toBeVisible();
    });

    it('shows a name already taken on the name, and stays open', async () => {
      await initializeListing({ hasNameConflict: true });
      await openCreationForm();

      const name = await getName();

      await userEvent.type(name, 'generic-service');
      await userEvent.type(await getAlias(), 'Generic');

      await save();

      await waitForRequest('@createServiceTemplate');

      expect(await getFieldError(name, labelAlreadyExists)).toBeVisible();
      expect(screen.getByTestId(panelDataTestIds.content)).toBeVisible();
      // On the field only, not in a snackbar too.
      expect(
        screen.queryByText('The name is already used')
      ).not.toBeInTheDocument();
    });

    it('shows a name already taken on the name when a template is updated', async () => {
      await initializeListing({ hasNameConflict: true });

      await openRow('generic-service-custom');
      await waitForRequest('@getServiceTemplate1');

      const name = await getName();

      await waitFor(() => expect(name).toHaveValue('generic-service-custom'));
      await userEvent.clear(name);
      await userEvent.type(name, 'generic-service');

      await save();

      await waitForRequest('@updateServiceTemplate1');

      expect(await getFieldError(name, labelAlreadyExists)).toBeVisible();
    });
  });
};
