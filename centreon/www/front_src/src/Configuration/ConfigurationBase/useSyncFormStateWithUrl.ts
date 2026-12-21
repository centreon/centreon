import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import { equals } from 'ramda';
import { useEffect, useRef } from 'react';
import { useSearchParams } from 'react-router';

import {
  formStateAtom,
  formStateOnDiscardAtom,
  isCloseConfirmationDialogOpenAtom,
  isFormDirtyAtom
} from './atoms';
import { FormState } from './models';

interface Props {
  hasFormAccess: boolean;
}

// The query string that describes a form, so the URL can be put back on it.
export const toSearchParams = ({
  id,
  mode
}: FormState): Record<string, string> => {
  if (equals(mode, 'edit')) {
    return { id: String(id), mode };
  }

  return equals(mode, 'add') ? { mode } : {};
};

// Deep links (`?mode=`, `?id=`) are handled here rather than in the form: the
// panel is mounted only while open, so it cannot react to the URL opening it.
const useSyncFormStateWithUrl = ({ hasFormAccess }: Props): void => {
  const [searchParams, setSearchParams] = useSearchParams();

  const [formState, setFormState] = useAtom(formStateAtom);
  const isFormDirty = useAtomValue(isFormDirtyAtom);
  const setFormStateOnDiscard = useSetAtom(formStateOnDiscardAtom);
  const setIsCloseConfirmationDialogOpen = useSetAtom(
    isCloseConfirmationDialogOpenAtom
  );

  // Read at call time, never depended on: waking on the state this effect
  // writes races react-router, which publishes the URL a commit later.
  const formStateRef = useRef(formState);
  formStateRef.current = formState;
  const isFormDirtyRef = useRef(isFormDirty);
  isFormDirtyRef.current = isFormDirty;

  useEffect(() => {
    const mode = searchParams.get('mode');
    const id = searchParams.get('id');

    if (!mode || !hasFormAccess) {
      return;
    }

    const urlId = id ? Number(id) : null;

    const currentFormState = formStateRef.current;

    const describesTheOpenForm =
      currentFormState.isOpen &&
      equals(currentFormState.mode, mode) &&
      equals(currentFormState.id, urlId);

    if (describesTheOpenForm) {
      return;
    }

    const urlFormState: FormState = {
      id: urlId,
      isOpen: true,
      mode: mode as 'add' | 'edit',
      resource: null
    };

    // Back or Forward to another record asks before dropping unsaved edits,
    // as a row click does. The URL goes back to the open form until the
    // operator discards them; discarding then opens the record it named.
    if (currentFormState.isOpen && isFormDirtyRef.current) {
      setFormStateOnDiscard(urlFormState);
      setIsCloseConfirmationDialogOpen(true);
      setSearchParams(toSearchParams(currentFormState), { replace: true });

      return;
    }

    setFormState(urlFormState);
  }, [
    searchParams,
    setFormState,
    hasFormAccess,
    setFormStateOnDiscard,
    setIsCloseConfirmationDialogOpen,
    setSearchParams
  ]);
};

export default useSyncFormStateWithUrl;
