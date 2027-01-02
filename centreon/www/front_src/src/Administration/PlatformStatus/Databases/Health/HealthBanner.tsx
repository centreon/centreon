import { Alert, AlertTitle, Link } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { Link as RouterLink } from 'react-router';

import { useIsPageAllowed } from '../../../../Configuration/useIsPageAllowed';
import { getProblems, type ProblemKind } from '../health';
import type { PartitionedTable } from '../models';
import {
  labelAllCleaned,
  labelCleaningLate,
  labelCleaningLateHelp,
  labelLate,
  labelLateHelp,
  labelNeverCleaned,
  labelNeverCleanedHelp,
  labelNotPartitioned,
  labelNotPartitionedHelp,
  labelOpenRetentionSettings,
  labelStopped,
  labelStoppedHelp
} from '../translatedLabels';

const retentionSettingsPage = '50118';
const partitioningLog = '/var/log/centreon/centreon-partitioning.log';

const problems: Record<
  ProblemKind,
  { code?: string; help: string; label: string }
> = {
  cleaning_late: {
    code: '/var/log/centreon/centreon-purge.log',
    help: labelCleaningLateHelp,
    label: labelCleaningLate
  },
  late: { code: partitioningLog, help: labelLateHelp, label: labelLate },
  never_cleaned: { help: labelNeverCleanedHelp, label: labelNeverCleaned },
  not_partitioned: {
    code: 'php /usr/share/centreon/bin/centreon-partitioning.php -m <table>',
    help: labelNotPartitionedHelp,
    label: labelNotPartitioned
  },
  stopped: {
    code: partitioningLog,
    help: labelStoppedHelp,
    label: labelStopped
  }
};

// Whether the tables are split and cleaned as they are set to be: if not, what
// to look at.
const HealthBanner = ({
  tables
}: {
  tables: Array<PartitionedTable>;
}): ReactElement => {
  const { t } = useTranslation();
  const canOpenSettings = useIsPageAllowed(retentionSettingsPage);
  const found = getProblems(tables);

  if (found.length === 0) {
    return (
      <Alert role="status" severity="success" variant="outlined">
        {t(labelAllCleaned)}
      </Alert>
    );
  }

  return (
    <div className="flex flex-col gap-2">
      {found.map(({ kind, severity, tableNames }) => {
        const { code, help, label } = problems[kind];

        return (
          <Alert key={kind} severity={severity} variant="outlined">
            <AlertTitle>{t(label)}</AlertTitle>
            <div className="flex flex-col items-start gap-2">
              <ul className="m-0 flex list-none flex-wrap gap-2 p-0">
                {tableNames.map((name) => (
                  <li
                    className="rounded bg-background-panel px-2 py-0.5 font-mono text-sm text-text-primary"
                    key={name}
                  >
                    {name}
                  </li>
                ))}
              </ul>
              <span>{t(help)}</span>
              {code && <code className="break-all text-sm">{code}</code>}
              {kind === 'never_cleaned' && canOpenSettings && (
                <Link
                  component={RouterLink}
                  to={`/main.php?p=${retentionSettingsPage}&o=storage`}
                >
                  {t(labelOpenRetentionSettings)}
                </Link>
              )}
            </div>
          </Alert>
        );
      })}
    </div>
  );
};

export default HealthBanner;
