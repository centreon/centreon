import { makeStyles } from 'tss-react/mui';

export const useStyles = makeStyles()((theme) => ({
  // Fills the page body, the listing scrolling inside. With the listing
  // spacing, its toolbar is 12px below the header divider, as a dashboard
  // grid; with the body padding, 20px are left below.
  container: {
    // The toolbar adapts to the width of the library.
    containerType: 'inline-size',
    marginBottom: theme.spacing(1),
    minHeight: 0,
    overflow: 'hidden',
    position: 'relative',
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
