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

import { menuPagesDecoder } from '../../api/decoders';
import { menuAccessesBaseEndpoint, pagesEndpoint } from '../../api/endpoints';
import type { FormValues, MenuNode } from '../../models';
import {
  labelHiddenPages,
  labelNoPageFound,
  labelPagesHelper,
  labelPagesNotLoaded,
  labelSearchPage
} from '../../translatedLabels';
import MenuNodeItem, { type ChangeProps } from './MenuNodeItem';
import { buildTree, filterTree, setRight } from './menuTree';

const PageRightsInput = ({
  getDisabled
}: InputPropsWithoutGroup): ReactElement => {
  const { t } = useTranslation();
  const { setFieldValue, values } = useFormikContext<FormValues>();
  const [search, setSearch] = useState('');

  const { data, error, isLoading } = useFetchQuery({
    baseEndpoint: menuAccessesBaseEndpoint,
    decoder: menuPagesDecoder,
    getEndpoint: () => pagesEndpoint,
    getQueryKey: () => ['menu-access-pages'],
    queryOptions: { suspense: false }
  });

  const tree = useMemo(() => buildTree(data?.result ?? []), [data]);
  const nodes = useMemo(
    () => filterTree({ getName: ({ name }) => t(name), nodes: tree, search }),
    [search, t, tree]
  );

  // A search hides pages, but a change on a menu still applies to all of them.
  const findNode = (
    searchedId: number,
    from: Array<MenuNode>
  ): MenuNode | undefined => {
    for (const node of from) {
      const found =
        node.id === searchedId ? node : findNode(searchedId, node.children);

      if (found) {
        return found;
      }
    }

    return undefined;
  };

  const shownIds = new Set(data?.result.map(({ id }) => String(id)));
  const hiddenCount = Object.keys(values.pages).filter(
    (id) => !shownIds.has(id)
  ).length;

  const change = ({ ancestors, node, right }: ChangeProps): void => {
    setFieldValue(
      'pages',
      setRight({
        ancestors,
        node: findNode(node.id, tree) ?? node,
        right,
        rights: values.pages
      })
    );
  };

  if (isLoading) {
    return <LoadingSkeleton height={240} variant="rectangular" />;
  }

  if (error) {
    return <Typography color="error">{t(labelPagesNotLoaded)}</Typography>;
  }

  return (
    <div className="flex flex-col gap-2">
      <Typography color="textSecondary" variant="body2">
        {t(labelPagesHelper)}
      </Typography>
      {hiddenCount > 0 && (
        <Typography color="textSecondary" variant="body2">
          {t(labelHiddenPages, { number: hiddenCount })}
        </Typography>
      )}
      <SearchField
        dataTestId="menu-access-form-search-page"
        fullWidth
        onChange={({ target }) => setSearch(target.value)}
        placeholder={t(labelSearchPage) as string}
        value={search}
      />
      {nodes.length === 0 ? (
        <Typography variant="body2">{t(labelNoPageFound)}</Typography>
      ) : (
        <ul className="m-0 list-none p-0">
          {nodes.map((node) => (
            <MenuNodeItem
              disabled={getDisabled?.(values) ?? false}
              isSearching={!!search.trim()}
              key={node.id}
              node={node}
              onChange={change}
              rights={values.pages}
            />
          ))}
        </ul>
      )}
    </div>
  );
};

export default PageRightsInput;
