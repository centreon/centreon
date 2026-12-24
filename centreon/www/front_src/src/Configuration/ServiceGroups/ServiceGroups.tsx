import { userPermissionsAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import ConfigurationBase from '../ConfigurationBase';
import { type Actions, ResourceType } from '../models';
import {
  filtersAtom,
  isWelcomePageDisplayedAtom,
  selectedColumnIdsAtom
} from './atoms';
import useColumns from './Columns/useColumns';
import { defaultValues, useFormInputs, useValidationSchema } from './Form';
import type { Filters } from './models';
import {
  labelCreateServiceGroup,
  labelServiceGroups,
  labelServiceGroupsDescription,
  labelWelcomeToServiceGroups
} from './translatedLabels';
import useServiceGroups from './useServiceGroups';
import {
  columnsAtomKey,
  defaultSelectedColumnIds,
  filtersAtomKey,
  filtersInitialValues
} from './utils';

const ServiceGroups = () => {
  const { t } = useTranslation();

  const userPermissions = useAtomValue(userPermissionsAtom);
  const canEdit = !!userPermissions?.configuration_service_group_write;

  const { columns } = useColumns();
  const { api, filtersConfiguration } = useServiceGroups();
  const { groups, inputs } = useFormInputs({ canEdit });
  const { validationSchema } = useValidationSchema();

  const form = useMemo(
    () => ({ defaultValues, groups, inputs, validationSchema }),
    [groups, inputs, validationSchema]
  );

  const actions: Actions = useMemo(
    () => ({
      delete: () => canEdit,
      duplicate: () => canEdit,
      edit: canEdit,
      enableDisable: () => canEdit,
      // Delete, duplicate, enable and disable; no mass change.
      massive: canEdit,
      // Keeps the status toggle on screen, disabled, for a read-only user.
      rowActionsWithoutWriteAccess: true,
      // A row opens its group, read-only without write access.
      viewDetails: true
    }),
    [canEdit]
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
      form={form}
      formVariant="panel"
      isWelcomePageDisplayedAtom={isWelcomePageDisplayedAtom}
      labels={{
        description: t(labelServiceGroupsDescription),
        title: t(labelServiceGroups),
        welcomePage: {
          actions: {
            create: t(labelCreateServiceGroup)
          },
          title: t(labelWelcomeToServiceGroups)
        }
      }}
      resourceType={ResourceType.ServiceGroup}
      selectedColumnIdsAtom={selectedColumnIdsAtom}
    />
  );
};

export default ServiceGroups;
