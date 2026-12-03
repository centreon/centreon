import ArrowForwardIcon from '@mui/icons-material/ArrowForward';
import { Box, type SvgIconProps } from '@mui/material';

import type { ComponentType, ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { resetParagraph } from '../styles';

interface Props {
  Icon: ComponentType<SvgIconProps>;
  actionLabel: string;
  description: string;
  href: string;
  id: string;
  tone?: 'navy' | 'primary';
  title: string;
}

const ResourceCard = ({
  Icon,
  title,
  description,
  actionLabel,
  href,
  id,
  tone = 'primary'
}: Props): ReactElement => {
  const { t } = useTranslation();

  const isNavy = tone === 'navy';

  return (
    <Box
      component="a"
      href={href}
      id={id}
      rel="noreferrer noopener"
      sx={{
        '&:hover': {
          borderColor: 'text.disabled',
          boxShadow:
            '0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1)'
        },
        alignItems: 'flex-start',
        border: 1,
        borderColor: 'divider',
        borderRadius: '8px',
        color: 'inherit',
        display: 'flex',
        gap: 1,
        p: 2,
        textDecoration: 'none',
        transition:
          'border-color 150ms cubic-bezier(0.4, 0, 0.2, 1), box-shadow 150ms cubic-bezier(0.4, 0, 0.2, 1)'
      }}
      target="_blank"
    >
      <Box
        sx={(theme) => ({
          alignItems: 'center',
          bgcolor:
            theme.palette.mode === 'dark'
              ? 'primary.dark'
              : isNavy
                ? 'primary.main'
                : 'primary.light',
          borderRadius: '4px',
          display: 'flex',
          flexShrink: 0,
          height: 40,
          justifyContent: 'center',
          width: 40
        })}
      >
        <Icon
          sx={(theme) => ({
            color:
              isNavy || theme.palette.mode === 'dark' ? '#fff' : 'primary.main',
            fontSize: '1.25rem'
          })}
        />
      </Box>
      <Box sx={{ '& p': resetParagraph, minWidth: 0 }}>
        <Box
          component="p"
          sx={{
            color: 'text.primary',
            fontSize: '0.875rem',
            fontWeight: 500,
            lineHeight: '1.25rem'
          }}
        >
          {t(title)}
        </Box>
        <Box
          component="p"
          sx={{
            color: 'text.secondary',
            fontSize: '0.75rem',
            lineHeight: '1rem',
            my: 0.5
          }}
        >
          {t(description)}
        </Box>
        <Box
          sx={{
            alignItems: 'center',
            color: 'primary.main',
            display: 'flex',
            fontWeight: 500,
            gap: 0.5
          }}
        >
          <Box component="span" sx={{ fontSize: '0.875rem' }}>
            {t(actionLabel)}
          </Box>
          <ArrowForwardIcon sx={{ fontSize: '0.875rem' }} />
        </Box>
      </Box>
    </Box>
  );
};

export default ResourceCard;
