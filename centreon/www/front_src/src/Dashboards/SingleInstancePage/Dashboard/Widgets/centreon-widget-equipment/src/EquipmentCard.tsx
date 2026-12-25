import { Typography } from '@mui/material';

import { Tooltip } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { getResourcesUrl } from '../../utils';
import { drawings } from './Drawings';
import { conditionColors } from './Drawings/palette';
import EquipmentDetails from './EquipmentDetails';
import { getSize, getTypeLabel } from './equipmentTypes';
import { getSummary } from './getSummary';
import { conditionLabels } from './labels';
import type { Equipment } from './models';

interface Props {
  equipment: Equipment;
  hasLink: boolean;
}

const maxWidths = {
  medium: 'max-w-64',
  small: 'max-w-48',
  wide: 'max-w-md'
};

const getHostUrl = ({ id, name }: { id: number; name: string }): string =>
  getResourcesUrl({
    allResources: [{ resources: [{ id, name }], resourceType: 'host' }],
    isForOneResource: true,
    resource: { id, type: 'host', uuid: `h${id}` },
    states: [],
    statuses: [],
    type: 'all'
  });

const EquipmentCard = ({ equipment, hasLink }: Props): ReactElement => {
  const { t } = useTranslation();
  const { condition, host, type } = equipment;

  const size = getSize(type);
  const Drawing = drawings[type];
  const summary = getSummary(equipment, t);
  // The state in words, so that it never relies on the colour alone.
  const label = [
    host.name,
    t(getTypeLabel(type)),
    t(conditionLabels[condition]),
    summary
  ]
    .filter(Boolean)
    .join(', ');

  const className =
    'flex flex-col gap-1 rounded-md p-1.5 text-text-primary no-underline focus-visible:outline-2 focus-visible:outline-primary-main focus-visible:outline-solid';
  const content = (
    <>
      <Drawing equipment={equipment} />
      <span className="flex min-w-0 items-center gap-1.5">
        <span
          aria-hidden
          className="size-2 shrink-0 rounded-full"
          style={{ backgroundColor: conditionColors[condition] }}
        />
        <Typography className="min-w-0 truncate font-medium" variant="body2">
          {host.name}
        </Typography>
        {size === 'wide' && summary && (
          <Typography
            className="ml-auto min-w-0 truncate text-text-secondary"
            variant="caption"
          >
            {summary}
          </Typography>
        )}
      </span>
      {size !== 'wide' && summary && (
        <Typography className="truncate text-text-secondary" variant="caption">
          {summary}
        </Typography>
      )}
    </>
  );

  return (
    <li
      className={`min-w-0 ${maxWidths[size]}`}
      data-condition={condition}
      data-type={type}
    >
      <Tooltip
        followCursor={false}
        label={<EquipmentDetails equipment={equipment} hasLink={hasLink} />}
        position="top"
        slotProps={{
          tooltip: {
            className:
              'max-w-none rounded-md border border-divider border-solid bg-background-paper p-0 text-text-primary shadow-lg'
          }
        }}
      >
        {hasLink ? (
          <Link
            aria-label={label}
            className={`${className} hover:bg-action-hover`}
            rel="noopener noreferrer"
            target="_blank"
            to={getHostUrl(host)}
          >
            {content}
          </Link>
        ) : (
          <div aria-label={label} className={className} role="img">
            {content}
          </div>
        )}
      </Tooltip>
    </li>
  );
};

export default EquipmentCard;
