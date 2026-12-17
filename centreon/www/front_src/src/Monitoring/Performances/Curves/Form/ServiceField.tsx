import {
  type InputPropsWithoutGroup,
  type SearchParameter,
  type SelectEntry,
  SingleConnectedAutocompleteField
} from '@centreon/ui';

import { type FormikValues, useFormikContext } from 'formik';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { performancesBaseEndpoint } from '../../shared/endpoints';
import { serviceOptionsDecoder } from '../api/decoders';
import { getCurveServicesEndpoint } from '../api/endpoints';
import type { ServiceOption } from '../models';
import { labelServiceScopeHelper } from '../translatedLabels';

// The autocomplete puts the typed text in a `$lk` condition, wrapped in `%`,
// next to a `$ni` one excluding the selected value.
const getSearchedText = (search?: SearchParameter): string =>
  (
    search?.conditions
      ?.map((condition) => condition?.values?.$lk)
      .find((text): text is string => typeof text === 'string') ?? ''
  ).slice(1, -1);

const getEndpoint = ({
  page,
  search
}: {
  page: number;
  search?: SearchParameter;
}): string =>
  getCurveServicesEndpoint({ page, search: getSearchedText(search) });

const isOptionEqualToValue = (
  option: SelectEntry,
  value: SelectEntry
): boolean => option.id === value.id;

// The one service a curve applies to, among the services the user may see.
const ServiceField = ({
  dataTestId,
  fieldName,
  getDisabled,
  label,
  required
}: InputPropsWithoutGroup): ReactElement => {
  const { t } = useTranslation();

  const { values, errors, touched, setFieldTouched, setFieldValue } =
    useFormikContext<FormikValues>();

  const value = (values[fieldName] as ServiceOption | null) ?? null;
  const disabled = getDisabled?.(values) ?? false;
  const error = touched[fieldName] ? (errors[fieldName] as string) : undefined;

  const change = (_: unknown, option: unknown): void => {
    setFieldTouched(fieldName, true, false);
    setFieldValue(fieldName, (option as ServiceOption | null) ?? null);
  };

  return (
    <SingleConnectedAutocompleteField
      baseEndpoint={performancesBaseEndpoint}
      dataTestId={dataTestId}
      decoder={serviceOptionsDecoder}
      disableClearable={false}
      disabled={disabled}
      error={error}
      field="name"
      getEndpoint={getEndpoint}
      helperText={t(labelServiceScopeHelper)}
      isOptionEqualToValue={isOptionEqualToValue}
      label={t(label)}
      onBlur={() => setFieldTouched(fieldName, true)}
      onChange={change}
      queryKey="curve-form-services"
      required={required}
      value={value}
    />
  );
};

export default ServiceField;
