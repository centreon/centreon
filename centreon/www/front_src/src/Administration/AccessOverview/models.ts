export type SensitiveRightName =
  | 'change_access_rules'
  | 'change_configuration'
  | 'deploy_configuration';

export interface MenuSection {
  id: number;
  name: string;
  pageCount: number;
}

export interface SectionRights {
  pageCount: number;
  sectionId: number;
  writablePageCount: number;
}

export interface User {
  id: number;
  name: string;
}

export interface SensitiveRight {
  name: SensitiveRightName;
  ruleCount: number;
  // without the administrators, who have them all
  userCount: number;
}

export interface Rule {
  actionCount: number;
  alias: string;
  hostCount: number;
  id: number;
  isActivated: boolean;
  name: string;
  sections: Array<SectionRights>;
  // without the administrators, whom no rule limits
  userCount: number;
}

export interface AccessOverview {
  administratorCount: number;
  // when the resources that each rule gives were last computed
  calculatedAt: string | null;
  hostCount: number;
  menuSections: Array<MenuSection>;
  restrictedUserCount: number;
  rules: Array<Rule>;
  sensitiveRights: Array<SensitiveRight>;
  // the first ones
  usersWithoutRule: Array<User>;
  userWithoutRuleCount: number;
}

export type AccessSourceType = 'contact_group' | 'contact_template' | 'user';

export interface AccessSource {
  ruleId: number;
  ruleName: string;
  // the contact group or template the rule comes through
  through: string | null;
  type: AccessSourceType;
}

export interface UserAccess extends User {
  actionCount: number;
  hostCount: number;
  isAdministrator: boolean;
  sections: Array<SectionRights>;
  sources: Array<AccessSource>;
}
