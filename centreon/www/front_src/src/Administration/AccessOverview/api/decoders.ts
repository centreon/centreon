import { JsonDecoder } from 'ts.data.json';

import type {
  AccessOverview,
  AccessSource,
  AccessSourceType,
  MenuSection,
  Rule,
  SectionRights,
  SensitiveRight,
  SensitiveRightName,
  User,
  UserAccess
} from '../models';

const userDecoder = JsonDecoder.object<User>(
  { id: JsonDecoder.number, name: JsonDecoder.string },
  'User'
);

const menuSectionDecoder = JsonDecoder.object<MenuSection>(
  {
    id: JsonDecoder.number,
    name: JsonDecoder.string,
    pageCount: JsonDecoder.number
  },
  'Menu section',
  { pageCount: 'pages_count' }
);

const sectionsDecoder = JsonDecoder.array(
  JsonDecoder.object<SectionRights>(
    {
      pageCount: JsonDecoder.number,
      sectionId: JsonDecoder.number,
      writablePageCount: JsonDecoder.number
    },
    'Section rights',
    {
      pageCount: 'pages_count',
      sectionId: 'section_id',
      writablePageCount: 'writable_pages_count'
    }
  ),
  'Sections rights'
);

const sensitiveRightDecoder = JsonDecoder.object<SensitiveRight>(
  {
    name: JsonDecoder.oneOf<SensitiveRightName>(
      [
        JsonDecoder.isExactly('change_access_rules'),
        JsonDecoder.isExactly('change_configuration'),
        JsonDecoder.isExactly('deploy_configuration')
      ],
      'Sensitive right name'
    ),
    ruleCount: JsonDecoder.number,
    userCount: JsonDecoder.number
  },
  'Sensitive right',
  {
    name: 'right',
    ruleCount: 'access_rules_count',
    userCount: 'users_count'
  }
);

const ruleDecoder = JsonDecoder.object<Rule>(
  {
    actionCount: JsonDecoder.number,
    alias: JsonDecoder.string,
    hostCount: JsonDecoder.number,
    id: JsonDecoder.number,
    isActivated: JsonDecoder.boolean,
    name: JsonDecoder.string,
    sections: sectionsDecoder,
    userCount: JsonDecoder.number
  },
  'Rule',
  {
    actionCount: 'actions_count',
    hostCount: 'hosts_count',
    isActivated: 'activated',
    userCount: 'users_count'
  }
);

export const accessOverviewDecoder = JsonDecoder.object<AccessOverview>(
  {
    administratorCount: JsonDecoder.number,
    calculatedAt: JsonDecoder.nullable(JsonDecoder.string),
    hostCount: JsonDecoder.number,
    menuSections: JsonDecoder.array(menuSectionDecoder, 'Menu sections'),
    restrictedUserCount: JsonDecoder.number,
    rules: JsonDecoder.array(ruleDecoder, 'Rules'),
    sensitiveRights: JsonDecoder.array(
      sensitiveRightDecoder,
      'Sensitive rights'
    ),
    usersWithoutRule: JsonDecoder.array(userDecoder, 'Users without rule'),
    userWithoutRuleCount: JsonDecoder.number
  },
  'Access overview',
  {
    administratorCount: 'administrators_count',
    calculatedAt: 'calculated_at',
    hostCount: 'hosts_count',
    menuSections: 'menu_sections',
    restrictedUserCount: 'restricted_users_count',
    rules: 'access_rules',
    sensitiveRights: 'sensitive_rights',
    usersWithoutRule: 'users_without_rule',
    userWithoutRuleCount: 'users_without_rule_count'
  }
);

const sourceDecoder = JsonDecoder.object<AccessSource>(
  {
    ruleId: JsonDecoder.number,
    ruleName: JsonDecoder.string,
    through: JsonDecoder.nullable(JsonDecoder.string),
    type: JsonDecoder.oneOf<AccessSourceType>(
      [
        JsonDecoder.isExactly('contact_group'),
        JsonDecoder.isExactly('contact_template'),
        JsonDecoder.isExactly('user')
      ],
      'Access source type'
    )
  },
  'Access source',
  { ruleId: 'id', ruleName: 'name', through: 'source_name', type: 'source' }
);

export const userAccessDecoder = JsonDecoder.object<UserAccess>(
  {
    actionCount: JsonDecoder.number,
    hostCount: JsonDecoder.number,
    id: JsonDecoder.number,
    isAdministrator: JsonDecoder.boolean,
    name: JsonDecoder.string,
    sections: sectionsDecoder,
    sources: JsonDecoder.array(sourceDecoder, 'Access sources')
  },
  'User access',
  {
    actionCount: 'actions_count',
    hostCount: 'hosts_count',
    isAdministrator: 'is_administrator',
    sources: 'access_rules'
  }
);
