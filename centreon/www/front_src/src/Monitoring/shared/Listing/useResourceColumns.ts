import { type Column, ColumnType } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import type { MonitoredResource } from '../models';
import {
  labelBusinessActivity,
  labelHost,
  labelMetaService,
  labelService
} from '../translatedLabels';
import { getResourceKind } from '../utils';
import { emptyCellValue } from './emptyCellValue';

// The listing hands its rows back untyped: they are the items it was given.
const toResource = (row: object): MonitoredResource =>
  row as unknown as MonitoredResource;

// The host and service columns, sorted on `host_name` and `service_name`. A
// meta service or a business activity reads as such in the host column, its
// technical host being meaningless to users; a host item has no service.
export const useResourceColumns = (): Array<Column> => {
  const { t } = useTranslation();

  const getHost = (resource: MonitoredResource): string => {
    switch (getResourceKind(resource)) {
      case 'metaService':
        return t(labelMetaService);
      case 'businessActivity':
        return t(labelBusinessActivity);
      default:
        return resource.host.name;
    }
  };

  return [
    {
      getFormattedString: (row) => getHost(toResource(row)),
      id: 'host',
      label: t(labelHost),
      sortable: true,
      sortField: 'host_name',
      type: ColumnType.string
    },
    {
      getFormattedString: (row) =>
        toResource(row).service?.name ?? emptyCellValue,
      id: 'service',
      label: t(labelService),
      sortable: true,
      sortField: 'service_name',
      type: ColumnType.string
    }
  ];
};
