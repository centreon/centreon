import { Typography } from '@mui/material';

import { Checkbox, TextField } from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import { useAtom, useSetAtom } from 'jotai';
import { equals } from 'ramda';
import { useTranslation } from 'react-i18next';

import { filtersAtom, filtersVersionAtom, pageAtom } from '../atoms';
import type { Filters as FiltersModel, ResourceType } from '../models';
import {
  labelAuthor,
  labelClearFilters,
  labelComment,
  labelFilters,
  labelHost,
  labelHosts,
  labelPersistentOnly,
  labelResourceType,
  labelService,
  labelServices
} from '../translatedLabels';
import { defaultFilters } from '../utils';
import { useDebouncedFilter } from './useDebouncedFilter';

type TextFilter = 'hostName' | 'serviceName' | 'author' | 'text';

interface TextFilterFieldProps {
  field: TextFilter;
  label: string;
}

const TextFilterField = ({
  field,
  label
}: TextFilterFieldProps): JSX.Element => {
  const { t } = useTranslation();
  const { onChange, value } = useDebouncedFilter(field);

  return (
    <TextField
      dataTestId={label}
      fullWidth
      label={t(label)}
      onChange={onChange}
      value={value}
    />
  );
};

const textFilters: Array<TextFilterFieldProps> = [
  { field: 'hostName', label: labelHost },
  { field: 'serviceName', label: labelService },
  { field: 'author', label: labelAuthor },
  { field: 'text', label: labelComment }
];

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

  const typeOptions: Array<{ label: string; value: ResourceType }> = [
    { label: t(labelHosts), value: 'host' },
    { label: t(labelServices), value: 'service' }
  ];

  return (
    <section aria-label={t(labelFilters)} className="flex flex-col gap-3 p-4">
      {textFilters.map(({ field, label }) => (
        <TextFilterField
          field={field}
          key={`${field}-${filtersVersion}`}
          label={label}
        />
      ))}
      <fieldset>
        <Typography component="legend" variant="body2">
          {t(labelResourceType)}
        </Typography>
        <div className="flex gap-4">
          {typeOptions.map(({ label, value }) => (
            <Checkbox
              checked={filters.types.includes(value)}
              id={`comments-filter-type-${value}`}
              key={value}
              label={label}
              onChange={() =>
                change({
                  types: filters.types.includes(value)
                    ? filters.types.filter((type) => type !== value)
                    : [...filters.types, value]
                })
              }
            />
          ))}
        </div>
      </fieldset>
      <Checkbox
        checked={filters.persistentOnly}
        id="comments-filter-persistent"
        label={t(labelPersistentOnly)}
        onChange={() => change({ persistentOnly: !filters.persistentOnly })}
      />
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
