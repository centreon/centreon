import {
  type InputPropsWithoutGroup,
  SelectField,
  TextField
} from '@centreon/ui';

import { useFormikContext } from 'formik';
import { useTranslation } from 'react-i18next';

import type { DowntimeFormValues, DurationUnit } from '../models';
import {
  labelDays,
  labelHours,
  labelMinutes,
  labelSeconds,
  labelUnit
} from '../translatedLabels';
import { toDurationValue } from '../utils';

const unitLabels: Array<[DurationUnit, string]> = [
  ['seconds', labelSeconds],
  ['minutes', labelMinutes],
  ['hours', labelHours],
  ['days', labelDays]
];

// How long a flexible downtime lasts once started: a whole number of a unit.
// Shown for a flexible downtime only, which requires it.
const DurationField = ({ label }: InputPropsWithoutGroup): JSX.Element => {
  const { t } = useTranslation();
  const { errors, setFieldTouched, setFieldValue, touched, values } =
    useFormikContext<DowntimeFormValues>();

  const { unit, value } = values.duration;
  // Checked on the value, or on the duration as a whole against the window.
  const durationErrors = errors.duration as
    | string
    | { value?: string }
    | undefined;
  // Changing the dates or the kind can make the duration too long: shown
  // then too, not only once the duration itself is typed.
  const isTouched =
    touched.duration || touched.startTime || touched.endTime || touched.kind;
  const error = isTouched
    ? typeof durationErrors === 'string'
      ? durationErrors
      : durationErrors?.value
    : undefined;

  const change = (duration: DowntimeFormValues['duration']): void => {
    setFieldTouched('duration', true, false);
    setFieldValue('duration', duration);
  };

  return (
    <div className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-start gap-3">
      <TextField
        dataTestId={label}
        error={error}
        fullWidth
        label={t(label)}
        onChange={(event) =>
          change({ unit, value: toDurationValue(event.target.value) })
        }
        required
        textFieldSlotsAndSlotProps={{
          slotProps: { htmlInput: { 'aria-label': t(label), min: 1 } }
        }}
        type="number"
        value={String(value)}
      />
      <SelectField
        ariaLabel={t(labelUnit)}
        dataTestId={labelUnit}
        fullWidth
        label={t(labelUnit)}
        onChange={(event) =>
          change({ unit: event.target.value as DurationUnit, value })
        }
        options={unitLabels.map(([id, unitLabel]) => ({
          id,
          name: t(unitLabel)
        }))}
        selectedOptionId={unit}
      />
    </div>
  );
};

export default DurationField;
