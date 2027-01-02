import { userAtom, userPermissionsAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { type ReactElement, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import ConfigurationBase from '../../Configuration/ConfigurationBase';
import { type Actions, ResourceType } from '../../Configuration/models';
import { useAccessNavbar } from '../AccessOverview/useAccessNavbar';
import {
  filtersAtom,
  isWelcomePageDisplayedAtom,
  selectedColumnIdsAtom
} from './atoms';
import { useColumns } from './Columns/useColumns';
import { getDeleteWarning } from './deleteWarning';
import { defaultValues, useFormInputs, useValidationSchema } from './Form';
import type { Filters } from './models';
import {
  labelActionAccess,
  labelActionAccessDescription,
  labelAddActionAccess,
  labelWelcomeDescription,
  labelWelcomeToActionAccess
} from './translatedLabels';
import { useActionAccesses } from './useActionAccesses';
import {
  columnsAtomKey,
  defaultSelectedColumnIds,
  filtersAtomKey,
  filtersInitialValues
} from './utils';

const ActionAccesses = (): ReactElement => {
  const { t } = useTranslation();
  const navbar = useAccessNavbar();

  const user = useAtomValue(userAtom);
  const userPermissions = useAtomValue(userPermissionsAtom);
  const canEdit =
    !!user?.isAdmin || !!userPermissions?.administration_action_access_write;

  const columns = useColumns();
  const { groups, inputs } = useFormInputs({ canEdit });
  const validationSchema = useValidationSchema();
  const { api, filtersConfiguration } = useActionAccesses();

  const actions: Actions = useMemo(
    () => ({
      delete: () => canEdit,
      duplicate: () => canEdit,
      edit: canEdit,
      enableDisable: () => canEdit,
      getDeleteWarning: (rows) => getDeleteWarning({ rows, t }),
      isStatusInActionsColumn: true,
      massive: canEdit,
      // Keeps the status switch on screen, disabled, for a read-only user.
      rowActionsWithoutWriteAccess: true,
      viewDetails: true
    }),
    [canEdit, t]
  );

  return (
    <ConfigurationBase<Filters>
      actions={actions}
      api={api}
      columns={columns}
      columnsAtomKey={columnsAtomKey}
      defaultSelectedColumnIds={defaultSelectedColumnIds}
      filtersAtom={filtersAtom}
      filtersAtomKey={filtersAtomKey}
      filtersConfiguration={filtersConfiguration}
      filtersInitialValues={filtersInitialValues}
      form={{ defaultValues, groups, inputs, validationSchema }}
      formVariant="panel"
      isWelcomePageDisplayedAtom={isWelcomePageDisplayedAtom}
      labels={{
        description: t(labelActionAccessDescription),
        title: t(labelActionAccess),
        welcomePage: {
          actions: { create: t(labelAddActionAccess) },
          description: t(labelWelcomeDescription),
          title: t(labelWelcomeToActionAccess)
        }
      }}
      navbar={navbar}
      resourceType={ResourceType.ActionAccess}
      selectedColumnIdsAtom={selectedColumnIdsAtom}
    />
  );
};

export default ActionAccesses;
