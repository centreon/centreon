import { useFormikContext } from 'formik';
import { type PrimitiveAtom, useSetAtom } from 'jotai';
import { useEffect } from 'react';

import type { FormActions } from './FormPanel';

interface Props {
  atoms: {
    formActionsAtom: PrimitiveAtom<FormActions | null>;
    // Whether the form holds something a close would lose.
    isDirtyAtom: PrimitiveAtom<boolean>;
  };
  // Whether the form must change before it is sent: not one that opens
  // filled in.
  requiresChange?: boolean;
}

// Renders nothing: hands the panel header, outside the Formik context, what it
// needs to send the form and to know whether a close loses what was typed.
const PublishedActions = ({ atoms, requiresChange = true }: Props): null => {
  const setIsFormDirty = useSetAtom(atoms.isDirtyAtom);
  const setFormActions = useSetAtom(atoms.formActionsAtom);

  const { dirty, isSubmitting, isValid, submitForm } = useFormikContext();

  useEffect(() => {
    setIsFormDirty(dirty);
  }, [dirty, setIsFormDirty]);

  useEffect(() => {
    setFormActions({
      canSubmit: (!requiresChange || dirty) && isValid && !isSubmitting,
      submit: () => {
        submitForm();
      }
    });
  }, [
    dirty,
    isValid,
    isSubmitting,
    requiresChange,
    submitForm,
    setFormActions
  ]);

  useEffect(
    () => () => {
      setIsFormDirty(false);
      setFormActions(null);
    },
    [setIsFormDirty, setFormActions]
  );

  return null;
};

export default PublishedActions;
