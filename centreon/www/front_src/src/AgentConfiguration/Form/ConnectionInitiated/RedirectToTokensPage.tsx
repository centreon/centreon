import AddIcon from '@mui/icons-material/Add';
import { Button } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { labelCreateNewCMAToken } from '../../translatedLabels';

const tokensPageUrl = '/administration/authentication-token?mode=edit&type=cma';

const RedirectToTokensPage = (): ReactElement => {
  const { t } = useTranslation();

  return (
    <Button
      className="mt-1 normal-case"
      component={Link}
      size="small"
      startIcon={<AddIcon />}
      target="_blank"
      to={tokensPageUrl}
    >
      {t(labelCreateNewCMAToken)}
    </Button>
  );
};

export default RedirectToTokensPage;
