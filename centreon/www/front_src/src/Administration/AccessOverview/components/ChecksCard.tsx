import WarningIcon from '@mui/icons-material/WarningAmber';

import { useLocaleDateTimeFormat } from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import { type ReactElement, type ReactNode, useState } from 'react';
import { useTranslation } from 'react-i18next';

import {
  getMinutesSinceCalculation,
  getRuleIssue,
  type RuleIssue
} from '../access';
import type { ReadAccessOverview } from '../hooks/useAccessOverview';
import type { User } from '../models';
import {
  labelAndOthers,
  labelCalculationStopped,
  labelCalculationStoppedHint,
  labelNeverCalculated,
  labelNothingToCheck,
  labelOpen,
  labelRuleLimitsNobody,
  labelRuleLimitsNobodyHint,
  labelRuleOpensNoPage,
  labelRuleOpensNoPageHint,
  labelRuleShowsNoHost,
  labelRuleShowsNoHostHint,
  labelShowAll,
  labelShowFewer,
  labelToCheck,
  labelUsersWithoutRule
} from '../translatedLabels';
import { unescaped } from '../unescaped';
import Card from './Card';
import RuleLink from './RuleLink';

const shownCount = 4;

const issueLabels: Record<RuleIssue, { hint: string; title: string }> = {
  nobody: { hint: labelRuleLimitsNobodyHint, title: labelRuleLimitsNobody },
  noHost: { hint: labelRuleShowsNoHostHint, title: labelRuleShowsNoHost },
  noPage: { hint: labelRuleOpensNoPageHint, title: labelRuleOpensNoPage }
};

interface Check {
  action?: ReactNode;
  hint: ReactNode;
  key: string;
  title: string;
}

interface Props {
  onSelectUser: (user: User) => void;
  overview: ReadAccessOverview;
}

const ChecksCard = ({ onSelectUser, overview }: Props): ReactElement => {
  const { t } = useTranslation();
  const { toDateTime } = useLocaleDateTimeFormat();
  const [areAllShown, setAreAllShown] = useState(false);
  const {
    calculatedAt,
    readAt,
    rules,
    usersWithoutRule,
    userWithoutRuleCount
  } = overview;
  const otherCount = userWithoutRuleCount - usersWithoutRule.length;

  const checks: Array<Check> = [
    ...(getMinutesSinceCalculation(overview, readAt) === null
      ? [
          {
            hint:
              calculatedAt === null
                ? t(labelNeverCalculated)
                : t(labelCalculationStoppedHint, {
                    date: toDateTime(calculatedAt),
                    ...unescaped
                  }),
            key: 'calculation',
            title: t(labelCalculationStopped)
          }
        ]
      : []),
    ...(userWithoutRuleCount > 0
      ? [
          {
            hint: (
              <span className="flex flex-wrap items-center gap-x-2">
                {usersWithoutRule.map((user) => (
                  <button
                    className="cursor-pointer border-0 bg-transparent p-0 text-sm text-primary-main hover:underline"
                    key={user.id}
                    onClick={() => onSelectUser(user)}
                    type="button"
                  >
                    {user.name}
                  </button>
                ))}
                {otherCount > 0 && t(labelAndOthers, { count: otherCount })}
              </span>
            ),
            key: 'users',
            title: t(labelUsersWithoutRule, { count: userWithoutRuleCount })
          }
        ]
      : []),
    ...rules.flatMap((rule) => {
      const issue = getRuleIssue(rule);

      return issue === null
        ? []
        : [
            {
              action: <RuleLink rule={rule}>{t(labelOpen)}</RuleLink>,
              hint: t(issueLabels[issue].hint),
              key: `rule-${rule.id}`,
              title: t(issueLabels[issue].title, {
                name: rule.name,
                ...unescaped
              })
            }
          ];
    })
  ];
  const shown = areAllShown ? checks : checks.slice(0, shownCount);

  return (
    <Card
      action={
        checks.length > shownCount && (
          <Button
            onClick={() => setAreAllShown(!areAllShown)}
            size="small"
            variant="ghost"
          >
            {areAllShown
              ? t(labelShowFewer)
              : t(labelShowAll, { count: checks.length })}
          </Button>
        )
      }
      title={t(labelToCheck)}
    >
      {checks.length === 0 ? (
        <p className="m-0 text-sm text-text-secondary">
          {t(labelNothingToCheck)}
        </p>
      ) : (
        <ul className="m-0 flex list-none flex-col p-0">
          {shown.map(({ action, hint, key, title }) => (
            <li
              className="flex gap-3 border-0 border-t border-solid border-divider py-2"
              key={key}
            >
              <WarningIcon color="warning" fontSize="small" />
              <div className="min-w-0 flex-1">
                <div className="break-words font-medium">{title}</div>
                <div className="text-sm text-text-secondary">{hint}</div>
              </div>
              {action}
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
};

export default ChecksCard;
