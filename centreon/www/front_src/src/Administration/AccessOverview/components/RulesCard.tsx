import { SearchField } from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import { type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import {
  type AccessLevel,
  getRuleIssue,
  getSectionsAccess,
  type RuleIssue
} from '../access';
import { levelLabels, useSectionLabel } from '../hooks/useSectionLabel';
import type { AccessOverview, Rule } from '../models';
import {
  labelActions,
  labelDisabled,
  labelHostsSeen,
  labelLimitsNobody,
  labelNoRule,
  labelNoRuleFound,
  labelOpensNoPage,
  labelRule,
  labelSearchRule,
  labelShowAll,
  labelShowFewer,
  labelShowsNoHost,
  labelUsers,
  labelWhatRulesGive
} from '../translatedLabels';
import Card from './Card';
import HostShare from './HostShare';
import LevelMark from './LevelMark';
import RuleLink from './RuleLink';

const shownCount = 15;

const levels: Array<AccessLevel> = ['write', 'read', 'none'];

const issueFlags: Record<RuleIssue, string> = {
  nobody: labelLimitsNobody,
  noHost: labelShowsNoHost,
  noPage: labelOpensNoPage
};

interface Props {
  // the rules of the person looked at
  highlightedRuleIds: Array<number>;
  overview: Pick<AccessOverview, 'hostCount' | 'menuSections' | 'rules'>;
}

const RulesCard = ({
  highlightedRuleIds,
  overview: { hostCount, menuSections, rules }
}: Props): ReactElement => {
  const { t } = useTranslation();
  const getSectionLabel = useSectionLabel();
  const [search, setSearch] = useState('');
  const [areAllShown, setAreAllShown] = useState(false);

  const searched = search.trim().toLowerCase();
  const found = rules.filter(({ alias, name }) =>
    [alias, name].some((text) => text.toLowerCase().includes(searched))
  );
  // the rules of the person first, or the eye would miss them in a long list
  const sorted = [
    ...found.filter(({ id }) => highlightedRuleIds.includes(id)),
    ...found.filter(({ id }) => !highlightedRuleIds.includes(id))
  ];
  const shown = areAllShown ? sorted : sorted.slice(0, shownCount);

  const renderDetail = (rule: Rule): ReactElement | null => {
    if (!rule.isActivated) {
      return <span className="text-text-secondary">{t(labelDisabled)}</span>;
    }
    const issue = getRuleIssue(rule);

    if (issue !== null) {
      return (
        <span className="font-medium text-warning-dark dark:text-warning-light">
          {t(issueFlags[issue])}
        </span>
      );
    }

    return rule.alias === '' || rule.alias === rule.name ? null : (
      <span className="text-text-secondary">{rule.alias}</span>
    );
  };

  return (
    <Card
      action={
        <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-text-secondary">
          {levels.map((level) => (
            <span className="inline-flex items-center gap-2" key={level}>
              <LevelMark level={level} />
              {t(levelLabels[level])}
            </span>
          ))}
        </div>
      }
      title={t(labelWhatRulesGive)}
    >
      {rules.length > shownCount && (
        <div className="max-w-96">
          <SearchField
            dataTestId={labelSearchRule}
            fullWidth
            onChange={({ target }) => setSearch(target.value)}
            placeholder={t(labelSearchRule)}
            value={search}
          />
        </div>
      )}
      {shown.length === 0 ? (
        <p className="m-0 text-sm text-text-secondary">
          {t(rules.length === 0 ? labelNoRule : labelNoRuleFound)}
        </p>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full border-collapse text-sm">
            <thead>
              <tr className="text-text-secondary">
                <th className="p-2 text-left font-medium" scope="col">
                  {t(labelRule)}
                </th>
                <th className="p-2 text-center font-medium" scope="col">
                  {t(labelUsers)}
                </th>
                <th className="p-2 text-left font-medium" scope="col">
                  {t(labelHostsSeen)}
                </th>
                {menuSections.map(({ id, name }) => (
                  <th
                    className="p-2 text-center font-medium"
                    key={id}
                    scope="col"
                  >
                    {t(name)}
                  </th>
                ))}
                <th className="p-2 text-right font-medium" scope="col">
                  {t(labelActions)}
                </th>
              </tr>
            </thead>
            <tbody>
              {shown.map((rule) => (
                <tr
                  className={`border-0 border-t border-solid border-divider ${highlightedRuleIds.includes(rule.id) ? 'bg-[#257de0]/10 dark:bg-[#338ced]/20' : ''} ${rule.isActivated ? '' : 'opacity-60'}`}
                  key={rule.id}
                >
                  <th
                    className="min-w-40 p-2 text-left font-normal"
                    scope="row"
                  >
                    <div className="break-words font-medium">
                      <RuleLink rule={rule}>{rule.name}</RuleLink>
                    </div>
                    {renderDetail(rule)}
                  </th>
                  <td className="p-2 text-center tabular-nums">
                    {rule.userCount}
                  </td>
                  <td className="p-2">
                    <HostShare count={rule.hostCount} total={hostCount} />
                  </td>
                  {getSectionsAccess(menuSections, rule.sections).map(
                    (access) => (
                      <td className="p-2 text-center" key={access.section.id}>
                        <LevelMark
                          label={getSectionLabel(access)}
                          level={access.level}
                        />
                      </td>
                    )
                  )}
                  <td className="p-2 text-right tabular-nums">
                    {rule.actionCount}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {sorted.length > shownCount && (
        <div>
          <Button
            onClick={() => setAreAllShown(!areAllShown)}
            size="small"
            variant="ghost"
          >
            {areAllShown
              ? t(labelShowFewer)
              : t(labelShowAll, { count: sorted.length })}
          </Button>
        </div>
      )}
    </Card>
  );
};

export default RulesCard;
