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
  headerRow: {
    alignItems: 'center',
    display: 'flex',
    justifyContent: 'space-between'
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
