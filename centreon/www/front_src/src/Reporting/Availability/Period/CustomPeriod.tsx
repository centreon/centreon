import { TextField } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import type { ChangeEvent, ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelFrom, labelTo } from '../translatedLabels';
import { isDay } from './period';
import { getYesterday } from './yesterday';

interface Props {
  change: (period: { end: string; start: string }) => void;
  end: string;
  start: string;
}

// The first and the last day of a custom period, both included: the browser
// offers its own calendar, and a day after the other bound is refused.
const CustomPeriod = ({ change, end, start }: Props): ReactElement => {
  const { t } = useTranslation();
  const { timezone } = useAtomValue(userAtom);
  const yesterday = getYesterday(timezone);

  const changeStart = (event: ChangeEvent<HTMLInputElement>): void => {
    const { value } = event.target;
    if (isDay(value) && value <= end) {
      change({ end, start: value });
    }
  };

  const changeEnd = (event: ChangeEvent<HTMLInputElement>): void => {
    const { value } = event.target;
    if (isDay(value) && value >= start && value <= yesterday) {
      change({ end: value, start });
    }
  };

  return (
    <div className="flex items-end gap-2">
      <TextField
        ariaLabel={t(labelFrom)}
        dataTestId={labelFrom}
        label={t(labelFrom)}
        onChange={changeStart}
        size="small"
        textFieldSlotsAndSlotProps={{ slotProps: { htmlInput: { max: end } } }}
        type="date"
        value={start}
      />
      <TextField
        ariaLabel={t(labelTo)}
        dataTestId={labelTo}
        label={t(labelTo)}
        onChange={changeEnd}
        size="small"
        textFieldSlotsAndSlotProps={{
          slotProps: { htmlInput: { max: yesterday, min: start } }
        }}
        type="date"
        value={end}
      />
    </div>
  );
};

export default CustomPeriod;
