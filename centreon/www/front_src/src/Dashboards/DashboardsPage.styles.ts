import { makeStyles } from 'tss-react/mui';

export const useDashboardsPageStyles = makeStyles()((theme) => ({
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
  }
}));
