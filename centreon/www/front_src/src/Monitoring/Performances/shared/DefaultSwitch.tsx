import { FormControlLabel, Switch, Typography } from '@mui/material';

import type { InputPropsWithoutGroup } from '@centreon/ui';

import { type FormikValues, useFormikContext } from 'formik';
import { type ChangeEvent, type ReactElement, useRef } from 'react';
import { useTranslation } from 'react-i18next';

interface Props extends InputPropsWithoutGroup {
  // What the default is for, then what to do to change it once it is.
  labelHelper: string;
  labelLocked: string;
  // A field the default does without: emptied while the switch is on, and
  // given back as typed when it is turned off again.
  clearedField?: string;
}

// There is always one default, so the current one stays so until another
// takes over: `wasDefault` tells the form opened it.
const DefaultSwitch = ({
  dataTestId,
  fieldName,
  getDisabled,
  label,
  labelHelper,
  labelLocked,
  clearedField
}: Props): ReactElement => {
  const { t } = useTranslation();

  const { values, setFieldValue } = useFormikContext<FormikValues>();

  const typedValueRef = useRef('');

  const isLocked = !!values.wasDefault;
  const disabled = isLocked || (getDisabled?.(values) ?? false);

  const change = (event: ChangeEvent<HTMLInputElement>): void => {
    setFieldValue(fieldName, event.target.checked);

    if (!clearedField) {
      return;
    }

    if (event.target.checked) {
      typedValueRef.current = (values[clearedField] as string) ?? '';
      setFieldValue(clearedField, '');

      return;
    }

    setFieldValue(clearedField, typedValueRef.current);
  };

  return (
    <FormControlLabel
      className="items-start"
      control={
        <Switch
          checked={!!values[fieldName]}
          data-testid={dataTestId}
          disabled={disabled}
          onChange={change}
          slotProps={{ input: { 'aria-label': t(label) } }}
        />
      }
      label={
        <span className="flex flex-col pt-2">
          <span>{t(label)}</span>
          <Typography color="textSecondary" variant="caption">
            {t(isLocked ? labelLocked : labelHelper)}
          </Typography>
        </span>
      }
    />
  );
};

export default DefaultSwitch;
