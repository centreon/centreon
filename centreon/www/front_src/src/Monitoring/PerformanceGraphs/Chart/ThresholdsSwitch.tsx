import { FormControlLabel } from '@mui/material';

import { Switch } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelShowThresholds } from '../translatedLabels';

interface Props {
  checked: boolean;
  onChange: (checked: boolean) => void;
}

/** Shows or hides the threshold lines of the charts it sits above. */
const ThresholdsSwitch = ({ checked, onChange }: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <FormControlLabel
      className="m-0 shrink-0 gap-1"
      control={
        <Switch
          checked={checked}
          onChange={(_event, isChecked): void => onChange(isChecked)}
          size="small"
        />
      }
      label={t(labelShowThresholds)}
      slotProps={{ typography: { variant: 'body2' } }}
    />
  );
};

export default ThresholdsSwitch;
