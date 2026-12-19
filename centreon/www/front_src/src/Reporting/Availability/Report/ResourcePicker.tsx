import {
  type SelectEntry,
  SingleConnectedAutocompleteField
} from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { pickerOptionsDecoder } from '../api/decoders';
import { availabilityBaseEndpoint } from '../api/endpoints';
import type { NamedResource } from '../models';

interface Props {
  disabled?: boolean;
  getEndpoint: (parameters: { page: number }) => string;
  label: string;
  pick: (resource: NamedResource | null) => void;
  queryKey: string;
  // the resource reported on, once its report named it
  value: NamedResource | null;
}

const toResource = (value: unknown): NamedResource | null => {
  if (typeof value !== 'object' || value === null || Array.isArray(value)) {
    return null;
  }
  const { id, name } = value as { id?: unknown; name?: unknown };

  return typeof id === 'number' && typeof name === 'string'
    ? { id, name }
    : null;
};

// Picks the resource to report on, among those the user may see, by name.
const ResourcePicker = ({
  disabled = false,
  getEndpoint,
  label,
  pick,
  queryKey,
  value
}: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <div className="w-72">
      <SingleConnectedAutocompleteField
        baseEndpoint={availabilityBaseEndpoint}
        dataTestId={label}
        decoder={pickerOptionsDecoder}
        disabled={disabled}
        field="name"
        getEndpoint={getEndpoint}
        isOptionEqualToValue={(option: SelectEntry, selected: SelectEntry) =>
          option.id === selected.id
        }
        label={t(label)}
        onChange={(_, resource) => pick(toResource(resource))}
        queryKey={queryKey}
        value={value}
      />
    </div>
  );
};

export default ResourcePicker;
