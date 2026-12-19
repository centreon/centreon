import { waitForRequest } from '@test-setup/api';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { panelDataTestIds } from '../../ConfigurationBase/Panel/dataTestIds';
import {
  labelEnabled,
  labelRequired
} from '../../ConfigurationBase/translatedLabels';
import { getTestId } from '../Form/useFormInputs';
import {
  labelApplyResourceAccessRules,
  labelInvalidCoordinateFormat,
  labelLinkedHostServices,
  labelLinkedServiceTemplates
} from '../translatedLabels';
import initialize from './initialize';

interface RequestBody {
  activated?: boolean;
  alias?: string;
  comment?: string | null;
  geo_coords?: string | null;
  name?: string;
  resource_access_rule_ids?: Array<number>;
  service_ids?: Array<number>;
  service_templates?: Array<{
    host_template_id: number;
    service_template_id: number;
  }>;
}

const nameTaken = 'This name is already used by another service group.';

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAllServiceGroups');
  await screen.findByText('web-sg');
};

const openCreationForm = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  await initializeListing(props);
  await userEvent.click(screen.getByTestId('add-resource'));
  await screen.findByTestId(panelDataTestIds.content);
};

// Group 1 carries every field and relation.
const openGroup = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  await initializeListing(props);
  await userEvent.click(screen.getByText('web-sg'));
  await waitForRequest('@getServiceGroup1');
  await waitFor(async () =>
    expect(await getInput('name')).toHaveValue('web-sg')
  );
};

const getSaveButton = (): HTMLButtonElement | null =>
  document.querySelector<HTMLButtonElement>(
    `button[data-testid="${panelDataTestIds.save}"]`
  );

// Enabled once the form has validated what was typed last: a click before
// that is lost.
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
const getInput = async (field: string): Promise<HTMLInputElement> =>
  (await screen.findAllByTestId(getTestId(field))).at(-1) as HTMLInputElement;

const getPopper = (): HTMLElement =>
  document.querySelector('.MuiAutocomplete-popper') as HTMLElement;

// Scoped to the popper: a name can also appear in the listing behind it.
const pickOption = async (field: string, option: string): Promise<void> => {
  await userEvent.click(screen.getByTestId(getTestId(field)));
  await waitFor(() => expect(getPopper()).not.toBeNull());
  await userEvent.click(await within(getPopper()).findByText(option));
  await userEvent.keyboard('{Escape}');
};

const getChips = (label: string): Array<string> =>
  Array.from(
    (
      screen.getByLabelText(label).closest('.MuiAutocomplete-root') as Element
    ).querySelectorAll('.MuiChip-root')
  ).map((chip) => chip.textContent ?? '');

const removeChip = async (label: string, chip: string): Promise<void> => {
  const root = screen
    .getByLabelText(label)
    .closest('.MuiAutocomplete-root') as HTMLElement;
  const chipElement = within(root).getByText(chip).closest('.MuiChip-root');

  await userEvent.click(
    (chipElement as HTMLElement).querySelector(
      '.MuiChip-deleteIcon'
    ) as HTMLElement
  );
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

// The switch's test id lands on a wrapper: its input is found by label,
// within the panel, the listing rows having status toggles of their own.
const getStatusSwitch = (): HTMLInputElement =>
  within(screen.getByTestId(panelDataTestIds.content)).getByLabelText(
    labelEnabled
  ) as HTMLInputElement;

const querySwitch = (): HTMLElement | null =>
  within(screen.getByTestId(panelDataTestIds.content)).queryByLabelText(
    labelEnabled
  );

const getSnackbarTexts = (): Array<string | null> =>
  Array.from(document.querySelectorAll('[role="alert"]')).map(
    ({ textContent }) => textContent
  );

const fillRequiredFields = async (): Promise<void> => {
  await userEvent.type(await getInput('name'), '  web sg ');
  await userEvent.type(await getInput('alias'), ' Web services ');
};

const getRequestBody = async (alias: string): Promise<RequestBody> => {
  const { request } = await waitForRequest(alias);

  return request.body as RequestBody;
};

export default () => {
  describe('Form: ', () => {
    describe('Panel: ', () => {
      it('opens the creation form in a side panel with every field', async () => {
        await openCreationForm();

        await expectHeader('Add a service group');
        expect(screen.queryByTestId('Modal')).not.toBeInTheDocument();

        expect(await getInput('name')).toHaveValue('');
        expect(await getInput('alias')).toHaveValue('');
        // A new group is enabled.
        expect(getStatusSwitch()).toBeChecked();
        expect(screen.getByTestId(getTestId('services'))).toBeVisible();
        expect(
          screen.getByTestId(getTestId('service-templates'))
        ).toBeVisible();
        expect(await getInput('geo-coords')).toHaveValue('');
        expect(await getInput('comment')).toHaveValue('');
        // Cloud only.
        expect(
          screen.queryByTestId(getTestId('resource-access-rules'))
        ).not.toBeInTheDocument();
      });

      it('opens a group on its fields and relations', async () => {
        await initializeListing();
        await userEvent.click(screen.getByText('web-sg'));

        const { request } = await waitForRequest('@getServiceGroup1');

        expect(request.url.pathname).toContain(
          '/api/configuration/service_groups/1'
        );
        expect(request.url.pathname).not.toContain('/api/latest');

        await expectHeader('web-sg');
        await waitFor(async () =>
          expect(await getInput('alias')).toHaveValue('Web services')
        );
        expect(await getInput('geo-coords')).toHaveValue('48.85,2.35');
        expect(await getInput('comment')).toHaveValue('Front web');
        expect(getChips(labelLinkedHostServices)).toEqual([
          'srv-web-01 / HTTP'
        ]);
        expect(getChips(labelLinkedServiceTemplates)).toEqual([
          'generic-host / generic-active-service'
        ]);
        // Switched from the panel header instead.
        expect(querySwitch()).not.toBeInTheDocument();
        expect(
          screen.getByTestId(panelDataTestIds.enable).querySelector('input')
        ).toBeChecked();
      });

      it('opens the group a deep link names, in edit mode', async () => {
        initialize({ searchParams: '?mode=edit&id=1' });

        await waitForRequest('@getServiceGroup1');

        expect(
          await screen.findByTestId(panelDataTestIds.content)
        ).toBeVisible();
        // Named by the detail response, there being no row to take it from.
        await expectHeader('web-sg');
        await waitFor(() => expect(getSaveButton()).toBeInTheDocument());
      });

      it('opens the creation form a deep link asks for', async () => {
        initialize({ searchParams: '?mode=add' });

        expect(
          await screen.findByTestId(panelDataTestIds.content)
        ).toBeVisible();
        await expectHeader('Add a service group');
      });

      it('opens a group read-only for a user who may not change it', async () => {
        await openGroup({ hasWriteAccess: false });

        expect(getSaveButton()).not.toBeInTheDocument();
        expect(
          screen.queryByTestId(panelDataTestIds.reset)
        ).not.toBeInTheDocument();

        expect(await getInput('name')).toBeDisabled();
        expect(await getInput('alias')).toBeDisabled();
        expect(await getInput('geo-coords')).toBeDisabled();
        expect(await getInput('comment')).toBeDisabled();
        expect(screen.getByTestId(getTestId('services'))).toBeDisabled();
        expect(
          screen.getByTestId(getTestId('service-templates'))
        ).toBeDisabled();
        // Shown, there being no header switch for this user.
        expect(getStatusSwitch()).toBeDisabled();
        expect(getStatusSwitch()).toBeChecked();
      });
    });

    describe('Validation: ', () => {
      it('requires a name and an alias', async () => {
        await openCreationForm();

        // Spaces only: the API trims them.
        await userEvent.type(await getInput('name'), '   ');
        leave(await getInput('name'));
        leave(await getInput('alias'));

        expect(
          await getFieldError(await getInput('name'), labelRequired)
        ).toBeVisible();
        expect(
          await getFieldError(await getInput('alias'), labelRequired)
        ).toBeVisible();
        expect(getSaveButton()).toBeDisabled();
      });

      it('refuses a name longer than 200 characters', async () => {
        await openCreationForm();

        await userEvent.click(await getInput('name'));
        await userEvent.paste('a'.repeat(201));
        leave(await getInput('name'));

        expect(
          await getFieldError(
            await getInput('name'),
            'Name can be at most 200 characters'
          )
        ).toBeVisible();
      });

      it('refuses geographic coordinates out of the `lat,long` format', async () => {
        await openCreationForm();
        await fillRequiredFields();

        await userEvent.type(await getInput('geo-coords'), '91,200');
        leave(await getInput('geo-coords'));

        expect(
          await getFieldError(
            await getInput('geo-coords'),
            labelInvalidCoordinateFormat
          )
        ).toBeVisible();
        expect(getSaveButton()).toBeDisabled();

        await userEvent.clear(await getInput('geo-coords'));
        await userEvent.type(await getInput('geo-coords'), '48.85, 2.35');

        await waitFor(() => expect(getSaveButton()).toBeEnabled());
      });

      it('requires a resource access rule on Cloud', async () => {
        await openCreationForm({ isCloudPlatform: true });
        await fillRequiredFields();

        expect(
          screen.getByLabelText(labelApplyResourceAccessRules)
        ).toBeVisible();
        leave(screen.getByTestId(getTestId('resource-access-rules')));

        expect(
          await getFieldError(
            screen.getByTestId(getTestId('resource-access-rules')),
            labelRequired
          )
        ).toBeVisible();
        expect(getSaveButton()).toBeDisabled();
      });
    });

    describe('Payload: ', () => {
      it('creates a group with its fields and relations', async () => {
        await openCreationForm();
        await fillRequiredFields();

        await userEvent.click(screen.getByTestId(getTestId('services')));
        const { request: servicesRequest } = await waitForRequest(
          '@getServicesSelector'
        );

        expect(servicesRequest.url.pathname).toContain(
          '/api/configuration/service_groups/services'
        );
        expect(servicesRequest.url.pathname).not.toContain('/api/latest');
        await userEvent.keyboard('{Escape}');

        await pickOption('services', 'srv-db-01 / MySQL');
        await pickOption('service-templates', 'linux-host / linux-disk');
        await userEvent.type(await getInput('geo-coords'), ' 48.85,2.35 ');
        await userEvent.type(await getInput('comment'), 'Databases');
        // Created disabled.
        await userEvent.click(getStatusSwitch());

        await save();

        expect(await getRequestBody('@createServiceGroup')).toEqual({
          activated: false,
          alias: 'Web services',
          comment: 'Databases',
          geo_coords: '48.85,2.35',
          // The API turns the inner space into an underscore.
          name: 'web sg',
          service_ids: [341],
          service_templates: [{ host_template_id: 4, service_template_id: 11 }]
        });
      });

      it('searches the services on the host or the service name', async () => {
        await openCreationForm();

        await userEvent.type(
          screen.getByTestId(getTestId('services')),
          'mysql'
        );

        await waitFor(async () => {
          const { request } = await waitForRequest('@getServicesSelector');

          expect(request.url.searchParams.get('search')).toBe('mysql');
        });
      });

      it('sends no resource access rule on-premise, and the picked ones on Cloud', async () => {
        await openCreationForm({ isCloudPlatform: true });
        await fillRequiredFields();

        await pickOption('resource-access-rules', 'DB team');

        await save();

        const body = await getRequestBody('@createServiceGroup');

        expect(body.resource_access_rule_ids).toEqual([2]);
        expect(body.service_ids).toEqual([]);
        expect(body.service_templates).toEqual([]);
      });

      it('updates a group, each relation as the list that replaces it', async () => {
        await openGroup();

        await removeChip(labelLinkedHostServices, 'srv-web-01 / HTTP');
        await pickOption('services', 'srv-db-01 / MySQL');
        await pickOption('service-templates', 'linux-host / linux-disk');
        await userEvent.clear(await getInput('comment'));

        await save();

        expect(await getRequestBody('@patchServiceGroup1')).toEqual({
          activated: true,
          alias: 'Web services',
          // Emptied: unset.
          comment: null,
          geo_coords: '48.85,2.35',
          name: 'web-sg',
          service_ids: [341],
          service_templates: [
            { host_template_id: 3, service_template_id: 10 },
            { host_template_id: 4, service_template_id: 11 }
          ]
        });
      });

      it('sends back the resource access rules of a group on Cloud', async () => {
        await openGroup({ isCloudPlatform: true });

        await waitFor(() =>
          expect(getChips(labelApplyResourceAccessRules)).toEqual(['Web team'])
        );
        await pickOption('resource-access-rules', 'DB team');

        await save();

        const body = await getRequestBody('@patchServiceGroup1');

        expect(body.resource_access_rule_ids).toEqual([1, 2]);
      });
    });

    describe('Errors: ', () => {
      it('shows a name already used on the name field and saves nothing', async () => {
        await openCreationForm({
          writeFailure: { message: `[name] ${nameTaken}\n`, statusCode: 422 }
        });
        await fillRequiredFields();

        await save();
        await waitForRequest('@createServiceGroup');

        expect(
          await getFieldError(await getInput('name'), nameTaken)
        ).toBeVisible();
        // Still open, on what was typed.
        expect(screen.getByTestId(panelDataTestIds.content)).toBeVisible();
        expect(await getInput('name')).toHaveValue('  web sg ');
        expect(getSnackbarTexts()).toEqual([]);
      });

      it('reports a refused relation in the snackbar and saves nothing', async () => {
        const message =
          '[service_ids] The service 341 does not exist or cannot be used.';

        await openGroup({
          writeFailure: { message: `${message}\n`, statusCode: 422 }
        });
        await userEvent.clear(await getInput('comment'));

        await save();
        await waitForRequest('@patchServiceGroup1');

        await waitFor(() => expect(getSnackbarTexts()).toEqual([message]));
        expect(screen.getByTestId(panelDataTestIds.content)).toBeVisible();
      });
    });
  });
};
