import IconClose from '@mui/icons-material/Close';
import { Alert, IconButton } from '@mui/material';

import { SnackbarContent, useSnackbar } from 'notistack';
import { isNil, not } from 'ramda';
import { forwardRef, useEffect, useRef } from 'react';
import { makeStyles } from 'tss-react/mui';

import { sanitizedHTML } from '../utils';
import type Severity from './Severity';

const useStyles = makeStyles()((theme) => ({
  alertIcon: {
    paddingTop: theme.spacing(1.25)
  },
  closeIcon: {
    fontSize: 20,
    opacity: 0.9
  },
  message: {
    '& a': {
      color: theme.palette.primary.main,
      textDecoration: 'none'
    },
    display: 'flex',
    flexDirection: 'column',
    justifyContent: 'center'
  }
}));

export interface SnackbarProps {
  id: string | number;
  message: string | JSX.Element;
  severity: Severity;
}

const Snackbar = forwardRef(
  (
    { message, id, severity }: SnackbarProps,
    ref: React.ForwardedRef<HTMLDivElement>
  ): JSX.Element => {
    const { classes } = useStyles();
    const { closeSnackbar } = useSnackbar();
    const timeoutId = useRef<ReturnType<typeof setTimeout> | undefined>(
      undefined
    );

    useEffect((): void => {
      timeoutId.current = setTimeout(() => {
        closeSnackbar(id);
      }, 6000);
    }, [closeSnackbar, id]);

    const close = (): void => {
      if (not(isNil(timeoutId.current))) {
        clearTimeout(timeoutId.current);
      }
      closeSnackbar(id);
    };
    const sanitizedMessage = sanitizedHTML({
      initialContent: message as string
    });

    const formatedMessage =
      typeof message === 'string' ? <div>{sanitizedMessage}</div> : message;

    return (
      <SnackbarContent ref={ref}>
        <Alert
          action={[
            <IconButton
              color="inherit"
              key="close"
              onClick={close}
              size="large"
            >
              <IconClose className={classes.closeIcon} />
            </IconButton>
          ]}
          classes={{ icon: classes.alertIcon, message: classes.message }}
          className="w-full"
          severity={severity}
          variant="filled"
        >
          {formatedMessage}
        </Alert>
      </SnackbarContent>
    );
  }
);

export default Snackbar;
