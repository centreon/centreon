import type {
  AccessOverview,
  MenuSection,
  Rule,
  SectionRights
} from './models';

export type AccessLevel = 'none' | 'read' | 'write';

export interface SectionAccess {
  level: AccessLevel;
  pageCount: number;
  section: MenuSection;
}

export const getSectionsAccess = (
  menuSections: Array<MenuSection>,
  rights: Array<SectionRights>
): Array<SectionAccess> =>
  menuSections.map((section) => {
    const ofSection = rights.find(({ sectionId }) => sectionId === section.id);

    if (!ofSection) {
      return { level: 'none', pageCount: 0, section };
    }

    return {
      level: ofSection.writablePageCount > 0 ? 'write' : 'read',
      pageCount: ofSection.pageCount,
      section
    };
  });

export type RuleIssue = 'noHost' | 'noPage' | 'nobody';

// The first thing that makes an enabled rule useless, or nearly.
export const getRuleIssue = ({
  hostCount,
  isActivated,
  sections,
  userCount
}: Rule): RuleIssue | null => {
  if (!isActivated) {
    return null;
  }
  if (userCount === 0) {
    return 'nobody';
  }
  if (sections.length === 0) {
    return 'noPage';
  }

  return hostCount === 0 ? 'noHost' : null;
};

const minute = 60_000;
// computed every minute: later than that, something is wrong
const lateAfter = 10;

// null when it is late, or was never done
export const getMinutesSinceCalculation = (
  { calculatedAt }: Pick<AccessOverview, 'calculatedAt'>,
  now: number
): number | null => {
  if (calculatedAt === null) {
    return null;
  }
  const minutes = Math.floor((now - Date.parse(calculatedAt)) / minute);

  return minutes >= lateAfter ? null : Math.max(0, minutes);
};
