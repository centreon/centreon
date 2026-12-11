import { Box } from '@mui/material';

import { platformVersionsAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import type { ReactElement } from 'react';

import Hero from './Hero';
import Row from './Row';
import Copyright from './Sections/Copyright';
import Credits from './Sections/Credits';
import ResourcesGrid from './Sections/ResourcesGrid';
import SecurityNotice from './Sections/SecurityNotice';
import { breakpoints } from './styles';
import { labelProjectAndContributors, labelSecurity } from './translatedLabels';

export const pendoSlotId = 'about-pendo-slot';

const About = (): ReactElement => {
  const platformVersion = useAtomValue(platformVersionsAtom);

  return (
    <Box id="about-page" sx={{ px: 2 }}>
      <Box
        sx={{
          bgcolor: 'background.paper',
          border: 1,
          borderColor: 'divider',
          borderRadius: '4px'
        }}
      >
        <Hero version={platformVersion?.web.version} />
        <Box sx={{ pb: 0.5, px: 4 }}>
          <Box
            sx={{
              display: 'flex',
              flexDirection: 'column',
              gap: 1,
              [breakpoints.lg]: { flexDirection: 'row', gap: 3 }
            }}
          >
            <Box sx={{ flex: 1, minWidth: 0, pt: 0.5 }}>
              <Row
                id="about-project-and-contributors"
                label={labelProjectAndContributors}
                withTopDivider={false}
              >
                <Credits />
              </Row>
              <Row id="about-security" label={labelSecurity}>
                <SecurityNotice />
              </Row>
              <ResourcesGrid />
            </Box>
            {/* Filled by Pendo at runtime. It must stay childless: React would
                wipe any content injected into an element it renders children in.
                Hidden while empty, so the page is unchanged without Pendo. On
                wide screens it spans from the hero down to the resources. */}
            <Box
              id={pendoSlotId}
              sx={{
                '&:empty': { display: 'none' },
                [breakpoints.lg]: { flexShrink: 0, width: '50%' }
              }}
            />
          </Box>
          <Copyright />
        </Box>
      </Box>
    </Box>
  );
};

export default About;
