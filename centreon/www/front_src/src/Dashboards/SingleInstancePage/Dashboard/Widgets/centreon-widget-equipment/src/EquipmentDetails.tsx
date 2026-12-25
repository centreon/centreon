import { Divider, Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { compareConditions, getCondition } from './condition';
import { conditionColors } from './Drawings/palette';
import { getTypeLabel } from './equipmentTypes';
import { conditionLabels } from './labels';
import type { Equipment } from './models';
import {
  labelMoreServices,
  labelOpenInResourcesStatus
} from './translatedLabels';

interface Props {
  equipment: Equipment;
  hasLink: boolean;
}

const maxServicesShown = 10;

const EquipmentDetails = ({ equipment, hasLink }: Props): ReactElement => {
  const { t } = useTranslation();
  const { host, services, type } = equipment;

  const sortedServices = [...services].sort((a, b) =>
    compareConditions(getCondition(a), getCondition(b))
  );
  const hidden = services.length - maxServicesShown;

  return (
    <div className="flex w-72 flex-col">
      <header className="flex flex-col px-3 py-2">
        <Typography className="truncate font-bold" variant="body2">
          {host.name}
        </Typography>
        <Typography className="text-text-secondary" variant="caption">
          {t(getTypeLabel(type))}
        </Typography>
      </header>
      {services.length > 0 && (
        <>
          <Divider />
          <ul className="m-0 flex list-none flex-col gap-1 px-3 py-2">
            {sortedServices.slice(0, maxServicesShown).map((service) => {
              const condition = getCondition(service);

              return (
                <li className="flex items-center gap-2" key={service.id}>
                  <span
                    aria-hidden
                    className="size-2 shrink-0 rounded-full"
                    style={{ backgroundColor: conditionColors[condition] }}
                  />
                  <Typography
                    className="min-w-0 flex-1 truncate"
                    variant="caption"
                  >
                    {service.name}
                  </Typography>
                  <Typography className="text-text-secondary" variant="caption">
                    {t(conditionLabels[condition])}
                  </Typography>
                </li>
              );
            })}
            {hidden > 0 && (
              <Typography
                className="text-text-secondary"
                component="li"
                variant="caption"
              >
                {t(labelMoreServices, { count: hidden })}
              </Typography>
            )}
          </ul>
        </>
      )}
      {hasLink && (
        <>
          <Divider />
          <Typography
            className="px-3 py-1.5 text-text-secondary"
            variant="caption"
          >
            {t(labelOpenInResourcesStatus)}
          </Typography>
        </>
      )}
    </div>
  );
};

export default EquipmentDetails;
