import DoneIcon from '@mui/icons-material/Done';
import InfoOutlinedIcon from '@mui/icons-material/InfoOutlined';

import { Tooltip } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

interface Props {
  hasError?: boolean;
  isEnabled: boolean;
  label: string;
  tooltipLabel: string;
}

const ConnectionTab = ({
  hasError = false,
  isEnabled,
  label,
  tooltipLabel
}: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <div className="flex items-center gap-2">
      {isEnabled && (
        <DoneIcon
          className="rounded-full bg-chip-success p-0.5 text-lg text-white"
          data-testid={`${label} selected`}
        />
      )}
      <div className={hasError ? 'text-error-main' : undefined}>{t(label)}</div>
      <Tooltip label={t(tooltipLabel)}>
        <InfoOutlinedIcon className="text-xl" color="primary" />
      </Tooltip>
    </div>
  );
};

export default ConnectionTab;
