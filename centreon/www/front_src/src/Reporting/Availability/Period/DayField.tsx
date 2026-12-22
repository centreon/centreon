import { TextField } from '@centreon/ui';

import { type ChangeEvent, type ReactElement, useState } from 'react';

import { isDay } from './period';

// a year being typed goes through 0002, 0020 and 0202
const oldestDay = '2000-01-01';

interface Props {
  change: (day: string) => void;
  dataTestId: string;
  label: string;
  max: string;
  min?: string;
  value: string;
}

// A bound of a custom period. What is typed shows as is, and applies once it
// is a day within the bounds; otherwise the field goes back to the day applied
// when it is left.
const DayField = ({
  change,
  dataTestId,
  label,
  max,
  min = oldestDay,
  value
}: Props): ReactElement => {
  const [typed, setTyped] = useState<string | null>(null);

  const type = (event: ChangeEvent<HTMLInputElement>): void => {
    const day = event.target.value;
    setTyped(day);
    if (isDay(day) && day >= min && day <= max) {
      change(day);
    }
  };

  return (
    <TextField
      ariaLabel={label}
      dataTestId={dataTestId}
      label={label}
      onBlur={() => setTyped(null)}
      onChange={type}
      size="small"
      textFieldSlotsAndSlotProps={{ slotProps: { htmlInput: { max, min } } }}
      type="date"
      value={typed ?? value}
    />
  );
};

export default DayField;
