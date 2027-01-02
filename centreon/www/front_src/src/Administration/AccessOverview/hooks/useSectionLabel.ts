import { useTranslation } from 'react-i18next';

import type { AccessLevel, SectionAccess } from '../access';
import {
  labelNoAccess,
  labelReadAndWrite,
  labelReadOnly,
  labelSectionNoAccess,
  labelSectionRights
} from '../translatedLabels';
import { unescaped } from '../unescaped';

export const levelLabels: Record<AccessLevel, string> = {
  none: labelNoAccess,
  read: labelReadOnly,
  write: labelReadAndWrite
};

// A section opens as soon as one of its pages does: the label tells how many.
export const useSectionLabel = (): ((access: SectionAccess) => string) => {
  const { t } = useTranslation();

  return ({ level, pageCount, section }) =>
    level === 'none'
      ? t(labelSectionNoAccess, { section: t(section.name), ...unescaped })
      : t(labelSectionRights, {
          count: pageCount,
          level: t(levelLabels[level]).toLowerCase(),
          section: t(section.name),
          total: section.pageCount,
          ...unescaped
        });
};
