import { Typography } from '@mui/material';

import { isOnPublicPageAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { NoResourcesFound } from '../../NoResourcesFound';
import { sortByType } from './buildEquipment';
import EquipmentCard from './EquipmentCard';
import { getSize } from './equipmentTypes';
import LoadingSkeleton from './LoadingSkeleton';
import type { WidgetProps } from './models';
import {
  labelEquipmentError,
  labelEquipmentStale,
  labelMoreEquipment,
  labelNoEquipment,
  labelNotOnPublicPages,
  labelPartialData
} from './translatedLabels';
import { useEquipment } from './useEquipment';

const groups = [
  {
    columns: 'grid-cols-[repeat(auto-fit,minmax(min(100%,240px),1fr))]',
    size: 'wide'
  },
  {
    columns: 'grid-cols-[repeat(auto-fit,minmax(min(100%,176px),1fr))]',
    size: 'medium'
  },
  {
    columns: 'grid-cols-[repeat(auto-fit,minmax(min(100%,104px),1fr))]',
    size: 'small'
  }
];

const Equipment = ({
  globalRefreshInterval,
  isFromPreview,
  isInViewport,
  panelData,
  panelOptions,
  refreshCount,
  widgetPrefixQuery
}: WidgetProps): ReactElement => {
  const { t } = useTranslation();
  const isOnPublicPage = useAtomValue(isOnPublicPageAtom);

  const { equipment, hasError, isPartial, notShownCount } = useEquipment({
    globalRefreshInterval,
    isEnabled: (isInViewport ?? true) && !isOnPublicPage,
    panelOptions,
    refreshCount,
    resources: panelData.resources,
    widgetPrefixQuery
  });

  if (isOnPublicPage) {
    return <NoResourcesFound label={labelNotOnPublicPages} />;
  }
  if (!equipment) {
    return hasError ? (
      <NoResourcesFound label={labelEquipmentError} />
    ) : (
      <LoadingSkeleton />
    );
  }
  if (equipment.length === 0) {
    return <NoResourcesFound label={labelNoEquipment} />;
  }

  const sorted = sortByType(equipment);

  return (
    <div className="flex h-full flex-col gap-3 overflow-auto">
      {hasError && (
        <Typography className="text-error-main" role="alert" variant="caption">
          {t(labelEquipmentStale)}
        </Typography>
      )}
      {groups
        .map(({ columns, size }) => ({
          columns,
          items: sorted.filter(({ type }) => getSize(type) === size),
          size
        }))
        .filter(({ items }) => items.length > 0)
        .map(({ columns, items, size }) => (
          <ul
            className={`m-0 grid list-none gap-x-3 gap-y-2 p-0 ${columns}`}
            key={size}
          >
            {items.map((item) => (
              <EquipmentCard
                equipment={item}
                hasLink={!isFromPreview}
                key={item.host.id}
              />
            ))}
          </ul>
        ))}
      {notShownCount > 0 && (
        <Typography className="text-text-secondary" variant="caption">
          {t(labelMoreEquipment, { count: notShownCount })}
        </Typography>
      )}
      {isPartial && (
        <Typography className="text-text-secondary" variant="caption">
          {t(labelPartialData)}
        </Typography>
      )}
    </div>
  );
};

export default Equipment;
