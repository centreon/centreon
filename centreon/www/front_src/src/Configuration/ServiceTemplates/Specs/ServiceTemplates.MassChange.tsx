import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { listingDataTestIds } from '../../ConfigurationBase/Listing/dataTestIds';
import { panelDataTestIds } from '../../ConfigurationBase/Panel/dataTestIds';
import {
  labelFailedToUpdateSomeResources,
  labelMassChange
} from '../../ConfigurationBase/translatedLabels';
import { labelNone } from '../../ResourceForm/translatedLabels';
import {
  labelNoneNeedsReplacement,
  labelReplacementOverwritesLists
} from '../translatedLabels';
import initialize from './initialize';

const prefix = 'service-template-form';

const testIds = {
  categories: `${prefix}-categories`,
  command: `${prefix}-check-options-command`,
  contactGroups: `${prefix}-notifications-contact-groups`,
  linkedHostTemplates: `${prefix}-host-templates`,
  maxCheckAttempts: `${prefix}-scheduling-options-maxCheckAttempts`,
  traps: `${prefix}-traps`
};

const initializeListing = async (
  props: Parameters<typeof initialize>[0] = {}
): Promise<void> => {
  initialize(props);

  await waitForRequest('@getAllServiceTemplates');
  await screen.findByText('generic-service-custom');
};

const tickRow = async (id: number): Promise<void> => {
  await userEvent.click(screen.getByLabelText(`Select row ${id}`));
};

const openMassChange = async (): Promise<void> => {
  await userEvent.click(screen.getByTestId(listingDataTestIds.moreActions));
  await userEvent.click(
    within(
      (await screen.findAllByRole('menu')).at(-1) as HTMLElement
    ).getByText(labelMassChange)
  );
};

const openOnTemplates = async (ids: Array<number>): Promise<void> => {
  for (const id of ids) {
    await tickRow(id);
  }

  await openMassChange();
};

const getHeader = (): Promise<HTMLElement> =>
  screen.findByTestId(panelDataTestIds.header);

// The last one opened: a closing popper may still be in the page.
const getPopper = async (): Promise<HTMLElement> => {
  await waitFor(() =>
    expect(document.querySelector('.MuiAutocomplete-popper')).not.toBeNull()
  );

  return [...document.querySelectorAll('.MuiAutocomplete-popper')].at(
    -1
  ) as HTMLElement;
};

const pick = async (testId: string, option: string): Promise<void> => {
  await userEvent.click(await screen.findByTestId(testId));
  await userEvent.click(await within(await getPopper()).findByText(option));
  await userEvent.keyboard('{Escape}');
};

const setMode = async (
  field: string,
  mode: 'replacement' | 'removal'
): Promise<void> => {
  await userEvent.click(
    await screen.findByTestId(`${prefix}-update-mode-${field}-${mode}`)
  );
};

// `@centreon/ui` text fields put the same test id on the wrapper and the
// input: the input is the second one.
const getMaxCheckAttempts = async (): Promise<HTMLInputElement> =>
  (
    await screen.findAllByTestId(testIds.maxCheckAttempts)
  )[1] as HTMLInputElement;

const save = async (): Promise<void> => {
  await userEvent.click(
    document.querySelector(
      `button[data-testid="${panelDataTestIds.save}"]`
    ) as HTMLButtonElement
  );
};

const confirm = async (): Promise<void> => {
  await userEvent.click(await screen.findByTestId('confirm'));
};

const expectConfirmation = async (text: string): Promise<void> => {
  expect(
    await screen.findByTestId('mass-change-confirmation')
  ).toHaveTextContent(new RegExp(`^${text}$`));
};

const expectNoWarning = (): void => {
  expect(screen.queryByTestId('mass-change-warning')).not.toBeInTheDocument();
};

const expectWarning = async (text: string): Promise<void> => {
  expect(await screen.findByTestId('mass-change-warning')).toHaveTextContent(
    text
  );
};

// Exactly these templates were written to, as many times, each with this
// body when one is given. Template 3 is locked: never written to.
const expectPatchedTemplates = async (
  expectedIds: Array<number>,
  body?: object
): Promise<void> => {
  await waitFor(() => {
    [1, 2, 3].forEach((id) => {
      const calls = getRequestCalls(`updateServiceTemplate${id}`);

      expect(calls).toHaveLength(expectedIds.filter((x) => x === id).length);

      calls.forEach(({ answered, request }) => {
        expect(request.method).toBe('PATCH');
        expect(request.url.pathname).toMatch(
          new RegExp(`/api/configuration/service_templates/${id}$`)
        );

        if (body) {
          expect(request.body).toEqual(body);
        }

        // Answered too, not only sent: requests are logged on arrival.
        expect(answered).toBe(true);
      });
    });
  });
};

export default () => {
  describe('Mass change: ', () => {
    it('offers the template fields, nothing that belongs to one template', async () => {
      await initializeListing();

      await openOnTemplates([1, 2]);

      expect(await getHeader()).toHaveTextContent(`${labelMassChange} (2)`);
      await screen.findByTestId(testIds.linkedHostTemplates);
      // Offered, never required.
      expect(screen.getByTestId(testIds.command)).toBeInTheDocument();
      expect(screen.getByTestId(testIds.traps)).toBeInTheDocument();
      expect(screen.getByTestId(testIds.categories)).toBeInTheDocument();
      expect(await getMaxCheckAttempts()).toBeInTheDocument();
      // An update mode for each relation list, Removal included; the
      // notification options and the stalking options, as on a service, have
      // Incremental and Replacement only.
      const removableLists = [
        'linkedHostTemplates',
        'snmpTraps',
        'categories',
        'contacts'
      ];

      [...removableLists, 'notificationOptions', 'stalkingOptions'].forEach(
        (field) => {
          ['incremental', 'replacement'].forEach((mode) => {
            expect(
              screen.getByTestId(`${prefix}-update-mode-${field}-${mode}`)
            ).toBeInTheDocument();
          });
          expect(
            screen.queryByTestId(`${prefix}-update-mode-${field}-removal`)
          ).toEqual(removableLists.includes(field) ? expect.anything() : null);
        }
      );

      [
        `${prefix}-name`,
        `${prefix}-alias`,
        `${prefix}-template`,
        `${prefix}-check-options-macros`
      ].forEach((testId) => {
        expect(screen.queryByTestId(testId)).not.toBeInTheDocument();
      });
    });

    it('patches each selected template with what was added, nothing else', async () => {
      await initializeListing();

      await openOnTemplates([1, 2]);

      await pick(testIds.linkedHostTemplates, 'OS-Linux-SNMP');
      await userEvent.type(await getMaxCheckAttempts(), '3');

      await save();
      await expectConfirmation(
        'The changes will be applied to 2 service templates.'
      );
      expectNoWarning();
      await confirm();

      await expectPatchedTemplates([1, 2], {
        host_template_ids_to_add: [11],
        monitoring_engine: { max_check_attempts: 3 }
      });
      expect(
        await screen.findByText('Service templates updated')
      ).toBeInTheDocument();
    });

    it('takes out of each template what a list set to Removal picks', async () => {
      await initializeListing();

      await openOnTemplates([1]);

      await setMode('linkedHostTemplates', 'removal');
      await pick(testIds.linkedHostTemplates, 'App-DB-MySQL');
      await setMode('categories', 'removal');
      await pick(testIds.categories, 'Web');
      await setMode('contacts', 'removal');
      await pick(testIds.contactGroups, 'Guests');

      await save();
      // Removal overwrites nothing: no warning.
      await expectConfirmation(
        'The changes will be applied to 1 service template.'
      );
      expectNoWarning();
      await confirm();

      await expectPatchedTemplates([1], {
        category_ids_to_remove: [3],
        host_template_ids_to_remove: [13],
        notifications: { contact_groups_to_remove: [4] }
      });
    });

    it('warns before a list set to Replacement overwrites, or empties, those of the templates', async () => {
      await initializeListing();

      await openOnTemplates([1, 2]);

      await setMode('snmpTraps', 'replacement');
      await setMode('linkedHostTemplates', 'replacement');
      await pick(testIds.linkedHostTemplates, 'OS-Windows-SNMP');

      await save();
      await expectWarning(labelReplacementOverwritesLists);
      await confirm();

      await expectPatchedTemplates([1, 2], {
        host_template_ids: [12],
        trap_ids: []
      });
    });

    it('warns that None needs Replacement to reach a template with other options', async () => {
      await initializeListing();

      await openOnTemplates([1]);

      await userEvent.click(await screen.findByLabelText(labelNone));

      await save();
      await expectWarning(labelNoneNeedsReplacement);
      await confirm();

      await expectPatchedTemplates([1], {
        notifications: { options_to_add: ['none'] }
      });
    });

    it('leaves the locked template out of a select-all mass change', async () => {
      await initializeListing();

      await userEvent.click(screen.getByLabelText('Select all'));
      await openMassChange();

      expect(await getHeader()).toHaveTextContent(`${labelMassChange} (2)`);

      await userEvent.type(await getMaxCheckAttempts(), '4');
      await save();
      await confirm();

      await expectPatchedTemplates([1, 2], {
        monitoring_engine: { max_check_attempts: 4 }
      });
    });

    it('names the template that failed and keeps the panel open on it alone', async () => {
      await initializeListing({ patchFails: [2] });

      await openOnTemplates([1, 2]);

      await pick(testIds.categories, 'Database');
      await save();
      await confirm();

      await expectPatchedTemplates([1, 2], { category_ids_to_add: [4] });

      const warning = await screen.findByText(
        `${labelFailedToUpdateSomeResources}: generic-service`
      );

      expect(warning.closest('[role="alert"]')).not.toBeNull();
      await waitFor(async () =>
        expect(await getHeader()).toHaveTextContent(`${labelMassChange} (1)`)
      );

      await save();
      await expectConfirmation(
        'The changes will be applied to 1 service template.'
      );
      await confirm();

      // Template 1 is not written to again, template 2 gets the same change.
      await expectPatchedTemplates([1, 2, 2], { category_ids_to_add: [4] });
    });

    it('offers no mass change to a user who may only look at templates', async () => {
      await initializeListing({ hasWriteAccess: false });

      expect(
        screen.queryByTestId(listingDataTestIds.moreActions)
      ).not.toBeInTheDocument();
      expect(screen.queryByLabelText('Select row 1')).not.toBeInTheDocument();
      expect(screen.queryByText(labelMassChange)).not.toBeInTheDocument();
    });
  });
};
