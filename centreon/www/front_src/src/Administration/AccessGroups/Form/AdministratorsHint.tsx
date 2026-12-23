import { Typography } from '@mui/material';

import { useFormikContext } from 'formik';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { FormValues } from '../models';
import { labelAdministratorsHelper } from '../translatedLabels';

// Existing links to administrators are kept: this tells they have no effect.
const AdministratorsHint = (): ReactElement | null => {
  const { t } = useTranslation();
  const { values } = useFormikContext<FormValues>();

  if (!values.contacts?.some(({ isAdministrator }) => isAdministrator)) {
    return null;
  }

  return (
    <Typography color="textSecondary" variant="body2">
      {t(labelAdministratorsHelper)}
    </Typography>
  );
};

export default AdministratorsHint;
