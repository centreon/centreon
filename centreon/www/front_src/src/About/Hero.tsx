import GitHubIcon from '@mui/icons-material/GitHub';
import StarBorderIcon from '@mui/icons-material/StarBorder';
import { Box } from '@mui/material';

import { CentreonLogo } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { breakpoints, resetParagraph } from './styles';
import {
  labelCentreon,
  labelPlatformTagline,
  labelStarCentreonOnGithub,
  labelStarOnGithub
} from './translatedLabels';

const githubUrl = 'https://github.com/centreon/centreon';

interface Props {
  version?: string;
}

const Hero = ({ version }: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <Box
      id="about-hero"
      sx={{
        bgcolor: 'primary.dark',
        overflow: 'hidden',
        p: 4,
        position: 'relative'
      }}
    >
      <Box
        sx={{
          background:
            'linear-gradient(100deg, #1F8FD6 0%, #6A4FD6 52%, #27A567 100%)',
          borderRadius: '50%',
          filter: 'blur(40px)',
          height: 360,
          opacity: 0.55,
          position: 'absolute',
          right: -80,
          top: -120,
          width: 360
        }}
      />
      <Box
        sx={{
          alignItems: 'flex-start',
          display: 'flex',
          flexDirection: 'column',
          gap: 3,
          position: 'relative',
          [breakpoints.sm]: {
            flexDirection: 'row',
            justifyContent: 'space-between'
          }
        }}
      >
        <Box sx={{ filter: 'brightness(0) invert(1)', width: 168 }}>
          <CentreonLogo />
        </Box>
        <Box
          aria-label={t(labelStarCentreonOnGithub)}
          component="a"
          href={githubUrl}
          rel="noreferrer"
          sx={(theme) => ({
            '&:hover': {
              bgcolor:
                theme.palette.mode === 'dark'
                  ? 'rgba(0, 0, 0, 0.3)'
                  : 'rgba(255, 255, 255, 0.22)'
            },
            alignItems: 'center',
            bgcolor:
              theme.palette.mode === 'dark'
                ? 'rgba(0, 0, 0, 0.2)'
                : 'rgba(255, 255, 255, 0.12)',
            borderRadius: '4px',
            color: '#fff',
            display: 'inline-flex',
            flexShrink: 0,
            fontSize: '0.875rem',
            gap: 0.5,
            lineHeight: '1.25rem',
            px: 1.5,
            py: 1,
            textDecoration: 'none',
            transition: 'background-color 150ms cubic-bezier(0.4, 0, 0.2, 1)',
            whiteSpace: 'nowrap'
          })}
          target="_blank"
          title={t(labelStarCentreonOnGithub)}
        >
          <GitHubIcon sx={{ fontSize: '1rem' }} />
          <StarBorderIcon sx={{ fontSize: '1rem' }} />
          {t(labelStarOnGithub)}
        </Box>
      </Box>
      <Box
        component="p"
        sx={{
          ...resetParagraph,
          color: '#fff',
          fontSize: 34,
          fontWeight: 700,
          letterSpacing: '-0.01em',
          lineHeight: 1,
          mt: 3,
          position: 'relative'
        }}
      >
        {version || t(labelCentreon)}
      </Box>
      <Box
        component="p"
        sx={(theme) => ({
          ...resetParagraph,
          color:
            theme.palette.mode === 'dark'
              ? '#fff'
              : 'rgba(255, 255, 255, 0.78)',
          fontSize: '0.875rem',
          lineHeight: '1.25rem',
          maxWidth: 560,
          mt: 1.5,
          position: 'relative'
        })}
      >
        {t(labelPlatformTagline)}
      </Box>
    </Box>
  );
};

export default Hero;
