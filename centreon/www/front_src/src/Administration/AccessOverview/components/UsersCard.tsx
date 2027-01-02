import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { AccessOverview } from '../models';
import {
  labelActiveAccounts,
  labelAdministrators,
  labelAdministratorsHint,
  labelLimitedByRules,
  labelLimitedByRulesHint,
  labelUsers,
  labelWithoutRule,
  labelWithoutRuleHint
} from '../translatedLabels';
import Card from './Card';

const UsersCard = ({
  overview: { administratorCount, restrictedUserCount, userWithoutRuleCount }
}: {
  overview: AccessOverview;
}): ReactElement => {
  const { t } = useTranslation();

  const parts = [
    {
      color: 'bg-[#257de0] dark:bg-[#338ced]',
      count: restrictedUserCount,
      hint: labelLimitedByRulesHint,
      label: labelLimitedByRules
    },
    {
      color: 'bg-[#6a4ce2] dark:bg-[#9887ef]',
      count: administratorCount,
      hint: labelAdministratorsHint,
      label: labelAdministrators
    },
    {
      color: 'bg-[#f47230] dark:bg-[#e76624]',
      count: userWithoutRuleCount,
      hint: labelWithoutRuleHint,
      label: labelWithoutRule
    }
  ];
  const total = restrictedUserCount + administratorCount + userWithoutRuleCount;

  return (
    <Card
      action={
        <span className="text-sm text-text-secondary">
          {t(labelActiveAccounts, { count: total })}
        </span>
      }
      title={t(labelUsers)}
    >
      <div
        aria-hidden
        className="flex h-6 gap-0.5 overflow-hidden rounded bg-background-paper"
      >
        {parts
          .filter(({ count }) => count > 0)
          .map(({ color, count, label }) => (
            <span
              className={`min-w-1 ${color}`}
              key={label}
              style={{ flexGrow: count }}
            />
          ))}
      </div>
      <dl className="m-0 grid grid-cols-3 gap-3">
        {parts.map(({ color, count, hint, label }) => (
          <div className="flex flex-col" key={label}>
            <dt className="order-2 text-sm font-medium">{t(label)}</dt>
            <dd className="order-1 m-0 flex items-center gap-2 text-2xl font-medium tabular-nums">
              <span aria-hidden className={`size-3 rounded-sm ${color}`} />
              {count}
            </dd>
            <dd className="order-3 m-0 text-sm text-text-secondary">
              {t(hint)}
            </dd>
          </div>
        ))}
      </dl>
    </Card>
  );
};

export default UsersCard;
