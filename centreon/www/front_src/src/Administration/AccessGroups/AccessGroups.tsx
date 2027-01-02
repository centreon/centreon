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
  labelAccessRules,
  labelAccessRulesDescription,
  labelAddAccessRule,
  labelWelcomeDescription,
  labelWelcomeToAccessRules
} from './translatedLabels';
import { useAccessGroups } from './useAccessGroups';
import {
  columnsAtomKey,
  defaultSelectedColumnIds,
  filtersAtomKey,
  filtersInitialValues
} from './utils';

const AccessGroups = (): ReactElement => {
  const { t } = useTranslation();
  const navbar = useAccessNavbar();

  const user = useAtomValue(userAtom);
  const userPermissions = useAtomValue(userPermissionsAtom);
  const canEdit =
    !!user?.isAdmin || !!userPermissions?.administration_access_group_write;

  const columns = useColumns();
  const { groups, inputs } = useFormInputs({ canEdit });
  const validationSchema = useValidationSchema();
  const { api, filtersConfiguration } = useAccessGroups();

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
        description: t(labelAccessRulesDescription),
        title: t(labelAccessRules),
        welcomePage: {
          actions: { create: t(labelAddAccessRule) },
          description: t(labelWelcomeDescription),
          title: t(labelWelcomeToAccessRules)
        }
      }}
      navbar={navbar}
      resourceType={ResourceType.AccessRule}
      selectedColumnIdsAtom={selectedColumnIdsAtom}
    />
  );
};

export default AccessGroups;
