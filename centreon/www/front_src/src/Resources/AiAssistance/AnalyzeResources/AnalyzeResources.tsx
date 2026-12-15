import AutoAwesomeIcon from '@mui/icons-material/AutoAwesome';
import { Button, Tooltip } from '@mui/material';

import { IconButton } from '@centreon/ui';

import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { Resource } from '../../models';
import { AiResult } from '../models';
import { labelAiBudgetExhausted, labelExplain } from '../translatedLabels';
import useAiAvailability from '../useAiAvailability';
import { useLatestRequest } from '../useLatestRequest';
import AnalysisDialog from './AnalysisDialog';
import useAnalyzeOrExplain from './useAnalyzeOrExplain';

interface Props {
  displayCondensed?: boolean;
  resources: Array<Resource>;
}

const AnalyzeResources = ({
  resources,
  displayCondensed = false
}: Props): JSX.Element | null => {
  const { t } = useTranslation();

  const [isDialogOpen, setIsDialogOpen] = useState(false);
  const [result, setResult] = useState<AiResult | null>(null);
  const [explainedResource, setExplainedResource] = useState<Resource | null>(
    null
  );

  const analyzeOrExplain = useAnalyzeOrExplain();
  const { isConfigured, isBudgetExhausted } = useAiAvailability();
  const startRequest = useLatestRequest();

  if (!isConfigured) {
    return null;
  }

  const openAnalysis = (): void => {
    const isLatest = startRequest();

    setResult(null);
    setExplainedResource(resources[0]);
    setIsDialogOpen(true);

    analyzeOrExplain(resources).then((analysisResult) => {
      if (!isLatest()) {
        return;
      }

      if (analysisResult === null) {
        setIsDialogOpen(false);

        return;
      }

      setResult(analysisResult);
    });
  };

  return (
    <>
      {displayCondensed ? (
        <IconButton
          ariaLabel={t(labelExplain)}
          data-testid={labelExplain}
          disabled={isBudgetExhausted}
          onClick={openAnalysis}
          size="large"
          title={t(isBudgetExhausted ? labelAiBudgetExhausted : labelExplain)}
        >
          <AutoAwesomeIcon />
        </IconButton>
      ) : (
        <Tooltip title={isBudgetExhausted ? t(labelAiBudgetExhausted) : ''}>
          <span>
            <Button
              aria-label={t(labelExplain)}
              color="primary"
              data-testid={labelExplain}
              disabled={isBudgetExhausted}
              onClick={openAnalysis}
              size="small"
              startIcon={<AutoAwesomeIcon />}
              variant="contained"
            >
              {t(labelExplain)}
            </Button>
          </span>
        </Tooltip>
      )}
      <AnalysisDialog
        explainedResource={explainedResource}
        onClose={() => setIsDialogOpen(false)}
        open={isDialogOpen}
        result={result}
      />
    </>
  );
};

export default AnalyzeResources;
