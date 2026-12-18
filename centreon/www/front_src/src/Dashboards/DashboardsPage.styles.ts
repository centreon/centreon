import { makeStyles } from 'tss-react/mui';

export const useDashboardsPageStyles = makeStyles()((theme) => ({
  // Framed like the header buttons of a dashboard.
  headerButton: {
    '&:hover': {
      backgroundColor: theme.palette.action.hover,
      borderColor: theme.palette.divider
    },
    backgroundColor: theme.palette.background.paper,
    borderColor: theme.palette.divider,
    borderRadius: theme.spacing(0.5),
    color: theme.palette.primary.main,
    height: theme.spacing(4),
    textTransform: 'none'
  },
  // Separated from the content by the page divider, 8px below the content
  // as the header has 8px above it.
  headerRow: {
    alignItems: 'center',
    borderBottom: `1px solid ${theme.palette.divider}`,
    display: 'flex',
    justifyContent: 'space-between',
    paddingBottom: theme.spacing(1)
  },
  page: {
    backgroundColor: theme.palette.background.paper
  },
  titleDescription: {
    color: theme.palette.header.page.description,
    fontSize: '14px'
  },
  titleGroup: {
    alignItems: 'baseline',
    display: 'flex',
    gap: theme.spacing(1.5),
    minWidth: 0
  },
  titleSeparator: {
    alignSelf: 'center',
    borderColor: theme.palette.header.page.border,
    height: '16px'
  },
  titleText: {
    color: theme.palette.header.page.title,
    fontSize: '20px',
    fontWeight: 700,
    whiteSpace: 'nowrap'
  }
}));
