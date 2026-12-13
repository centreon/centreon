import { FormControlLabel, Radio, RadioGroup, Typography } from '@mui/material';

import { Checkbox } from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import { useAtom, useSetAtom } from 'jotai';
import { equals } from 'ramda';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import type { TextFilterKey } from '../../shared/hooks/useDebouncedFilter';
import TextFilterField from '../../shared/Listing/TextFilterField';
import type { ResourceType } from '../../shared/models';
import {
  labelAuthor,
  labelClearFilters,
  labelComment,
  labelFilters,
  labelHost,
  labelHosts,
  labelResourceType,
  labelService,
  labelServices
} from '../../shared/translatedLabels';
import {
  filterAtoms,
  filtersAtom,
  filtersVersionAtom,
  pageAtom
} from '../atoms';
import type {
  DowntimeStatus,
  Filters as FiltersModel,
  RecurrenceFilter
} from '../models';
import {
  labelAll,
  labelOneOffOnly,
  labelRecurrence,
  labelRecurrentOnly,
  labelStatus
} from '../translatedLabels';
import { allStatuses, defaultFilters } from '../utils';
import { statusLabels } from './StatusChip';

const textFilters: Array<{
  field: Exclude<TextFilterKey<FiltersModel>, 'search'>;
  label: string;
}> = [
  { field: 'hostName', label: labelHost },
  { field: 'serviceName', label: labelService },
  { field: 'author', label: labelAuthor },
  { field: 'comment', label: labelComment }
];

interface FieldsetProps {
  children: ReactNode;
  legend: string;
}

const Fieldset = ({ children, legend }: FieldsetProps): JSX.Element => {
  const { t } = useTranslation();

  return (
    <fieldset>
      <Typography component="legend" variant="body2">
        {t(legend)}
      </Typography>
      <div className="flex flex-wrap gap-x-4">{children}</div>
    </fieldset>
  );
};

// Adds the value to the list, or takes it out of it, keeping the order of all.
const toggle = <Value,>(
  values: Array<Value>,
  value: Value,
  order: Array<Value>
): Array<Value> =>
  values.includes(value)
    ? values.filter((current) => current !== value)
    : order.filter((current) => current === value || values.includes(current));

const resourceTypes: Array<ResourceType> = ['host', 'service'];

const Filters = (): JSX.Element => {
  const { t } = useTranslation();
  const [filters, setFilters] = useAtom(filtersAtom);
  const [filtersVersion, setFiltersVersion] = useAtom(filtersVersionAtom);
  const setPage = useSetAtom(pageAtom);

  const change = (partial: Partial<FiltersModel>): void => {
    setFilters({ ...filters, ...partial });
    setPage(1);
  };

  const clear = (): void => {
    change({ ...defaultFilters, search: filters.search });
    setFiltersVersion(filtersVersion + 1);
  };

  const typeLabels: Record<ResourceType, string> = {
    host: labelHosts,
    service: labelServices
  };

  const recurrenceOptions: Array<{ label: string; value: RecurrenceFilter }> = [
    { label: labelAll, value: 'all' },
    { label: labelOneOffOnly, value: 'oneOff' },
    { label: labelRecurrentOnly, value: 'recurrent' }
  ];

  return (
    <section aria-label={t(labelFilters)} className="flex flex-col gap-3 p-4">
      {textFilters.map(({ field, label }) => (
        <TextFilterField<FiltersModel>
          atoms={filterAtoms}
          field={field}
          key={`${field}-${filtersVersion}`}
          label={label}
        />
      ))}
      <Fieldset legend={labelStatus}>
        {allStatuses.map((status: DowntimeStatus) => (
          <Checkbox
            checked={filters.statuses.includes(status)}
            id={`downtimes-filter-status-${status}`}
            key={status}
            label={t(statusLabels[status])}
            onChange={() =>
              change({
                statuses: toggle(filters.statuses, status, allStatuses)
              })
            }
          />
        ))}
      </Fieldset>
      <Fieldset legend={labelResourceType}>
        {resourceTypes.map((type) => (
          <Checkbox
            checked={filters.types.includes(type)}
            id={`downtimes-filter-type-${type}`}
            key={type}
            label={t(typeLabels[type])}
            onChange={() =>
              change({ types: toggle(filters.types, type, resourceTypes) })
            }
          />
        ))}
      </Fieldset>
      <fieldset>
        <Typography
          component="legend"
          id="downtimes-filter-recurrence"
          variant="body2"
        >
          {t(labelRecurrence)}
        </Typography>
        <RadioGroup
          aria-labelledby="downtimes-filter-recurrence"
          onChange={(_, value) =>
            change({ recurrence: value as RecurrenceFilter })
          }
          row
          value={filters.recurrence}
        >
          {recurrenceOptions.map(({ label, value }) => (
            <FormControlLabel
              control={<Radio size="small" />}
              key={value}
              label={<Typography variant="body2">{t(label)}</Typography>}
              value={value}
            />
          ))}
        </RadioGroup>
      </fieldset>
      <div className="mt-1 flex justify-end">
        <Button
          disabled={equals({ ...filters, search: '' }, defaultFilters)}
          onClick={clear}
          size="small"
          variant="secondary"
        >
          {t(labelClearFilters)}
        </Button>
      </div>
    </section>
  );
};

export default Filters;
