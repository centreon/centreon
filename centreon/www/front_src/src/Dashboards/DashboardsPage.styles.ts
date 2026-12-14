import { makeStyles } from 'tss-react/mui';

export const useDashboardsPageStyles = makeStyles()((theme) => ({
  headerRow: {
    alignItems: 'center',
    display: 'flex',
    justifyContent: 'space-between'
  },
  tab: {
    '&:focus-visible': {
      outline: `2px solid ${theme.palette.primary.main}`,
      outlineOffset: theme.spacing(0.25)
    },
    '&:hover': {
      color: theme.palette.header.page.title
    },
    background: 'none',
    border: 'none',
    borderBottom: '2px solid transparent',
    color: theme.palette.text.secondary,
    cursor: 'pointer',
    fontFamily: theme.typography.fontFamily,
    fontSize: '20px',
    fontWeight: theme.typography.fontWeightMedium,
    padding: 0,
    whiteSpace: 'nowrap'
  },
  tabActive: {
    borderBottomColor: theme.palette.primary.main,
    color: theme.palette.header.page.title,
    cursor: 'default',
    fontWeight: 700
  },
  tabs: {
    alignItems: 'baseline',
    display: 'flex',
    gap: theme.spacing(2)
  },
  titleDescription: {
    color: theme.palette.header.page.description,
    fontSize: '14px',
    marginLeft: theme.spacing(3)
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
