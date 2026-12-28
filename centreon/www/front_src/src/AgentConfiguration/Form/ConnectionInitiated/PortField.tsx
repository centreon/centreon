import { NumberField } from '@centreon/ui';

import { useField } from 'formik';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelPort } from '../../translatedLabels';

interface Props {
  fieldName: string;
}

const PortField = ({ fieldName }: Props): ReactElement => {
  const { t } = useTranslation();

  const [{ value }, { error, touched }, { setTouched, setValue }] = useField<
    number | string | null | undefined
  >(fieldName);

  const change = (port: number): void => {
    setTouched(true, false);
    setValue(port);
  };

  return (
    <NumberField
      dataTestId={labelPort}
      error={touched ? error : undefined}
      fullWidth
      label={t(labelPort)}
      onChange={change}
      required
      textFieldSlotsAndSlotProps={{
        slotProps: {
          htmlInput: { 'data-testid': 'portInput', max: 65535, min: 1 }
        }
      }}
      // Cleared, the field answers 0: shown empty, so what is typed next is not
      // added to it.
      value={value ? String(value) : ''}
    />
  );
};

export default PortField;
