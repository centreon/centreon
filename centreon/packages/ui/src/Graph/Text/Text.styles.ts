import { makeStyles } from 'tss-react/mui';

export const useTextStyles = makeStyles()((theme) => ({
  critical: {
    color: theme.palette.error.main
  },
  graphText: {
    alignItems: 'center',
    display: 'flex',
    flexDirection: 'column',
    gap: theme.spacing(1),
    height: '100%',
    justifyContent: 'center',
    width: '100%'
  },
  thresholdLabel: {
    textAlign: 'center'
  },
  thresholds: {
    display: 'flex',
    flexDirection: 'row',
    gap: theme.spacing(1),
    whiteSpace: 'nowrap',
    width: '100%'
  },
  // Sized by the free space, not by the text, so that the value can follow
  // both the width and the height of the widget.
  value: {
    alignItems: 'center',
    containerType: 'size',
    display: 'flex',
    flex: '1 1 0',
    justifyContent: 'center',
    minHeight: 0,
    overflow: 'hidden',
    width: '100%'
  },
  warning: {
    color: theme.palette.warning.main
  }
}));
