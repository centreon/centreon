import { makeStyles } from 'tss-react/mui';

export const usePanelHeaderStyles = makeStyles()((theme) => ({
  description: {
    marginBottom: theme.spacing(1)
  },
  descriptionInput: {
    overflow: 'hidden',
    textOverflow: 'clip',
    whiteSpace: 'nowrap'
  },
  panelContent: {
    height: '100%',
    overflow: 'auto'
  },
  panelContentWithDescription: {
    height: `calc(100% - ${theme.spacing(2.75)})`,
    overflow: 'auto'
  }
}));

export const useAddWidgetPanelStyles = makeStyles()((theme) => ({
  addWidgetPanel: {
    alignItems: 'center',
    display: 'flex',
    flexDirection: 'column',
    height: '100%',
    justifyContent: 'space-evenly',
    margin: theme.spacing(1, 2)
  },
  avatar: {
    alignSelf: 'center',
    backgroundColor: theme.palette.primary.main,
    height: theme.spacing(10),
    width: theme.spacing(10)
  }
}));
