import { FormHelperText, Typography } from '@mui/material';

import { SelectField } from '@centreon/ui';

import { useFormikContext } from 'formik';
import { useAtomValue } from 'jotai';
import { omit } from 'ramda';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { dashboardRefreshIntervalAtom } from '../../../../atoms';
import Subtitle from '../../../../components/Subtitle';
import { useCanEditProperties } from '../../../../hooks/useCanEditDashboard';
import {
  getTypeLabel,
  isEquipmentType,
  typeFamilies
} from '../../../../Widgets/centreon-widget-equipment/src/equipmentTypes';
import type { PanelOptions } from '../../../../Widgets/centreon-widget-equipment/src/models';
import {
  labelAutomaticType,
  labelDrawHostAs,
  labelEquipmentError,
  labelMoreEquipment,
  labelSelectHostsFirst
} from '../../../../Widgets/centreon-widget-equipment/src/translatedLabels';
import { useEquipment } from '../../../../Widgets/centreon-widget-equipment/src/useEquipment';
import type { Resource } from '../../../../Widgets/models';
import { areResourcesFullfilled } from '../../../../Widgets/utils';
import type { Widget, WidgetPropertyProps } from '../../../models';

const automatic = 'auto';

// The hosts keep their order here, whatever the type chosen for them.
const EquipmentTypes = ({
  label,
  propertyName
}: WidgetPropertyProps): ReactElement => {
  const { t } = useTranslation();
  const { values, setFieldValue } = useFormikContext<Widget>();
  const { canEditField } = useCanEditProperties();
  const globalRefreshInterval = useAtomValue(dashboardRefreshIntervalAtom);

  const { resources = [] } = (values.data ?? {}) as {
    resources?: Array<Resource>;
  };
  const areHostsSelected =
    resources.length > 0 && areResourcesFullfilled(resources);
  const panelOptions = values.options as unknown as PanelOptions;
  const hostTypes = panelOptions.hostTypes ?? {};

  // The same requests as the preview, which are sent once for both.
  const {
    equipment = [],
    hasError,
    notShownCount
  } = useEquipment({
    globalRefreshInterval: globalRefreshInterval ?? {
      interval: null,
      type: 'manual'
    },
    isEnabled: areHostsSelected,
    panelOptions,
    resources
  });

  const options = typeFamilies.flatMap(({ label: family, types }) => [
    { id: `family-${family}`, name: t(family), type: 'header' as const },
    ...types.map((type) => ({ id: type, name: t(getTypeLabel(type)) }))
  ]);

  const changeType =
    (hostId: number) =>
    ({ target }: { target: { value: unknown } }): void => {
      const others = omit([String(hostId)], hostTypes);

      setFieldValue(
        `options.${propertyName}`,
        target.value === automatic
          ? others
          : { ...others, [hostId]: target.value }
      );
    };

  return (
    <div className="flex flex-col gap-2">
      <Subtitle>{t(label)}</Subtitle>
      {!areHostsSelected && (
        <Typography className="text-text-secondary" variant="body2">
          {t(labelSelectHostsFirst)}
        </Typography>
      )}
      {areHostsSelected && hasError && (
        <FormHelperText error>{t(labelEquipmentError)}</FormHelperText>
      )}
      {areHostsSelected && equipment.length > 0 && (
        <ul className="m-0 flex max-h-80 list-none flex-col gap-2 overflow-auto p-0">
          {equipment.map(({ host, recognizedType }) => {
            const chosenType = hostTypes[host.id];
            const typeForAll = panelOptions.equipmentType;
            const automaticType = isEquipmentType(typeForAll)
              ? typeForAll
              : recognizedType;
            const ariaLabel = t(labelDrawHostAs, { host: host.name });

            return (
              <li className="grid grid-cols-2 items-center gap-2" key={host.id}>
                <Typography
                  className="truncate"
                  title={host.name}
                  variant="body2"
                >
                  {host.name}
                </Typography>
                <SelectField
                  ariaLabel={ariaLabel}
                  dataTestId={`equipment-type-${host.id}`}
                  disabled={!canEditField}
                  fullWidth
                  onChange={changeType(host.id)}
                  options={[
                    {
                      id: automatic,
                      name: t(labelAutomaticType, {
                        type: t(getTypeLabel(automaticType))
                      })
                    },
                    ...options
                  ]}
                  selectedOptionId={
                    isEquipmentType(chosenType) ? chosenType : automatic
                  }
                />
              </li>
            );
          })}
        </ul>
      )}
      {areHostsSelected && notShownCount > 0 && (
        <Typography className="text-text-secondary" variant="caption">
          {t(labelMoreEquipment, { count: notShownCount })}
        </Typography>
      )}
    </div>
  );
};

export default EquipmentTypes;
