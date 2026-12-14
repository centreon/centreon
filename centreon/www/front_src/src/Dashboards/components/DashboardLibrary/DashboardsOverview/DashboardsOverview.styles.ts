import { makeStyles } from 'tss-react/mui';

export const useStyles = makeStyles()((theme) => ({
  // Fills the page body, the listing scrolling inside. 12px below the header
  // divider, as for a dashboard grid; with the body padding, 20px are left
  // below.
  container: {
    marginBottom: theme.spacing(1),
    marginTop: theme.spacing(1.5),
    minHeight: 0,
    overflow: 'hidden',
    width: '100%'
  },
  dashboardItemContainer: {
    position: 'relative'
  },
  thumbnailFallbackIcon: {
    backgroundColor: theme.palette.background.default,
    borderRadius: '50%',
    bottom: theme.spacing(1),
    height: theme.spacing(3),
    position: 'absolute',
    right: theme.spacing(1),
    width: theme.spacing(3)
  }
}));
