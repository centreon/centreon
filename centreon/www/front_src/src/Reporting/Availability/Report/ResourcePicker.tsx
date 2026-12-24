import {
  type SelectEntry,
  SingleConnectedAutocompleteField
} from '@centreon/ui';

import { type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { pickerOptionsDecoder } from '../api/decoders';
import { availabilityBaseEndpoint } from '../api/endpoints';
import type { NamedResource } from '../models';

interface Props {
  disabled?: boolean;
  getEndpoint: (parameters: { page: number }) => string;
  // the resource of the URL
  id: number | null;
  label: string;
  pick: (resource: NamedResource | null) => void;
  queryKey: string;
  // the resource as the API names it, once loaded
  resource?: NamedResource | null;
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
  id,
  label,
  pick,
  queryKey,
  resource = null
}: Props): ReactElement => {
  const { t } = useTranslation();
  const [picked, setPicked] = useState<NamedResource | null>(null);
  // kept while another report of the resource loads, or when it fails
  const [named, setNamed] = useState(resource);
  if (resource !== null && resource.id !== named?.id) {
    setNamed(resource);
  }

  const change = (_: unknown, option: unknown): void => {
    const pickedResource = toResource(option);
    setPicked(pickedResource);
    pick(pickedResource);
  };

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
        onChange={change}
        queryKey={queryKey}
        value={[named, picked].find((known) => known?.id === id) ?? null}
      />
    </div>
  );
};

export default ResourcePicker;
