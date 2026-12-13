import { Button } from '@centreon/ui/components';

import { useFormikContext } from 'formik';
import { type PrimitiveAtom, useSetAtom, type WritableAtom } from 'jotai';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';

interface Props {
  atoms: {
    closeModalAtom: WritableAtom<null, [], void>;
    // Whether the form holds something a close would lose.
    isDirtyAtom: PrimitiveAtom<boolean>;
    isDiscardConfirmationOpenAtom: PrimitiveAtom<boolean>;
  };
  labels: { cancel: string; submit: string };
  // Whether the form must change before it is sent: not one that opens
  // filled in.
  requiresChange?: boolean;
  testIds: { cancel: string; submit: string };
}

// The footer of an add form in a modal: Cancel, which asks before losing what
// was typed, then the filled primary action.
const FormButtons = ({
  atoms,
  labels,
  requiresChange = true,
  testIds
}: Props): JSX.Element => {
  const { t } = useTranslation();
  const closeModal = useSetAtom(atoms.closeModalAtom);
  const setIsFormDirty = useSetAtom(atoms.isDirtyAtom);
  const setIsDiscardConfirmationOpen = useSetAtom(
    atoms.isDiscardConfirmationOpenAtom
  );

  const { dirty, isSubmitting, isValid, submitForm } = useFormikContext();

  // Mirrors Formik's dirty flag into an atom: the modal also closes from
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
      <Button data-testid={testIds.cancel} onClick={cancel} variant="secondary">
        {t(labels.cancel)}
      </Button>
      <Button
        data-testid={testIds.submit}
        disabled={(requiresChange && !dirty) || !isValid || isSubmitting}
        onClick={submitForm}
      >
        {t(labels.submit)}
      </Button>
    </div>
  );
};

export default FormButtons;
