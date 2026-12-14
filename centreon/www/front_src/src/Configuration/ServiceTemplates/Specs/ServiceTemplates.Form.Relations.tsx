import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { panelDataTestIds } from '../../ConfigurationBase/Panel/dataTestIds';
import { labelServiceGroups } from '../../Services/translatedLabels';
import {
  labelGraphTemplate,
  labelLinkedHostTemplates,
  labelRelations,
  labelServiceCategories,
  labelServiceTraps
} from '../translatedLabels';
import initialize from './initialize';

const testIds = {
  categories: 'service-template-form-categories',
  graphTemplate: 'service-template-form-graph-template',
  linkedHostTemplates: 'service-template-form-host-templates',
  severity: 'service-template-form-severity',
  traps: 'service-template-form-traps'
};

// The selectors of this section, by alias.
const selectorAliases = [
  'getForm-host_templates',
  'getForm-traps',
  'getForm-service_categories',
  'getForm-service_severities',
  'getForm-graph_templates'
];

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAllServiceTemplates');
};

const openRow = async (name: string, alias: string): Promise<void> => {
  await userEvent.click(await screen.findByText(name));

  await waitForRequest(alias);
};

const openCreationForm = async (): Promise<void> => {
  await userEvent.click(await screen.findByTestId('add-resource'));
};

const getSaveButton = (): HTMLButtonElement =>
  document.querySelector(
    `button[data-testid="${panelDataTestIds.save}"]`
  ) as HTMLButtonElement;

// Enabled once the form has validated what was picked last: a click before
// that is lost.
const save = async (): Promise<void> => {
  await waitFor(() => expect(getSaveButton()).toBeEnabled());
  await userEvent.click(getSaveButton());
};

// The last one opened: a closing popper may still be in the page.
const getPopper = async (): Promise<HTMLElement> => {
  await waitFor(() =>
    expect(document.querySelector('.MuiAutocomplete-popper')).not.toBeNull()
  );

  return [
    ...document.querySelectorAll<HTMLElement>('.MuiAutocomplete-popper')
  ].at(-1) as HTMLElement;
};

// Scoped to the popper: a name can also appear in the listing behind it.
const pickOption = async (option: string): Promise<void> => {
  await userEvent.click(await within(await getPopper()).findByText(option));
};

// Found by label, so two swapped labels turn the test red.
const getChips = (label: string): Array<string> =>
  Array.from(
    (
      screen.getByLabelText(label).closest('.MuiAutocomplete-root') as Element
    ).querySelectorAll('.MuiChip-root')
  ).map((chip) => chip.textContent ?? '');

// `@centreon/ui` text fields put the test id on the wrapper and the input.
const getInput = async (testId: string): Promise<HTMLInputElement> =>
  (await screen.findAllByTestId(testId))[1] as HTMLInputElement;

const fillIdentity = async (): Promise<void> => {
  await userEvent.type(
    await getInput('service-template-form-name'),
    'generic-web'
  );
  await userEvent.type(
    await getInput('service-template-form-alias'),
    'Generic web'
  );
};

const waitForName = async (name: string): Promise<void> => {
  await waitFor(async () =>
    expect(await getInput('service-template-form-name')).toHaveValue(name)
  );
};

export default () => {
  describe('Relations: ', () => {
    it('opens a template on the relations the detail endpoint returns', async () => {
      await initializeListing();

      await openRow('generic-service-custom', '@getServiceTemplate1');

      // The title shows more than once: the first, once the panel is in.
      await waitFor(() =>
        expect(screen.getAllByText(labelRelations)[0]).toBeVisible()
      );
      await waitFor(() =>
        expect(getChips(labelLinkedHostTemplates)).toEqual([
          'OS-Linux-SNMP',
          'OS-Windows-SNMP'
        ])
      );
      // `vendor - trap`, as in the legacy form.
      expect(getChips(labelServiceTraps)).toEqual(['Generic - linkDown']);
      expect(getChips(labelServiceCategories)).toEqual(['Web']);
      // `name (level)`, as the legacy select shows a severity.
      expect(screen.getByTestId(testIds.severity)).toHaveValue('Major (2)');
      expect(screen.getByLabelText(labelGraphTemplate)).toHaveValue('CPU');
      // A template is in no service group.
      expect(
        screen.queryByLabelText(labelServiceGroups)
      ).not.toBeInTheDocument();
    });

    it('opens a template whose detail leaves its relations out, with none', async () => {
      initialize({ search: '?mode=edit&id=4' });

      await waitForRequest('@getServiceTemplate4');
      // The form opens on the detail, not on the defaults a failed decode
      // leaves.
      await waitForName('OS-Linux-SNMP-cpu');

      expect(getChips(labelLinkedHostTemplates)).toEqual([]);
      expect(getChips(labelServiceTraps)).toEqual([]);
      expect(getChips(labelServiceCategories)).toEqual([]);
      expect(screen.getByTestId(testIds.severity)).toHaveValue('');
      expect(screen.getByTestId(testIds.graphTemplate)).toHaveValue('');
    });

    it('sends the picked relations as ids', async () => {
      await initializeListing();

      await openRow('generic-service-custom', '@getServiceTemplate1');
      await waitFor(() =>
        expect(getChips(labelLinkedHostTemplates)).toHaveLength(2)
      );

      await userEvent.click(screen.getByTestId(testIds.linkedHostTemplates));

      const { request: hostTemplatesRequest } = await waitForRequest(
        '@getForm-host_templates'
      );

      // Under the template routes of API Platform.
      expect(hostTemplatesRequest.url.pathname).toContain(
        '/api/configuration/service_templates/host_templates'
      );
      expect(hostTemplatesRequest.url.pathname).not.toContain('/api/latest');

      await pickOption('App-DB-MySQL');
      // A multi-select stays open after a pick.
      await userEvent.keyboard('{Escape}');

      await userEvent.click(screen.getByTestId(testIds.traps));
      const { request: trapsRequest } = await waitForRequest('@getForm-traps');

      expect(trapsRequest.url.pathname).toContain(
        '/api/configuration/service_templates/traps'
      );
      await pickOption('Generic - linkUp');
      await userEvent.keyboard('{Escape}');

      await userEvent.click(screen.getByTestId(testIds.categories));
      await waitForRequest('@getForm-service_categories');
      await pickOption('Database');
      await userEvent.keyboard('{Escape}');

      await userEvent.click(screen.getByTestId(testIds.severity));
      await waitForRequest('@getForm-service_severities');
      await pickOption('Critical (1)');
      await waitFor(() =>
        expect(screen.getByTestId(testIds.severity)).toHaveValue('Critical (1)')
      );

      await userEvent.click(screen.getByTestId(testIds.graphTemplate));
      await waitForRequest('@getForm-graph_templates');
      await pickOption('Memory');
      await waitFor(() =>
        expect(screen.getByTestId(testIds.graphTemplate)).toHaveValue('Memory')
      );

      await save();

      const { request } = await waitForRequest('@updateServiceTemplate1');

      expect(request.body).toMatchObject({
        category_ids: [3, 4],
        graph_template_id: 8,
        host_template_ids: [11, 12, 13],
        severity_id: 2,
        trap_ids: [21, 22]
      });
      expect(request.body).not.toHaveProperty('service_group_ids');
    });

    it('creates a template with no relation by default', async () => {
      await initializeListing();

      await openCreationForm();

      // None is required, so nothing flags them.
      expect(
        await screen.findByTestId(testIds.linkedHostTemplates)
      ).toBeInTheDocument();
      expect(getChips(labelLinkedHostTemplates)).toEqual([]);

      await fillIdentity();
      await save();

      const { request } = await waitForRequest('@createServiceTemplate');

      expect(request.body).toMatchObject({
        category_ids: [],
        graph_template_id: null,
        host_template_ids: [],
        severity_id: null,
        trap_ids: []
      });
      expect(request.body).not.toHaveProperty('service_group_ids');
    });

    it('links host templates on a cloud platform, with no trap nor graph template', async () => {
      await initializeListing({ isCloudPlatform: true });

      await openRow('generic-service-custom', '@getServiceTemplate1');

      await waitFor(() =>
        expect(getChips(labelLinkedHostTemplates)).toEqual([
          'OS-Linux-SNMP',
          'OS-Windows-SNMP'
        ])
      );
      expect(screen.queryByTestId(testIds.traps)).not.toBeInTheDocument();
      expect(
        screen.queryByLabelText(labelServiceTraps)
      ).not.toBeInTheDocument();
      expect(
        screen.queryByTestId(testIds.graphTemplate)
      ).not.toBeInTheDocument();

      // Emptied: optional on cloud too.
      await userEvent.click(
        within(
          screen
            .getByLabelText(labelLinkedHostTemplates)
            .closest('.MuiAutocomplete-root') as HTMLElement
        ).getAllByTestId('CancelIcon')[0]
      );

      await save();

      const { request } = await waitForRequest('@updateServiceTemplate1');

      expect(request.body).toHaveProperty('host_template_ids', [12]);
      expect(request.body).not.toHaveProperty('trap_ids');
      expect(request.body).not.toHaveProperty('graph_template_id');
    });

    it('disables the relations for a user who may only look at templates, and reads no selector', async () => {
      await initializeListing({ hasWriteAccess: false });

      await openRow('generic-service-custom', '@getServiceTemplate1');

      await waitFor(() =>
        expect(screen.getByTestId(testIds.linkedHostTemplates)).toBeDisabled()
      );
      [
        testIds.traps,
        testIds.categories,
        testIds.severity,
        testIds.graphTemplate
      ].forEach((testId) => {
        expect(screen.getByTestId(testId)).toBeDisabled();
      });
      // The selector routes are granted by the write right only.
      expect(
        selectorAliases.flatMap((alias) => getRequestCalls(alias))
      ).toEqual([]);
    });
  });
};
