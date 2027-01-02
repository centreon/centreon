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
  labelAddResourceAccess,
  labelResourceAccess,
  labelResourceAccessDescription,
  labelWelcomeDescription,
  labelWelcomeToResourceAccess
} from './translatedLabels';
import { useResourceAccesses } from './useResourceAccesses';
import {
  columnsAtomKey,
  defaultSelectedColumnIds,
  filtersAtomKey,
  filtersInitialValues
} from './utils';

const ResourceAccesses = (): ReactElement => {
  const { t } = useTranslation();
  const navbar = useAccessNavbar();

  const user = useAtomValue(userAtom);
  const userPermissions = useAtomValue(userPermissionsAtom);
  const canEdit =
    !!user?.isAdmin || !!userPermissions?.administration_resource_access_write;

  const columns = useColumns();
  const { groups, inputs } = useFormInputs({ canEdit });
  const validationSchema = useValidationSchema();
  const { api, filtersConfiguration } = useResourceAccesses();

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
        description: t(labelResourceAccessDescription),
        title: t(labelResourceAccess),
        welcomePage: {
          actions: { create: t(labelAddResourceAccess) },
          description: t(labelWelcomeDescription),
          title: t(labelWelcomeToResourceAccess)
        }
      }}
      navbar={navbar}
      resourceType={ResourceType.ResourceAccess}
      selectedColumnIdsAtom={selectedColumnIdsAtom}
    />
  );
};

export default ResourceAccesses;
