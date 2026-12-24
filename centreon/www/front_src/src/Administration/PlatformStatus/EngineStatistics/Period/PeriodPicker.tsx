import { Button, ButtonGroup } from '@mui/material';

import { SimpleCustomTimePeriod } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelPeriod } from '../translatedLabels';
import { presets } from './presets';
import type { usePeriod } from './usePeriod';

type Props = Pick<
  ReturnType<typeof usePeriod>,
  'changeDate' | 'dates' | 'preset' | 'selectPreset'
>;

// A period up to now in one click, or any other from its dates.
const PeriodPicker = ({
  changeDate,
  dates,
  preset: selectedPreset,
  selectPreset
}: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <div className="flex flex-wrap items-center gap-4">
      <ButtonGroup aria-label={t(labelPeriod)} size="small">
        {presets.map((preset) => (
          <Button
            aria-pressed={preset === selectedPreset}
            key={preset.label}
            onClick={() => selectPreset(preset)}
            variant={preset === selectedPreset ? 'contained' : 'outlined'}
          >
            {t(preset.label)}
          </Button>
        ))}
      </ButtonGroup>
      <SimpleCustomTimePeriod
        changeDate={changeDate}
        endDate={dates.end}
        startDate={dates.start}
      />
    </div>
  );
};

export default PeriodPicker;
