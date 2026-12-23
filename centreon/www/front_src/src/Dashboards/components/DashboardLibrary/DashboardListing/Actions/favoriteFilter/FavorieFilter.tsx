// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import FavoriteIcon from '@mui/icons-material/Favorite';
import FavoriteBorderIcon from '@mui/icons-material/FavoriteBorder';

import { IconButton } from '@centreon/ui';

import { useAtom } from 'jotai';
import { memo } from 'react';
import { useTranslation } from 'react-i18next';

import { labelFavoriteFilter } from '../../../../../translatedLabels';
import { onlyFavoriteDashboardsAtom } from './atoms';

const FavoriteFilter = () => {
  const { t } = useTranslation();
  const [checked, setChecked] = useAtom(onlyFavoriteDashboardsAtom);

  const toggle = (): void => setChecked((current) => !current);

  return (
    <IconButton
      aria-pressed={checked}
      ariaLabel={t(labelFavoriteFilter)}
      className={`border ${checked ? 'border-success-main' : 'border-divider'}`}
      onClick={toggle}
      title={t(labelFavoriteFilter)}
    >
      {checked ? (
        <FavoriteIcon className="text-success-main" fontSize="small" />
      ) : (
        <FavoriteBorderIcon fontSize="small" />
      )}
    </IconButton>
  );
};

export default memo(FavoriteFilter);
