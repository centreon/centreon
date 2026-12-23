import { Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelFiltersHelper } from '../translatedLabels';

const FiltersHint = (): ReactElement => {
  const { t } = useTranslation();

  return (
    <Typography color="textSecondary" variant="body2">
      {t(labelFiltersHelper)}
    </Typography>
  );
};

export default FiltersHint;
