import { FormControlLabel, Switch, Typography } from '@mui/material';

import type { InputPropsWithoutGroup } from '@centreon/ui';

import { type FormikValues, useFormikContext } from 'formik';
import { type ChangeEvent, type ReactElement, useRef } from 'react';
import { useTranslation } from 'react-i18next';

import {
  labelDefaultCurveHelper,
  labelDefaultCurveLocked
} from '../translatedLabels';

// The curve every metric no other curve matches gets. There is always one, so
// the current default stays so until another curve takes over.
const DefaultCurveSwitch = ({
  dataTestId,
  fieldName,
  getDisabled,
  label
}: InputPropsWithoutGroup): ReactElement => {
  const { t } = useTranslation();

  const { values, setFieldValue } = useFormikContext<FormikValues>();

  // The legend typed before the switch was turned on, given back when it is
  // turned off again.
  const typedLegendRef = useRef('');

  const isLocked = !!values.wasDefault;
  const disabled = isLocked || (getDisabled?.(values) ?? false);

  const change = (event: ChangeEvent<HTMLInputElement>): void => {
    setFieldValue(fieldName, event.target.checked);

    // The default curve has no legend: the metric name is shown.
    if (event.target.checked) {
      typedLegendRef.current = (values.legend as string) ?? '';
      setFieldValue('legend', '');

      return;
    }

    setFieldValue('legend', typedLegendRef.current);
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
            {t(isLocked ? labelDefaultCurveLocked : labelDefaultCurveHelper)}
          </Typography>
        </span>
      }
    />
  );
};

export default DefaultCurveSwitch;
