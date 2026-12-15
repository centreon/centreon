import AutoAwesomeIcon from '@mui/icons-material/AutoAwesome';
import { Button } from '@mui/material';

import { IconButton } from '@centreon/ui';

import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { Resource } from '../../models';
import { AiResult } from '../models';
import { labelExplain } from '../translatedLabels';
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
  const { isConfigured } = useAiAvailability();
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
          onClick={openAnalysis}
          size="large"
          title={t(labelExplain)}
        >
          <AutoAwesomeIcon />
        </IconButton>
      ) : (
        <Button
          aria-label={t(labelExplain)}
          color="primary"
          data-testid={labelExplain}
          onClick={openAnalysis}
          size="small"
          startIcon={<AutoAwesomeIcon />}
          variant="contained"
        >
          {t(labelExplain)}
        </Button>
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
