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

// Whether the query string already names this form.
export const isFormInUrl = (
  searchParams: URLSearchParams,
  formState: FormState
): boolean =>
  equals(
    {
      id: searchParams.get('id') ?? undefined,
      mode: searchParams.get('mode') ?? undefined
    },
    { id: undefined, mode: undefined, ...toSearchParams(formState) }
  );

// Deep links (`?mode=`, `?id=`) are handled here rather than in the form: the
// panel is mounted only while open, so it cannot react to the URL opening it.
const useSyncFormStateWithUrl = ({ hasFormAccess }: Props): void => {
  const [searchParams] = useSearchParams();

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
    // as a row click does. The history entry it landed on is left alone:
    // discarding opens that record, cancelling pushes the open form back on
    // top of it (see `CloseModal`), so Back can still reach it.
    if (currentFormState.isOpen && isFormDirtyRef.current) {
      setFormStateOnDiscard(urlFormState);
      setIsCloseConfirmationDialogOpen(true);

      return;
    }

    setFormState(urlFormState);
  }, [
    searchParams,
    setFormState,
    hasFormAccess,
    setFormStateOnDiscard,
    setIsCloseConfirmationDialogOpen
  ]);
};

export default useSyncFormStateWithUrl;
