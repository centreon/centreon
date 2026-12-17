import { Button } from '@centreon/ui/components';

import { useFormikContext } from 'formik';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelCancel } from '../translatedLabels';

interface Props {
  onCancel: () => void;
  submitLabel: string;
}

// The footer of a form in a modal: Cancel, then the filled primary action,
// which waits for a valid change.
const FormFooter = ({ onCancel, submitLabel }: Props): ReactElement => {
  const { t } = useTranslation();
  const { dirty, isSubmitting, isValid, submitForm } = useFormikContext();

  return (
    <div className="flex justify-end gap-6 pt-5">
      <Button onClick={onCancel} variant="secondary">
        {t(labelCancel)}
      </Button>
      <Button
        disabled={!dirty || !isValid || isSubmitting}
        onClick={submitForm}
      >
        {t(submitLabel)}
      </Button>
    </div>
  );
};

export default FormFooter;
