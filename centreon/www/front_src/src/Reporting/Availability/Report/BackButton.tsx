import ArrowBackIcon from '@mui/icons-material/ArrowBack';
import { Button } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { useReportPath } from '../hooks/useReportPath';
import type { ReportType } from '../models';
import { backLabels } from '../reportTypes';

// Leads one level up, over the same period: from a service to its host, from a
// host to the group it was opened from.
const BackButton = ({ type }: { type: ReportType }): ReactElement | null => {
  const { t } = useTranslation();
  const { parent } = useReportPath(type);

  if (parent === null) {
    return null;
  }

  return (
    <Button
      className="self-start"
      component={Link}
      size="small"
      startIcon={<ArrowBackIcon />}
      to={parent.link}
    >
      {t(backLabels[parent.type])}
    </Button>
  );
};

export default BackButton;
