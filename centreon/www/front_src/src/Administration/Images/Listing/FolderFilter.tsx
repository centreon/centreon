import { type SelectEntry, SingleAutocompleteField } from '@centreon/ui';

import { useAtom, useSetAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { filtersAtom, pageAtom } from '../atoms';
import type { Folder } from '../models';
import { labelAllFolders, labelFolder } from '../translatedLabels';

const allFoldersId = 'all';

interface Props {
  folders: Array<Folder>;
}

const FolderFilter = ({ folders }: Props): ReactElement => {
  const { t } = useTranslation();
  const [filters, setFilters] = useAtom(filtersAtom);
  const setPage = useSetAtom(pageAtom);

  const allFolders = { id: allFoldersId, name: t(labelAllFolders) };
  const options: Array<SelectEntry> = [
    allFolders,
    ...folders.map(({ id, name }) => ({ id, name }))
  ];
  const value = options.find(({ id }) => id === filters.folderId) ?? allFolders;

  const change = (_event: unknown, option: SelectEntry | null): void => {
    setFilters((current) => ({
      ...current,
      folderId:
        option === null || option.id === allFoldersId ? null : Number(option.id)
    }));
    setPage(1);
  };

  return (
    <div className="w-56">
      <SingleAutocompleteField
        fullWidth
        label={t(labelFolder)}
        onChange={
          change as Parameters<typeof SingleAutocompleteField>[0]['onChange']
        }
        options={options}
        value={value}
      />
    </div>
  );
};

export default FolderFilter;
