import { useTranslation } from 'react-i18next';
import { useHref } from 'react-router';

import { labelResourcesStatus, labelSeeMore } from '../../translatedLabels';

interface Props {
  linkToResourceStatus?: string;
  pageType?: string | null;
}

interface ResourceStatusLink {
  href?: string;
  label: string;
}

const useResourceStatusLink = ({
  linkToResourceStatus,
  pageType
}: Props): ResourceStatusLink => {
  const { t } = useTranslation();

  // Only links inside the app: a path from its root, not "//host" nor a
  // URL with a scheme.
  const isAppLink = /^\/(?![/\\])/.test(linkToResourceStatus ?? '');

  // With the base path of the app, as a router link would have it.
  const href = useHref(isAppLink ? (linkToResourceStatus as string) : '');

  return {
    href: isAppLink ? href : undefined,
    label: t(labelSeeMore, { page: t(pageType || labelResourcesStatus) })
  };
};

export default useResourceStatusLink;
