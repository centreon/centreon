import { MenuItem, TextField } from '@mui/material';

import type { InputPropsWithoutGroup } from '@centreon/ui';

import { useFormikContext } from 'formik';
import { path } from 'ramda';
import { JSX } from 'react';
import { useTranslation } from 'react-i18next';

import { ReasoningMode } from '../models';
import {
  labelReasoningMinimal,
  labelReasoningModelDefault
} from '../translatedLabels';

const options = [
  { label: labelReasoningMinimal, value: ReasoningMode.Minimal },
  { label: labelReasoningModelDefault, value: ReasoningMode.ModelDefault }
];

// The reasoning setting of a model, under its model field.
const ReasoningField = ({
  fieldName,
  getDisabled,
  label
}: InputPropsWithoutGroup): JSX.Element => {
  const { t } = useTranslation();
  const { values, setFieldValue } = useFormikContext<Record<string, unknown>>();

  const value =
    (path([fieldName], values) as ReasoningMode | null | undefined) ??
    ReasoningMode.Minimal;

  return (
    <TextField
      disabled={getDisabled?.(values) ?? false}
      fullWidth
      label={t(label)}
      onChange={(event) => setFieldValue(fieldName, event.target.value)}
      select
      size="small"
      value={value}
    >
      {options.map((option) => (
        <MenuItem key={option.value} value={option.value}>
          {t(option.label)}
        </MenuItem>
      ))}
    </TextField>
  );
};

export default ReasoningField;
