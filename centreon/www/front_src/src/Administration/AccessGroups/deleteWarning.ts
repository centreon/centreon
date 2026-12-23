import type { TFunction } from 'i18next';
import { sum } from 'ramda';

import type { ResourceRow } from '../../Configuration/models';
import type { AccessGroupCounts } from './models';
import {
  labelContactCount,
  labelContactGroupCount,
  labelContactGroupsCount,
  labelContactsCount,
  labelIdentityProviderRuleDeleted,
  labelIdentityProviderRulesDeleted,
  labelLosesRightsWarning,
  labelSomeLoseRightsWarning
} from './translatedLabels';

interface Props {
  rows: Array<ResourceRow>;
  t: TFunction;
}

const countLinks = (
  rows: Array<ResourceRow>,
  field: keyof AccessGroupCounts
): number => sum(rows.map((row) => (row[field] as number | undefined) ?? 0));

// A disabled group gives no right to lose.
const getLostRights = ({ rows, t }: Props): string | null => {
  const enabledRows = rows.filter(({ isActivated }) => isActivated);
  const contacts = countLinks(enabledRows, 'contactsCount');
  const contactGroups = countLinks(enabledRows, 'contactGroupsCount');

  if (contacts + contactGroups === 0) {
    return null;
  }

  // No total over several groups: a contact they share would count twice.
  if (rows.length > 1) {
    return t(labelSomeLoseRightsWarning);
  }

  const links = [
    contacts > 0 &&
      t(contacts === 1 ? labelContactCount : labelContactsCount, {
        count: contacts
      }),
    contactGroups > 0 &&
      t(
        contactGroups === 1 ? labelContactGroupCount : labelContactGroupsCount,
        { count: contactGroups }
      )
  ];

  return t(labelLosesRightsWarning, {
    interpolation: { escapeValue: false },
    links: links.filter(Boolean).join(', ')
  });
};

const getDeletedRules = ({ rows, t }: Props): string | null => {
  const count = countLinks(rows, 'identityProviderRulesCount');

  if (count === 0) {
    return null;
  }

  return t(
    count === 1
      ? labelIdentityProviderRuleDeleted
      : labelIdentityProviderRulesDeleted,
    { count }
  );
};

export const getDeleteWarning = (props: Props): string | null =>
  [getLostRights(props), getDeletedRules(props)].filter(Boolean).join(' ') ||
  null;
