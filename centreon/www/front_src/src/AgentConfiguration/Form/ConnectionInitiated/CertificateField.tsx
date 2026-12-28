import { TextField } from '@centreon/ui';

import { useField } from 'formik';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

interface Props {
  fieldName: string;
  label: string;
}

// A file path the API stores as is, or `null` when the field is left empty.
const CertificateField = ({ fieldName, label }: Props): ReactElement => {
  const { t } = useTranslation();

  const [{ value }, { error, touched }, { setTouched, setValue }] = useField<
    string | null
  >(fieldName);

  return (
    <TextField
      dataTestId={label}
      error={touched ? error : undefined}
      fullWidth
      label={t(label)}
      onChange={({ target }) => {
        setTouched(true, false);
        setValue(target.value);
      }}
      textFieldSlotsAndSlotProps={{
        slotProps: { htmlInput: { 'aria-label': t(label) } }
      }}
      value={value ?? ''}
    />
  );
};

export default CertificateField;
