import {
  type SelectEntry,
  SingleConnectedAutocompleteField
} from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { pollersDecoder } from '../api/decoders';
import {
  getPollersEndpoint,
  platformStatusBaseEndpoint
} from '../api/endpoints';
import type { Poller } from '../models';
import { labelPoller } from '../translatedLabels';

interface Props {
  endpoint: string;
  select: (poller: Poller) => void;
  value: Pick<Poller, 'id' | 'name'> | null;
}

// Picks the poller to show the status of, among those the user may see.
const PollerPicker = ({ endpoint, select, value }: Props): ReactElement => {
  const { t } = useTranslation();

  const change = (_: unknown, option: unknown): void => {
    if (option) {
      select(option as Poller);
    }
  };

  return (
    <div className="w-72">
      <SingleConnectedAutocompleteField
        baseEndpoint={platformStatusBaseEndpoint}
        dataTestId={labelPoller}
        decoder={pollersDecoder}
        disableClearable
        field="name"
        getEndpoint={getPollersEndpoint(endpoint)}
        isOptionEqualToValue={(option: SelectEntry, selected: SelectEntry) =>
          option.id === selected.id
        }
        label={t(labelPoller)}
        onChange={change}
        queryKey={`platform-status-pollers-${endpoint}`}
        value={value}
      />
    </div>
  );
};

export default PollerPicker;
