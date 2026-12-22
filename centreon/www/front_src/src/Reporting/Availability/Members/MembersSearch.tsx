import { SearchField, useDebounce } from '@centreon/ui';

import { type ChangeEvent, type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { useMembersState } from '../hooks/useMembersState';
import { labelSearchByName } from '../translatedLabels';

// Long enough to apply a word typed once rather than each of its letters.
const debounceMs = 500;

// Filters the members by name, once typing pauses, back to the first page.
const MembersSearch = ({ endpoint }: { endpoint: string }): ReactElement => {
  const { t } = useTranslation();
  const { change: changeState, state } = useMembersState(endpoint);
  const [draft, setDraft] = useState<string | null>(null);

  const apply = useDebounce({
    functionToDebounce: (value: string): void => {
      changeState({ page: 1, search: value });
      setDraft(null);
    },
    wait: debounceMs
  });

  const change = (event: ChangeEvent<HTMLInputElement>): void => {
    setDraft(event.target.value);
    apply(event.target.value);
  };

  return (
    <div className="flex justify-center px-2">
      <div className="w-full min-w-40 max-w-120">
        <SearchField
          ariaLabel={t(labelSearchByName)}
          dataTestId={labelSearchByName}
          fullWidth
          onChange={change}
          placeholder={t(labelSearchByName)}
          value={draft ?? state.search}
        />
      </div>
    </div>
  );
};

export default MembersSearch;
