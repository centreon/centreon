import { StarOutline as MakeDefaultIcon } from '@mui/icons-material';

import { type ReactElement, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import ConfigurationBase from '../../../Configuration/ConfigurationBase';
import { type Actions, ResourceType } from '../../../Configuration/models';
import { performancesNavbar } from '../shared/navbar';
import { labelMakeDefault, labelTemplates } from '../shared/translatedLabels';
import { useCanWrite } from '../shared/useCanWrite';
import { useMakeDefault } from '../shared/useMakeDefault';
import { getGraphTemplateEndpoint } from './api/endpoints';
import {
  filtersAtom,
  isWelcomePageDisplayedAtom,
  selectedColumnIdsAtom
} from './atoms';
import { useColumns } from './Columns/useColumns';
import { defaultValues, useFormInputs, useValidationSchema } from './Form';
import type { Filters } from './models';
import {
  labelAddTemplate,
  labelDefaultTemplateChanged,
  labelTemplatesDescription,
  labelWelcomeDescription,
  labelWelcomeToTemplates
} from './translatedLabels';
import { getDeleteWarning } from './usage';
import { useGraphTemplates } from './useGraphTemplates';
import {
  columnsAtomKey,
  defaultSelectedColumnIds,
  filtersAtomKey,
  filtersInitialValues
} from './utils';

const Templates = (): ReactElement => {
  const { t } = useTranslation();

  const canWrite = useCanWrite('monitoring_performance_graph_template_write');

  const columns = useColumns();
  const { groups, inputs } = useFormInputs({ canEdit: canWrite });
  const validationSchema = useValidationSchema();
  const { api, filtersConfiguration } = useGraphTemplates();
  const makeDefault = useMakeDefault({
    getEndpoint: getGraphTemplateEndpoint,
    labelChanged: labelDefaultTemplateChanged
  });

  const actions: Actions = useMemo(
    () => ({
      // There is always a default template: it goes once another one takes over.
      delete: (row) => canWrite && !row?.isDefault,
      duplicate: () => canWrite,
      edit: canWrite,
      getDeleteWarning: (rows) => getDeleteWarning({ rows, t }),
      massive: canWrite && { delete: true, duplicate: true },
      rowActions: [
        {
          dataTestId: ({ id }) => `make-default_${id}`,
          Icon: MakeDefaultIcon,
          isVisible: ({ isDefault }) => !isDefault,
          label: labelMakeDefault,
          onClick: makeDefault
        }
      ],
      // Left out of a selection, as it cannot be deleted.
      selectable: ({ isDefault }) => !isDefault,
      viewDetails: true
    }),
    [canWrite, makeDefault, t]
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
        description: t(labelTemplatesDescription),
        title: t(labelTemplates),
        welcomePage: {
          actions: { create: t(labelAddTemplate) },
          description: t(labelWelcomeDescription),
          title: t(labelWelcomeToTemplates)
        }
      }}
      navbar={performancesNavbar}
      resourceType={ResourceType.GraphTemplate}
      selectedColumnIdsAtom={selectedColumnIdsAtom}
    />
  );
};

export default Templates;
