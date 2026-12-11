import GitHubIcon from '@mui/icons-material/GitHub';
import HelpOutlineIcon from '@mui/icons-material/HelpOutline';
import RocketLaunchIcon from '@mui/icons-material/RocketLaunch';
import { Box } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import TheWatchIcon from '../Icons/TheWatchIcon';
import { resetParagraph } from '../styles';
import {
  labelBrowseTheDocs,
  labelCompareEditions,
  labelContributeOnGithub,
  labelContributeOnGithubDescription,
  labelDocumentationAndGuides,
  labelDocumentationAndGuidesDescription,
  labelEditionsAndCloud,
  labelEditionsAndCloudDescription,
  labelGetMoreFromCentreon,
  labelJoinTheWatch,
  labelOpenTheRepository,
  labelTheWatchCommunity,
  labelTheWatchCommunityDescription
} from '../translatedLabels';
import ResourceCard from './ResourceCard';

const links = {
  docs: 'https://docs.centreon.com',
  editions: 'https://www.centreon.com/pricing-centreon-infra-monitoring/',
  github: 'https://github.com/centreon/centreon',
  watch: 'https://thewatch.centreon.com'
};

// Two columns once the grid is at least 576px wide (the `@xl` container query
// of the newer versions), whatever the width of the viewport: the grid gets
// narrower when Pendo fills the slot next to it.
const gridColumns =
  'repeat(auto-fill, minmax(min(100%, max(284px, calc((100% - 8px) / 2))), 1fr))';

const ResourcesGrid = (): ReactElement => {
  const { t } = useTranslation();

  return (
    <Box
      id="about-resources"
      sx={{ borderTop: 1, borderTopColor: 'divider', pt: 1.5 }}
    >
      <Box
        component="p"
        sx={{
          ...resetParagraph,
          color: 'text.primary',
          fontSize: '1rem',
          fontWeight: 500,
          lineHeight: 1.5,
          mb: 1
        }}
      >
        {t(labelGetMoreFromCentreon)}
      </Box>
      <Box
        id="about-resources-grid"
        sx={{ display: 'grid', gap: 1, gridTemplateColumns: gridColumns }}
      >
        <ResourceCard
          actionLabel={labelBrowseTheDocs}
          description={labelDocumentationAndGuidesDescription}
          href={links.docs}
          Icon={HelpOutlineIcon}
          id="about-resource-documentation"
          title={labelDocumentationAndGuides}
        />
        <ResourceCard
          actionLabel={labelJoinTheWatch}
          description={labelTheWatchCommunityDescription}
          href={links.watch}
          Icon={TheWatchIcon}
          id="about-resource-the-watch"
          title={labelTheWatchCommunity}
        />
        <ResourceCard
          actionLabel={labelOpenTheRepository}
          description={labelContributeOnGithubDescription}
          href={links.github}
          Icon={GitHubIcon}
          id="about-resource-github"
          title={labelContributeOnGithub}
          tone="navy"
        />
        <ResourceCard
          actionLabel={labelCompareEditions}
          description={labelEditionsAndCloudDescription}
          href={links.editions}
          Icon={RocketLaunchIcon}
          id="about-resource-editions"
          title={labelEditionsAndCloud}
          tone="navy"
        />
      </Box>
    </Box>
  );
};

export default ResourcesGrid;
