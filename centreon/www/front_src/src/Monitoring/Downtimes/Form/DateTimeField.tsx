import { DateTimePickerInput, type InputPropsWithoutGroup } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import type { Dayjs } from 'dayjs';
import { useFormikContext } from 'formik';
import { useAtomValue } from 'jotai';
import { useTranslation } from 'react-i18next';

import type { DowntimeFormValues } from '../models';
import { resolveWallTime } from '../utils';

type DateField = 'startTime' | 'endTime';

// A date and time picked in the user's time zone, as the other monitoring
// pages pick them. The time picked is read as a wall-clock time and resolved
// in that zone, so that one the clocks skip lands after the change, and the
// field then shows the time sent.
const DateTimeField = ({
  dataTestId,
  fieldName,
  label,
  required
}: InputPropsWithoutGroup): JSX.Element => {
  const { t } = useTranslation();
  const { timezone } = useAtomValue(userAtom);
  const { errors, setFieldTouched, setFieldValue, touched, values } =
    useFormikContext<DowntimeFormValues>();

  const field = fieldName as DateField;
  const error = touched[field]
    ? (errors[field] as string | undefined)
    : undefined;

  return (
    <DateTimePickerInput
      // Replaced by onChange, which receives the time as picked rather than
      // as an instant.
      changeDate={() => undefined}
      date={values[field]}
      label={t(label)}
      onChange={(value: Dayjs | null) => {
        setFieldTouched(field, true, false);
        setFieldValue(
          field,
          value?.isValid()
            ? resolveWallTime(
                {
                  day: value.date(),
                  hour: value.hour(),
                  minute: value.minute(),
                  month: value.month(),
                  year: value.year()
                },
                timezone
              )
            : new Date(Number.NaN)
        );
      }}
      property={field}
      slotProps={{
        textField: {
          error: !!error,
          fullWidth: true,
          helperText: error,
          inputProps: { 'data-testid': dataTestId },
          required,
          size: 'small'
        }
      }}
    />
  );
};

export default DateTimeField;
