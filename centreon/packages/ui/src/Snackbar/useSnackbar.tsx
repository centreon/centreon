import { Typography } from '@mui/material';

import {
  type SnackbarKey,
  type SnackbarMessage,
  useSnackbar as useNotistackSnackbar
} from 'notistack';

import { sanitizedHTML } from '../utils';
import Snackbar from '.';
import Severity from './Severity';

const defaultDuration = 5000;
const errorDuration = 15000;

interface ShowMessageOptions {
  // The message stays until the user closes it, or until `closeMessages`.
  persist?: boolean;
}

interface ShowMessageProps extends ShowMessageOptions {
  message: string | JSX.Element;
  severity: Severity;
}

interface ShowMessagesProps {
  messages: Record<string, string>;
  severity: Severity;
}

type ShowMessage = (message: string) => void;
type ShowMessages = (message: Record<string, string>) => void;

interface UseSnackbar {
  closeMessages: () => void;
  showErrorMessage: (message: string, options?: ShowMessageOptions) => void;
  showErrorMessages: ShowMessages;
  showInfoMessage: ShowMessage;
  showInfoMessages: ShowMessages;
  showSuccessMessage: ShowMessage;
  showSuccessMessages: ShowMessages;
  showWarningMessage: ShowMessage;
  showWarningMessages: ShowMessages;
}

const useSnackbar = (): UseSnackbar => {
  const notistackHookProps = useNotistackSnackbar();

  const snackbarContent =
    (severity: Severity) =>
    (key: SnackbarKey, message?: SnackbarMessage): JSX.Element => {
      return (
        <Snackbar
          id={key}
          message={message as string | JSX.Element}
          severity={severity}
        />
      );
    };

  const showMessage = ({
    message,
    persist = false,
    severity
  }: ShowMessageProps): void => {
    notistackHookProps?.enqueueSnackbar(message, {
      autoHideDuration:
        severity === Severity.error ? errorDuration : defaultDuration,
      content: snackbarContent(severity),
      // A click in an iframe takes the focus away from the window: the message
      // would then never close.
      disableWindowBlurListener: true,
      persist,
      variant: severity
    });
  };

  const closeMessages = (): void => notistackHookProps?.closeSnackbar();

  const showMessages = ({ messages, severity }: ShowMessagesProps): void => {
    const messageKeys = Object.keys(messages);

    const formattedMessages = messageKeys.map(
      (messageKey) => `${messageKey}: ${messages[messageKey]}`,
      []
    );

    showMessage({
      message: (
        <div>
          {formattedMessages.map((errorMessage, index) => (
            <Typography key={messageKeys[index]} variant="body2">
              {sanitizedHTML({
                initialContent: errorMessage
              })}
            </Typography>
          ))}
        </div>
      ),
      severity
    });
  };

  const showSuccessMessage = (message: string): void => {
    showMessage({ message, severity: Severity.success });
  };

  const showSuccessMessages = (messages: Record<string, string>): void => {
    showMessages({ messages, severity: Severity.success });
  };

  const showErrorMessage = (
    message: string,
    options?: ShowMessageOptions
  ): void => {
    showMessage({ message, severity: Severity.error, ...options });
  };

  const showErrorMessages = (messages: Record<string, string>): void => {
    showMessages({ messages, severity: Severity.error });
  };

  const showWarningMessage = (message: string): void => {
    showMessage({ message, severity: Severity.warning });
  };

  const showWarningMessages = (messages: Record<string, string>): void => {
    showMessages({ messages, severity: Severity.warning });
  };

  const showInfoMessage = (message: string): void => {
    showMessage({ message, severity: Severity.info });
  };

  const showInfoMessages = (messages: Record<string, string>): void => {
    showMessages({ messages, severity: Severity.info });
  };

  return {
    closeMessages,
    showErrorMessage,
    showErrorMessages,
    showInfoMessage,
    showInfoMessages,
    showSuccessMessage,
    showSuccessMessages,
    showWarningMessage,
    showWarningMessages
  };
};

export default useSnackbar;
