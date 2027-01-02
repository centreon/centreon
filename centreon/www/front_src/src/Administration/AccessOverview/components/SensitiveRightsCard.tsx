import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { AccessOverview, SensitiveRightName } from '../models';
import {
  labelAdministratorsOnly,
  labelChangeAccessRules,
  labelChangeConfiguration,
  labelDeployConfiguration,
  labelRightHolders,
  labelSensitiveRights
} from '../translatedLabels';
import Card from './Card';

const labels: Record<SensitiveRightName, string> = {
  change_access_rules: labelChangeAccessRules,
  change_configuration: labelChangeConfiguration,
  deploy_configuration: labelDeployConfiguration
};

const SensitiveRightsCard = ({
  overview: { administratorCount, sensitiveRights }
}: {
  overview: AccessOverview;
}): ReactElement => {
  const { t } = useTranslation();

  return (
    <Card title={t(labelSensitiveRights)}>
      <dl className="m-0 flex flex-col">
        {sensitiveRights.map(({ name, ruleCount, userCount }) => (
          <div
            className="grid grid-cols-[auto_1fr] gap-x-4 border-0 border-t border-solid border-divider py-2"
            key={name}
          >
            <dt className="col-start-2 font-medium">{t(labels[name])}</dt>
            <dd className="col-start-1 row-span-2 row-start-1 m-0 min-w-9 text-2xl font-medium tabular-nums">
              {administratorCount + userCount}
            </dd>
            <dd className="col-start-2 m-0 text-sm text-text-secondary">
              {userCount === 0
                ? t(labelAdministratorsOnly)
                : t(labelRightHolders, {
                    administrators: administratorCount,
                    others: userCount,
                    rules: ruleCount
                  })}
            </dd>
          </div>
        ))}
      </dl>
    </Card>
  );
};

export default SensitiveRightsCard;
