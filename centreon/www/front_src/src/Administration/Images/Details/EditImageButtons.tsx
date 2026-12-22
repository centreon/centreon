import { Button } from '@centreon/ui/components';

import { useFormikContext } from 'formik';
import { useStore } from 'jotai';
import { type ReactElement, useEffect } from 'react';
import { useTranslation } from 'react-i18next';

import { isImageFormDirtyAtom } from '../atoms';
import { labelSave } from '../translatedLabels';
import DeleteImageButton from './DeleteImageButton';

// The footer of the image form: Delete and Save, on one line.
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
    <div className="flex items-center justify-between gap-3 border-t border-divider pt-4">
      <DeleteImageButton />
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
