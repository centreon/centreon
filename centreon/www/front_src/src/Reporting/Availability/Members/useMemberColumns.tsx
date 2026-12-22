import {
  type Column,
  ColumnType,
  type ComponentColumnProps
} from '@centreon/ui';

import { T } from 'ramda';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type {
  AvailabilityStatus,
  MemberAvailability,
  ResourceType
} from '../models';
import { statusLabels } from '../statusLabels';
import {
  labelAlerts,
  labelAvailability,
  labelHost,
  labelService
} from '../translatedLabels';
import AvailabilityCell from './AvailabilityCell';
import MemberNameCell from './MemberNameCell';
import StatusShareCell from './StatusShareCell';

const statusesOf: Record<ResourceType, Array<AvailabilityStatus>> = {
  host: ['up', 'down', 'unreachable', 'downtime', 'undetermined'],
  service: ['ok', 'warning', 'critical', 'unknown', 'downtime', 'undetermined']
};

interface Props {
  getLink: (member: MemberAvailability) => string | null;
  // the host of each service, for the services of a group
  withHost: boolean;
  type: ResourceType;
}

// The members of a report: their name, linking to their own report, their
// availability, the share of each status, and their alerts. The API sorts them
// on any column.
export const useMemberColumns = ({
  getLink,
  type,
  withHost
}: Props): Array<Column> => {
  const { t } = useTranslation();

  const NameCell = (props: ComponentColumnProps): ReactElement => (
    <MemberNameCell {...props} getLink={getLink} />
  );

  const hostColumns: Array<Column> = withHost
    ? [
        {
          getFormattedString: (row) =>
            (row as unknown as MemberAvailability).host?.name ?? '',
          id: 'host',
          label: t(labelHost),
          sortable: true,
          sortField: 'host.name',
          type: ColumnType.string
        }
      ]
    : [];

  return [
    ...hostColumns,
    {
      Component: NameCell,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'name',
      label: t(type === 'host' ? labelHost : labelService),
      sortable: true,
      sortField: 'name',
      type: ColumnType.component
    },
    {
      Component: AvailabilityCell,
      getRenderComponentOnRowUpdateCondition: T,
      id: 'availability',
      label: t(labelAvailability),
      sortable: true,
      sortField: 'availability',
      type: ColumnType.component,
      width: 'minmax(180px, 1fr)'
    },
    ...statusesOf[type].map((status) => ({
      Component: (props: ComponentColumnProps): ReactElement => (
        <StatusShareCell {...props} status={status} />
      ),
      getRenderComponentOnRowUpdateCondition: T,
      id: status,
      label: t(statusLabels[status]),
      sortable: true,
      sortField: status,
      type: ColumnType.component
    })),
    {
      getFormattedString: (row) =>
        String((row as unknown as MemberAvailability).totalAlerts),
      id: 'total_alerts',
      label: t(labelAlerts),
      sortable: true,
      sortField: 'total_alerts',
      type: ColumnType.string
    }
  ];
};
