import { StarOutline as MakeDefaultIcon } from '@mui/icons-material';

import { type ReactElement, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import ConfigurationBase from '../../../Configuration/ConfigurationBase';
import { type Actions, ResourceType } from '../../../Configuration/models';
import { performancesNavbar } from '../shared/navbar';
import { labelCurves, labelMakeDefault } from '../shared/translatedLabels';
import { useCanWrite } from '../shared/useCanWrite';
import { useMakeDefault } from '../shared/useMakeDefault';
import { getCurveEndpoint } from './api/endpoints';
import {
  filtersAtom,
  isWelcomePageDisplayedAtom,
  selectedColumnIdsAtom
} from './atoms';
import { useColumns } from './Columns/useColumns';
import { defaultValues, useFormInputs, useValidationSchema } from './Form';
import type { Filters } from './models';
import {
  labelAddCurve,
  labelCurvesDescription,
  labelDefaultCurveChanged,
  labelWelcomeDescription,
  labelWelcomeToCurves
} from './translatedLabels';
import { useCurves } from './useCurves';
import {
  columnsAtomKey,
  defaultSelectedColumnIds,
  filtersAtomKey,
  filtersInitialValues
} from './utils';

const Curves = (): ReactElement => {
  const { t } = useTranslation();

  const canWrite = useCanWrite('monitoring_performance_curve_write');

  const columns = useColumns();
  const { groups, inputs } = useFormInputs({ canEdit: canWrite });
  const validationSchema = useValidationSchema();
  const { api, filtersConfiguration } = useCurves();
  const makeDefault = useMakeDefault({
    getEndpoint: getCurveEndpoint,
    labelChanged: labelDefaultCurveChanged
  });

  const actions: Actions = useMemo(
    () => ({
      // There is always a default curve: it goes once another one takes over.
      delete: (row) => canWrite && !row?.isDefault,
      duplicate: () => canWrite,
      edit: canWrite,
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
    [canWrite, makeDefault]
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
        description: t(labelCurvesDescription),
        title: t(labelCurves),
        welcomePage: {
          actions: { create: t(labelAddCurve) },
          description: t(labelWelcomeDescription),
          title: t(labelWelcomeToCurves)
        }
      }}
      navbar={performancesNavbar}
      resourceType={ResourceType.GraphCurve}
      selectedColumnIdsAtom={selectedColumnIdsAtom}
    />
  );
};

export default Curves;
