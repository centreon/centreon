import SaveIcon from '@mui/icons-material/SaveAlt';
import { Button } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { availabilityBaseEndpoint, withPeriod } from '../api/endpoints';
import type { PeriodQuery } from '../models';
import { labelExportCsv } from '../translatedLabels';

interface Props {
  endpoint: string;
  period: PeriodQuery;
}

// Downloads the report as the legacy pages exported it, as a CSV file.
const ExportButton = ({ endpoint, period }: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <Button
      download
      href={`${availabilityBaseEndpoint}${withPeriod({ endpoint: `${endpoint}/export`, period })}`}
      size="small"
      startIcon={<SaveIcon />}
      variant="outlined"
    >
      {t(labelExportCsv)}
    </Button>
  );
};

export default ExportButton;
