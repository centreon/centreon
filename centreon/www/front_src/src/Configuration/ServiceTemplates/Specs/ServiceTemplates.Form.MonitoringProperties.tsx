import { Method } from '@centreon/ui';

import { type MockInstance, rs } from '@rstest/core';
import { interceptAPIRequest, waitForRequest } from '@test-setup/api';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { pick } from 'ramda';

import { panelDataTestIds } from '../../ConfigurationBase/Panel/dataTestIds';
import {
  labelAddNewEntry,
  labelReservedMacroName
} from '../../ConfigurationBase/translatedLabels';
import {
  labelFillAllArgumentsOrNone,
  labelRequired
} from '../../ResourceForm/translatedLabels';
import {
  getServiceTemplateEndpoint,
  getServiceTemplateMacrosEndpoint
} from '../api/endpoints';
import initialize from './initialize';
import { getParentTemplateMacrosResponse } from './utils';

const commandTestId = 'service-template-form-check-options-command';
const argsTestId = 'service-template-form-check-options-args';
const templateTestId = 'service-template-form-template';
const macrosTestId = 'service-template-form-check-options-macros';

const templateBar = 'rgb(252, 196, 129)';
const commandBar = 'rgb(159, 199, 78)';
const noBar = 'rgba(0, 0, 0, 0)';

const loopMessage = 'Circular inheritance not allowed';

const queryMacroInput = (
  index: number,
  key: 'name' | 'value'
): HTMLInputElement | null =>
  document.querySelector<HTMLInputElement>(
    `input[data-testid="${macrosTestId}-${index}-${key}"]`
  );

const findMacroInput = async (
  index: number,
  key: 'name' | 'value'
): Promise<HTMLInputElement> => {
  await waitFor(() => expect(queryMacroInput(index, key)).not.toBeNull());

  return queryMacroInput(index, key) as HTMLInputElement;
};

const expectRowBar = (index: number, barColor: string): Promise<void> =>
  waitFor(async () =>
    expect(
      getComputedStyle(
        await screen.findByTestId(`${macrosTestId}-${index}-inherited-bar`)
      ).backgroundColor
    ).toBe(barColor)
  );

const findArgs = async (): Promise<HTMLInputElement> => {
  const selector = `input[data-testid="${argsTestId}"]`;

  await waitFor(() => expect(document.querySelector(selector)).not.toBeNull());

  return document.querySelector(selector) as HTMLInputElement;
};

const getPopper = (): HTMLElement =>
  document.querySelector('.MuiAutocomplete-popper') as HTMLElement;

const openSelector = async (testId: string): Promise<void> => {
  await userEvent.click(await screen.findByTestId(testId));
  await waitFor(() => expect(getPopper()).not.toBeNull());
};

// Scoped to the popper: the listing behind the panel shows other names.
const pickOption = async (testId: string, option: string): Promise<void> => {
  await openSelector(testId);
  await userEvent.click(await within(getPopper()).findByText(option));
  await waitFor(() => expect(screen.getByTestId(testId)).toHaveValue(option));
};

const clearSelector = async (testId: string): Promise<void> => {
  const root = (await screen.findByTestId(testId)).closest(
    '.MuiAutocomplete-root'
  ) as HTMLElement;

  await userEvent.hover(root);
  await userEvent.click(
    root.querySelector('.MuiAutocomplete-clearIndicator') as HTMLElement
  );
};

const replaceValue = async (
  input: HTMLInputElement,
  value: string
): Promise<void> => {
  await userEvent.clear(input);
  await userEvent.type(input, value);
};

const leave = (input: HTMLElement): void => {
  act(() => {
    input.focus();
    input.blur();
  });
};

const expectError = async (
  input: HTMLElement,
  message: string
): Promise<void> => {
  expect(
    await within(
      input.closest('.MuiFormControl-root') as HTMLElement
    ).findByText(message)
  ).toBeInTheDocument();
};

const getSaveButton = (): HTMLButtonElement =>
  document.querySelector(
    `button[data-testid="${panelDataTestIds.save}"]`
  ) as HTMLButtonElement;

const save = async (): Promise<void> => {
  await waitFor(() => expect(getSaveButton()).toBeEnabled());
  await userEvent.click(getSaveButton());
};

// The keys this section sends; the other sections' are theirs to assert.
const getMonitoringProperties = (body: unknown): Record<string, unknown> =>
  pick(
    ['check_options', 'service_template_id'],
    body as Record<string, unknown>
  );

// The macros parent template 2 lends, fetched once it is picked.
const interceptParentMacros = (): void => {
  interceptAPIRequest({
    alias: 'getParentTemplateMacros2',
    method: Method.GET,
    path: `**${getServiceTemplateMacrosEndpoint({ id: 2 })}`,
    response: getParentTemplateMacrosResponse()
  });
};

// Name and alias filled in: nothing else is required.
const openCreationForm = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);
  interceptParentMacros();

  await waitForRequest('@getAllServiceTemplates');
  await userEvent.click(await screen.findByTestId('add-resource'));

  const [, name] = await screen.findAllByTestId('service-template-form-name');
  const [, alias] = await screen.findAllByTestId('service-template-form-alias');

  await userEvent.type(name as HTMLInputElement, 'new-template');
  await userEvent.type(alias as HTMLInputElement, 'New template');
};

const openTemplate = async (
  id: number,
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize({ ...props, search: `?mode=edit&id=${id}` });
  interceptParentMacros();

  await waitForRequest(`@getServiceTemplate${id}`);
};

// Template 1, once its fields hold the detail.
const openTemplate1 = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  await openTemplate(1, props);

  await waitFor(() =>
    expect(screen.getByTestId(commandTestId)).toHaveValue('check-centreon-cpu')
  );
};

// The routes the form reads its choices from, the parent macros included:
// they answer 403 without write access.
const getChoiceRouteCalls = (
  fetchSpy: MockInstance<typeof fetch>
): Array<string> =>
  fetchSpy.mock.calls
    .map(([input]) => (input instanceof Request ? input.url : String(input)))
    .filter((url) => /\/configuration\/service_templates\/[a-z_]/.test(url));

export default () => {
  describe('Opening: ', () => {
    it('opens a template on its parent, command, arguments and macros', async () => {
      await openTemplate1();

      expect(screen.getByTestId(templateTestId)).toHaveValue('generic-service');
      await waitFor(async () => expect(await findArgs()).toHaveValue('!80!90'));

      expect(await findMacroInput(0, 'name')).toHaveValue('WARNING');
      expect(queryMacroInput(0, 'value')).toHaveValue('80');
      await expectRowBar(0, noBar);
      // Masked and locked: the API never sends a password back.
      await waitFor(() => {
        const input = queryMacroInput(1, 'value');

        expect(input).toHaveAttribute('type', 'password');
        expect(input).toBeDisabled();
      });
      expect(queryMacroInput(2, 'name')).toHaveValue('TIMEOUT');
      await expectRowBar(2, templateBar);
    });

    it('opens a partial template, without parent nor command', async () => {
      await openTemplate(2);

      await waitFor(async () =>
        expect(
          (await screen.findAllByTestId('service-template-form-name'))[1]
        ).toHaveValue('generic-service')
      );
      expect(screen.getByTestId(templateTestId)).toHaveValue('');
      expect(screen.getByTestId(commandTestId)).toHaveValue('');
      expect(await findArgs()).toBeDisabled();
      expect(queryMacroInput(0, 'name')).toBeNull();
    });

    it('shows the section read-only to a user who may only look at templates, reading no choice', async () => {
      const fetchSpy = rs.spyOn(window, 'fetch');

      await openTemplate1({ hasWriteAccess: false });

      expect(screen.getByTestId(commandTestId)).toBeDisabled();
      expect(screen.getByTestId(templateTestId)).toBeDisabled();
      expect(await findArgs()).toBeDisabled();
      expect(await findMacroInput(0, 'value')).toBeDisabled();
      expect(
        within(screen.getByTestId(macrosTestId)).getByRole('button', {
          name: labelAddNewEntry
        })
      ).toBeDisabled();
      // Those routes answer 403 without write access.
      expect(getChoiceRouteCalls(fetchSpy)).toEqual([]);

      fetchSpy.mockRestore();
    });

    it('shows the section read-only on a locked template', async () => {
      await openTemplate(3);

      await waitFor(() =>
        expect(screen.getByTestId(templateTestId)).toHaveValue(
          'OS-Linux-SNMP-cpu'
        )
      );
      expect(screen.getByTestId(templateTestId)).toBeDisabled();
      expect(screen.getByTestId(commandTestId)).toBeDisabled();
    });
  });

  describe('Parent template: ', () => {
    it('is optional, on a cloud platform too', async () => {
      await openCreationForm({ isCloudPlatform: true });

      const template = await screen.findByTestId(templateTestId);

      leave(template);
      expect(template).not.toBeRequired();

      await save();

      const { request } = await waitForRequest('@createServiceTemplate');

      expect(getMonitoringProperties(request.body)).toEqual({
        check_options: { args: [], command_id: null, macros: [] },
        service_template_id: null
      });
    });

    it('offers neither the edited template nor its descendants', async () => {
      await openTemplate1();

      await openSelector(templateTestId);

      const { request } = await waitForRequest('@getForm-service_templates');

      expect(request.url.pathname).toContain(
        '/api/configuration/service_templates/service_templates'
      );
      expect(request.url.searchParams.get('exclude_template_id')).toBe('1');
    });

    it('excludes nothing on creation', async () => {
      await openCreationForm();

      await openSelector(templateTestId);

      const { request } = await waitForRequest('@getForm-service_templates');

      expect(request.url.searchParams.has('exclude_template_id')).toBe(false);
    });

    it('sends the typed text as name[lk]', async () => {
      await openCreationForm();

      await userEvent.type(await screen.findByTestId(templateTestId), 'cpu');

      await waitFor(async () => {
        const { request } = await waitForRequest('@getForm-service_templates');

        expect(request.url.searchParams.get('name[lk]')).toBe('cpu');
      });
    });

    it('updates the parent of a template', async () => {
      await openTemplate1();

      await clearSelector(templateTestId);
      await pickOption(templateTestId, 'OS-Linux-SNMP-cpu');

      await save();

      const { request } = await waitForRequest('@updateServiceTemplate1');

      expect(
        (request.body as { service_template_id: unknown }).service_template_id
      ).toBe(4);
    });

    it('shows a loop the server refuses, and stays open', async () => {
      await openTemplate1();

      // Picking a descendant the route should have left out.
      interceptAPIRequest({
        alias: 'refusedUpdate1',
        method: Method.PATCH,
        path: `**${getServiceTemplateEndpoint({ id: 1 })}`,
        response: { code: 400, message: loopMessage },
        statusCode: 400
      });

      await clearSelector(templateTestId);
      await pickOption(templateTestId, 'OS-Linux-SNMP-cpu');

      await save();

      await waitForRequest('@refusedUpdate1');

      expect(await screen.findByText(loopMessage)).toBeInTheDocument();
      expect(screen.getByTestId(panelDataTestIds.content)).toBeVisible();
    });
  });

  describe('Check command: ', () => {
    it('never requires a command, and sends the one picked with its arguments', async () => {
      await openCreationForm();

      const command = await screen.findByTestId(commandTestId);

      expect(command).not.toBeRequired();
      leave(command);
      // Arguments go with a command.
      expect(await findArgs()).toBeDisabled();
      await waitFor(() => expect(getSaveButton()).toBeEnabled());
      expect(screen.queryByText(labelRequired)).not.toBeInTheDocument();

      await pickOption(commandTestId, 'check-centreon-cpu');

      // Only active check commands, from the templates' own selector.
      const { request: commandsRequest } =
        await waitForRequest('@getForm-commands');

      expect(commandsRequest.url.pathname).toContain(
        '/api/configuration/service_templates/commands'
      );
      expect(commandsRequest.url.searchParams.getAll('type[]')).toEqual([
        'Check'
      ]);
      expect(commandsRequest.url.searchParams.get('is_activated')).toBe('true');

      await waitFor(async () => expect(await findArgs()).toBeEnabled());
      await userEvent.type(await findArgs(), '!3!80%');

      await save();

      const { request } = await waitForRequest('@createServiceTemplate');

      expect(getMonitoringProperties(request.body)).toEqual({
        check_options: { args: ['3', '80%'], command_id: 9, macros: [] },
        service_template_id: null
      });
    });

    it('enables the arguments with a command inherited from the parent', async () => {
      await openCreationForm();

      expect(await findArgs()).toBeDisabled();

      await pickOption(templateTestId, 'generic-service');
      await waitFor(async () => expect(await findArgs()).toBeEnabled());
      await userEvent.type(await findArgs(), '!5');

      await clearSelector(templateTestId);
      await waitFor(async () => expect(await findArgs()).toBeDisabled());

      await pickOption(templateTestId, 'generic-service');
      await save();

      const { request } = await waitForRequest('@createServiceTemplate');

      expect(
        (request.body as { check_options: { args: unknown } }).check_options
          .args
      ).toEqual(['5']);
    });

    it('refuses arguments partly filled', async () => {
      await openTemplate1();

      const args = await findArgs();

      await waitFor(() => expect(args).toHaveValue('!80!90'));
      await replaceValue(args, '!80!!90');
      leave(args);

      await expectError(args, labelFillAllArgumentsOrNone);
      expect(getSaveButton()).toBeDisabled();
    });

    it('sends no arguments once neither the template nor its parent has a command', async () => {
      await openTemplate1();

      await waitFor(async () => expect(await findArgs()).toHaveValue('!80!90'));
      await clearSelector(commandTestId);
      await clearSelector(templateTestId);
      await waitFor(async () => expect(await findArgs()).toBeDisabled());

      await save();

      const { request } = await waitForRequest('@updateServiceTemplate1');

      expect(
        pick(
          ['args', 'command_id'],
          (request.body as { check_options: Record<string, unknown> })
            .check_options
        )
      ).toEqual({ args: [], command_id: null });
      expect(
        (request.body as { service_template_id: unknown }).service_template_id
      ).toBeNull();
    });
  });

  describe('Custom macros: ', () => {
    it('shows what the parent picked lends, its own macros, those it inherits and its command', async () => {
      await openCreationForm();

      await pickOption(templateTestId, 'generic-service');
      await waitForRequest('@getParentTemplateMacros2');

      await waitFor(() =>
        expect(queryMacroInput(0, 'name')).toHaveValue('TIMEOUT')
      );
      expect(queryMacroInput(0, 'value')).toHaveValue('10');
      await expectRowBar(0, templateBar);
      expect(queryMacroInput(1, 'name')).toHaveValue('SNMP_COMMUNITY');
      expect(queryMacroInput(1, 'value')).toHaveAttribute('type', 'password');
      expect(queryMacroInput(2, 'name')).toHaveValue('RETRIES');
      await expectRowBar(2, templateBar);
      expect(queryMacroInput(3, 'name')).toHaveValue('PORT');
      await expectRowBar(3, commandBar);
    });

    it('creates a template with its own macros and only the inherited ones it changes', async () => {
      await openCreationForm();

      await pickOption(templateTestId, 'generic-service');
      await waitForRequest('@getParentTemplateMacros2');

      await replaceValue(await findMacroInput(0, 'value'), '20');
      await expectRowBar(0, noBar);

      await userEvent.click(
        within(screen.getByTestId(macrosTestId)).getByRole('button', {
          name: labelAddNewEntry
        })
      );
      // No value required: a template often leaves it to its services.
      await userEvent.type(await findMacroInput(4, 'name'), ' community ');

      await save();

      const { request } = await waitForRequest('@createServiceTemplate');

      expect(getMonitoringProperties(request.body)).toEqual({
        check_options: {
          args: [],
          command_id: null,
          macros: [
            {
              id: 31,
              is_password: false,
              name: 'TIMEOUT',
              parent: 'template',
              value: '20'
            },
            {
              id: null,
              is_password: false,
              name: 'COMMUNITY',
              parent: null,
              value: ''
            }
          ]
        },
        service_template_id: 2
      });
    });

    it('refuses a reserved macro name', async () => {
      await openTemplate1();

      await findMacroInput(2, 'name');
      await userEvent.click(
        within(screen.getByTestId(macrosTestId)).getByRole('button', {
          name: labelAddNewEntry
        })
      );

      const name = await findMacroInput(3, 'name');

      await userEvent.type(name, 'criticality_id');
      leave(name);

      await expectError(name, labelReservedMacroName);
      expect(getSaveButton()).toBeDisabled();
    });

    it('updates a template, keeping its stored password and leaving its inherited macros out', async () => {
      await openTemplate1();

      await replaceValue(await findMacroInput(0, 'value'), '85');

      await save();

      const { request } = await waitForRequest('@updateServiceTemplate1');

      expect(getMonitoringProperties(request.body)).toEqual({
        check_options: {
          args: ['80', '90'],
          command_id: 9,
          macros: [
            {
              id: 1,
              is_password: false,
              name: 'WARNING',
              parent: null,
              value: '85'
            },
            // Null keeps the stored password.
            {
              id: 2,
              is_password: true,
              name: 'API_TOKEN',
              parent: null,
              value: null
            }
          ]
        },
        service_template_id: 2
      });
    });
  });
};
