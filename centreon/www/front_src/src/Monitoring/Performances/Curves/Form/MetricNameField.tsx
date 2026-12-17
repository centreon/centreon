import {
  type InputPropsWithoutGroup,
  type SelectEntry,
  SingleAutocompleteField,
  useDebounce,
  useFetchQuery
} from '@centreon/ui';

import { type FormikValues, useFormikContext } from 'formik';
import { type ReactElement, type SyntheticEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { performancesBaseEndpoint } from '../../shared/endpoints';
import { metricNamesDecoder } from '../api/decoders';
import { getMetricNamesEndpoint } from '../api/endpoints';
import { labelMetricNameHelper } from '../translatedLabels';
import { hasForbiddenCharacters, isReadableByTheGraphs } from './metricPattern';
import { metricNameMaxLength } from './useValidationSchema';

const getOptionLabel = (option: SelectEntry | string): string =>
  typeof option === 'string' ? option : option.name;

// Only the names a curve can be saved with: the storage holds any.
const canStyle = (name: string): boolean =>
  name.trim() === name &&
  name.length <= metricNameMaxLength &&
  !hasForbiddenCharacters(name) &&
  isReadableByTheGraphs(name);

// The value is the text typed, not an option.
const isOptionEqualToValue = (
  option: SelectEntry | string,
  value: SelectEntry | string
): boolean => getOptionLabel(option) === getOptionLabel(value);

// Free text, with the metric names the storage knows as suggestions: a curve
// may target a metric not collected yet, or many through a wildcard.
const MetricNameField = ({
  dataTestId,
  fieldName,
  getDisabled,
  label,
  required
}: InputPropsWithoutGroup): ReactElement => {
  const { t } = useTranslation();

  const { values, errors, touched, setFieldTouched, setFieldValue } =
    useFormikContext<FormikValues>();

  const [isOpen, setIsOpen] = useState(false);
  const [search, setSearch] = useState('');

  const value = (values[fieldName] as string) ?? '';
  const disabled = getDisabled?.(values) ?? false;
  const error = touched[fieldName] ? (errors[fieldName] as string) : undefined;

  const { data, isFetching } = useFetchQuery({
    baseEndpoint: performancesBaseEndpoint,
    decoder: metricNamesDecoder,
    getEndpoint: () => getMetricNamesEndpoint({ search }),
    getQueryKey: () => ['curve-metric-names', search],
    queryOptions: { enabled: isOpen && !disabled, suspense: false }
  });

  const searchDebounced = useDebounce({
    functionToDebounce: (text: string): void => setSearch(text),
    wait: 300
  });

  const options = (data?.result ?? [])
    .filter(canStyle)
    .map((name) => ({ id: name, name }));

  const changeText = (
    _: SyntheticEvent,
    text: string,
    reason: string
  ): void => {
    // Closing the list resets the text to the value: nothing to do.
    if (reason === 'reset' && text === value) {
      return;
    }

    setFieldValue(fieldName, text);
    searchDebounced(text);
  };

  return (
    <SingleAutocompleteField
      dataTestId={dataTestId}
      disabled={disabled}
      error={error}
      filterOptions={(entries) => entries}
      freeSolo
      getOptionLabel={getOptionLabel}
      helperText={t(labelMetricNameHelper)}
      inputValue={value}
      isOptionEqualToValue={isOptionEqualToValue}
      label={t(label)}
      loading={isFetching}
      onBlur={() => setFieldTouched(fieldName, true)}
      onClose={() => setIsOpen(false)}
      onInputChange={changeText}
      onOpen={() => setIsOpen(true)}
      options={options}
      placeholder=""
      required={required}
      textFieldSlotsAndSlotProps={{
        slotProps: { htmlInput: { spellCheck: false } }
      }}
      value={value}
    />
  );
};

export default MetricNameField;
