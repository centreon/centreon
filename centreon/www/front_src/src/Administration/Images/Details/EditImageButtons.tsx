import { Button } from '@centreon/ui/components';

import { useFormikContext } from 'formik';
import { useStore } from 'jotai';
import { type ReactElement, useEffect } from 'react';
import { useTranslation } from 'react-i18next';

import { isImageFormDirtyAtom } from '../atoms';
import { labelSave } from '../translatedLabels';

// The Save button of the image form.
const EditImageButtons = (): ReactElement => {
  const { t } = useTranslation();
  const store = useStore();
  const { dirty, isSubmitting, isValid, submitForm } = useFormikContext();

  // Mirrors Formik's dirty flag into the store, which the form does not
  // otherwise reach: the panel also closes from outside the form (Escape,
  // close button) and must know whether to confirm.
  useEffect(() => {
    store.set(isImageFormDirtyAtom, dirty);

    return () => store.set(isImageFormDirtyAtom, false);
  }, [dirty, store]);

  return (
    <div className="flex justify-end pt-2">
      <Button
        disabled={!dirty || !isValid || isSubmitting}
        onClick={submitForm}
        size="small"
      >
        {t(labelSave)}
      </Button>
    </div>
  );
};

export default EditImageButtons;
