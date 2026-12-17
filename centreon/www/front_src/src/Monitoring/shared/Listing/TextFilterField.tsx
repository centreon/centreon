import { TextField } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import {
  type FilterAtoms,
  type TextFilterKey,
  useDebouncedFilter
} from '../hooks/useDebouncedFilter';

interface Props<Filters> {
  atoms: FilterAtoms<Filters>;
  field: TextFilterKey<Filters>;
  label: string;
}

// A text filter of the panel, applied once typing pauses.
const TextFilterField = <Filters,>({
  atoms,
  field,
  label
}: Props<Filters>): JSX.Element => {
  const { t } = useTranslation();
  const { onChange, value } = useDebouncedFilter(atoms, field);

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

export default TextFilterField;
