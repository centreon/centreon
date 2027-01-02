import { Alert } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { getSectionsAccess } from '../access';
import { useCount } from '../hooks/useCount';
import { levelLabels } from '../hooks/useSectionLabel';
import type {
  AccessOverview,
  AccessSource,
  AccessSourceType,
  UserAccess
} from '../models';
import {
  labelAllowedActions,
  labelDirectly,
  labelOpensNoPage,
  labelOutOf,
  labelPages,
  labelThroughGroup,
  labelThroughTemplate,
  labelUserIsAdministrator,
  labelUserSeesNothing,
  labelUserSummary,
  labelUserWithoutHostAdvice,
  labelUserWithoutPageAdvice,
  labelUserWithoutRuleAdvice,
  labelWhereItComesFrom
} from '../translatedLabels';
import { unescaped } from '../unescaped';
import LevelMark from './LevelMark';
import RuleLink from './RuleLink';

const sourceLabels: Record<AccessSourceType, string> = {
  contact_group: labelThroughGroup,
  contact_template: labelThroughTemplate,
  user: labelDirectly
};

const getAdvice = ({
  hostCount,
  sections,
  sources
}: UserAccess): string | null => {
  if (sources.length === 0) {
    return labelUserWithoutRuleAdvice;
  }
  if (sections.length === 0) {
    return labelUserWithoutPageAdvice;
  }

  return hostCount === 0 ? labelUserWithoutHostAdvice : null;
};

interface Props {
  access: UserAccess;
  overview: Pick<AccessOverview, 'hostCount' | 'menuSections'>;
}

const PersonAccess = ({
  access,
  overview: { hostCount, menuSections }
}: Props): ReactElement => {
  const { t } = useTranslation();
  const toCount = useCount();

  if (access.isAdministrator) {
    return (
      <p className="m-0 text-base font-medium">{t(labelUserIsAdministrator)}</p>
    );
  }

  const sections = getSectionsAccess(menuSections, access.sections);
  const openCount = sections.filter(({ level }) => level !== 'none').length;
  const advice = getAdvice(access);

  const renderSummary = (): string => {
    if (openCount === 0) {
      return t(
        access.sources.length === 0 ? labelUserSeesNothing : labelOpensNoPage
      );
    }

    return t(labelUserSummary, {
      allHosts: toCount(hostCount),
      hosts: toCount(access.hostCount),
      open: openCount,
      total: sections.length,
      ...unescaped
    });
  };

  const renderSource = ({ through, type }: AccessSource): string =>
    t(sourceLabels[type], { name: through, ...unescaped });

  return (
    <>
      <p className="m-0 text-base font-medium">{renderSummary()}</p>
      {advice !== null && (
        <Alert severity="warning" variant="outlined">
          {t(advice)}
        </Alert>
      )}
      <div>
        <h3 className="m-0 mb-1 text-sm font-medium text-text-secondary">
          {t(labelPages)}
        </h3>
        <ul className="m-0 flex list-none flex-col p-0">
          {sections.map(({ level, pageCount, section }) => (
            <li className="flex items-center gap-3 py-1" key={section.id}>
              <LevelMark level={level} />
              <span className="flex-1">{t(section.name)}</span>
              <span className="text-right text-sm text-text-secondary">
                {t(levelLabels[level])}
                {level !== 'none' &&
                  ` · ${t(labelOutOf, { count: pageCount, total: section.pageCount })}`}
              </span>
            </li>
          ))}
        </ul>
      </div>
      <p className="m-0 text-sm">
        {t(labelAllowedActions, { count: access.actionCount })}
      </p>
      {access.sources.length > 0 && (
        <div>
          <h3 className="m-0 mb-1 text-sm font-medium text-text-secondary">
            {t(labelWhereItComesFrom)}
          </h3>
          <ul className="m-0 flex list-none flex-col p-0">
            {access.sources.map((source) => (
              <li
                className="flex flex-wrap justify-between gap-x-3 py-1"
                key={`${source.ruleId}-${source.type}-${source.through}`}
              >
                <span className="font-medium">
                  <RuleLink rule={{ id: source.ruleId, name: source.ruleName }}>
                    {source.ruleName}
                  </RuleLink>
                </span>
                <span className="text-sm text-text-secondary">
                  {renderSource(source)}
                </span>
              </li>
            ))}
          </ul>
        </div>
      )}
    </>
  );
};

export default PersonAccess;
