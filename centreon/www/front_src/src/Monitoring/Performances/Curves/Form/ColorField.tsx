import { InputAdornment } from '@mui/material';

import { type InputPropsWithoutGroup, TextField } from '@centreon/ui';

import { type FormikValues, useFormikContext } from 'formik';
import type { ChangeEvent, ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelPickColor } from '../translatedLabels';
import { isHexColor } from '../utils';

interface SwatchProps {
  color?: string;
  disabled: boolean;
  label: string;
  onPick: (event: ChangeEvent<HTMLInputElement>) => void;
}

// Kept mounted across renders: the browser closes its picker when the input
// it opened from goes away.
const Swatch = ({
  color,
  disabled,
  label,
  onPick
}: SwatchProps): ReactElement => (
  <InputAdornment position="start">
    <label
      className={`relative block size-5 shrink-0 overflow-hidden rounded-sm border border-divider ${disabled ? '' : 'cursor-pointer'}`}
      style={{ backgroundColor: color }}
      title={label}
    >
      <input
        aria-label={label}
        className="absolute inset-0 cursor-[inherit] opacity-0"
        disabled={disabled}
        onChange={onPick}
        type="color"
        value={(color ?? '#000000').toLowerCase()}
      />
    </label>
  </InputAdornment>
);

type Props = InputPropsWithoutGroup & {
  // The field whose colour applies while this one is empty.
  fallbackFieldName?: string;
};

// A hexadecimal colour, typed or picked from the browser's colour picker
// behind the swatch.
const ColorField = ({
  dataTestId,
  fallbackFieldName,
  fieldName,
  getDisabled,
  getRequired,
  label,
  required,
  text
}: Props): ReactElement => {
  const { t } = useTranslation();

  const { values, errors, touched, handleBlur, setFieldValue } =
    useFormikContext<FormikValues>();

  const value = (values[fieldName] as string) ?? '';
  const fallback = fallbackFieldName ? values[fallbackFieldName] : undefined;
  const swatchColor = isHexColor(value)
    ? value
    : isHexColor(fallback)
      ? fallback
      : undefined;

  const disabled = getDisabled?.(values) ?? false;
  const error = touched[fieldName] ? (errors[fieldName] as string) : undefined;

  const change = (event: ChangeEvent<HTMLInputElement>): void => {
    setFieldValue(fieldName, event.target.value);
  };

  // The picker answers in lower case; the curves are stored in upper case.
  const pick = (event: ChangeEvent<HTMLInputElement>): void => {
    setFieldValue(fieldName, event.target.value.toUpperCase(), true);
  };

  return (
    <TextField
      dataTestId={dataTestId}
      disabled={disabled}
      error={error}
      fullWidth
      label={t(label)}
      onBlur={handleBlur(fieldName)}
      onChange={change}
      placeholder={text?.placeholder}
      required={required || getRequired?.(values)}
      textFieldSlotsAndSlotProps={{
        slotProps: {
          htmlInput: {
            'aria-label': t(label),
            className: 'font-mono',
            maxLength: 7,
            spellCheck: false
          },
          input: {
            startAdornment: (
              <Swatch
                color={swatchColor}
                disabled={disabled}
                label={t(labelPickColor, { label: t(label) })}
                onPick={pick}
              />
            )
          }
        }
      }}
      value={value}
    />
  );
};

export default ColorField;
