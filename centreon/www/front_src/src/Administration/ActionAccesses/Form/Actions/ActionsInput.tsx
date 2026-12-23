import { Typography } from '@mui/material';

import {
  type InputPropsWithoutGroup,
  LoadingSkeleton,
  SearchField,
  useFetchQuery
} from '@centreon/ui';

import { useFormikContext } from 'formik';
import { type ReactElement, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { accessActionsDecoder } from '../../api/decoders';
import {
  actionAccessesBaseEndpoint,
  actionsEndpoint
} from '../../api/endpoints';
import type { FormValues } from '../../models';
import {
  labelActionsNotLoaded,
  labelNoActionFound,
  labelSearchAction
} from '../../translatedLabels';
import ActionGroupItem from './ActionGroupItem';
import { getActionGroups, toggleActions } from './actionGroups';

const ActionsInput = ({
  getDisabled
}: InputPropsWithoutGroup): ReactElement => {
  const { t } = useTranslation();
  const { setFieldValue, values } = useFormikContext<FormValues>();
  const [search, setSearch] = useState('');

  const { data, error, isLoading } = useFetchQuery({
    baseEndpoint: actionAccessesBaseEndpoint,
    decoder: accessActionsDecoder,
    getEndpoint: () => actionsEndpoint,
    getQueryKey: () => ['action-access-actions'],
    queryOptions: { suspense: false }
  });

  const groups = useMemo(
    () => getActionGroups({ actions: data?.result ?? [], search, t }),
    [data, search, t]
  );

  const change = (actions: Array<string>, isAllowed: boolean): void => {
    setFieldValue(
      'actions',
      toggleActions({ actions, isAllowed, selected: values.actions })
    );
  };

  if (isLoading) {
    return <LoadingSkeleton height={240} variant="rectangular" />;
  }

  if (error) {
    return <Typography color="error">{t(labelActionsNotLoaded)}</Typography>;
  }

  return (
    <div className="flex flex-col gap-2">
      <SearchField
        dataTestId="action-access-form-search-action"
        fullWidth
        onChange={({ target }) => setSearch(target.value)}
        onKeyDown={(event) => {
          // It filters what is shown: it must not submit the form.
          if (event.key === 'Enter') {
            event.preventDefault();
          }
        }}
        placeholder={t(labelSearchAction) as string}
        value={search}
      />
      {groups.length === 0 ? (
        <Typography variant="body2">{t(labelNoActionFound)}</Typography>
      ) : (
        <ul className="m-0 list-none p-0">
          {groups.map((group) => (
            <ActionGroupItem
              disabled={getDisabled?.(values) ?? false}
              group={group}
              isSearching={!!search.trim()}
              key={group.category}
              onChange={change}
              selected={values.actions}
            />
          ))}
        </ul>
      )}
    </div>
  );
};

export default ActionsInput;
