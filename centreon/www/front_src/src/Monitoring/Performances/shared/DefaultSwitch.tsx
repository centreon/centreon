import { FormControlLabel, Switch, Typography } from '@mui/material';

import type { InputPropsWithoutGroup } from '@centreon/ui';

import {
  type FormikHelpers,
  type FormikValues,
  useFormikContext
} from 'formik';
import type { ChangeEvent, JSX } from 'react';
import { useTranslation } from 'react-i18next';

interface Props extends InputPropsWithoutGroup {
  // What the default is for, then what to do to change it once it is.
  labelHelper: string;
  labelLocked: string;
  onCheck?: (
    setFieldValue: FormikHelpers<FormikValues>['setFieldValue']
  ) => void;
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
  onCheck
}: Props): JSX.Element => {
  const { t } = useTranslation();

  const { values, setFieldValue } = useFormikContext<FormikValues>();

  const isLocked = !!values.wasDefault;
  const disabled = isLocked || (getDisabled?.(values) ?? false);

  const change = (event: ChangeEvent<HTMLInputElement>): void => {
    setFieldValue(fieldName, event.target.checked);

    if (event.target.checked) {
      onCheck?.(setFieldValue);
    }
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
