import { Typography } from '@mui/material';

import { isOnPublicPageAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { partition } from 'ramda';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { NoResourcesFound } from '../../NoResourcesFound';
import { sortByType } from './buildEquipment';
import { isSmall } from './Drawings';
import EquipmentCard from './EquipmentCard';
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

  const [small, wide] = partition(
    ({ type }) => isSmall(type),
    sortByType(equipment)
  );

  return (
    <div className="flex h-full flex-col gap-3 overflow-auto">
      {hasError && (
        <Typography className="text-error-main" role="alert" variant="caption">
          {t(labelEquipmentStale)}
        </Typography>
      )}
      {[wide, small]
        .filter((items) => items.length > 0)
        .map((items) => (
          <ul
            className={`m-0 grid list-none gap-x-3 gap-y-2 p-0 ${
              items === small
                ? 'grid-cols-[repeat(auto-fit,minmax(min(100%,104px),1fr))]'
                : 'grid-cols-[repeat(auto-fit,minmax(min(100%,240px),1fr))]'
            }`}
            key={items[0].type}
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
