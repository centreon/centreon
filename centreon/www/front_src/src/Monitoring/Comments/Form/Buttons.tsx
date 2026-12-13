import { Button } from '@centreon/ui/components';

import { useFormikContext } from 'formik';
import { useSetAtom } from 'jotai';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';

import {
  closeAddModalAtom,
  isCommentFormDirtyAtom,
  isDiscardConfirmationOpenAtom
} from '../atoms';
import type { CommentFormValues } from '../models';
import { labelAdd, labelCancel } from '../translatedLabels';

const Buttons = (): JSX.Element => {
  const { t } = useTranslation();
  const closeModal = useSetAtom(closeAddModalAtom);
  const setIsFormDirty = useSetAtom(isCommentFormDirtyAtom);
  const setIsDiscardConfirmationOpen = useSetAtom(
    isDiscardConfirmationOpenAtom
  );

  const { dirty, isSubmitting, isValid, submitForm } =
    useFormikContext<CommentFormValues>();

  // Mirrors Formik's dirty flag into an atom: AddCommentModal also closes from
  // outside the form (Escape, backdrop) and must know whether to confirm.
  useEffect(() => {
    setIsFormDirty(dirty);

    return () => setIsFormDirty(false);
  }, [dirty, setIsFormDirty]);

  const cancel = (): void => {
    if (dirty) {
      setIsDiscardConfirmationOpen(true);

      return;
    }

    closeModal();
  };

  return (
    <div className="flex justify-end gap-6 pt-5">
      <Button data-testid="cancel-comment" onClick={cancel} variant="secondary">
        {t(labelCancel)}
      </Button>
      <Button
        data-testid="submit-comment"
        disabled={!dirty || !isValid || isSubmitting}
        onClick={submitForm}
      >
        {t(labelAdd)}
      </Button>
    </div>
  );
};

export default Buttons;
