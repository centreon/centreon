import { isNil } from 'ramda';
import { Component, type ReactNode } from 'react';

import AppError from './AppError';

interface Props {
  children: ReactNode;
  // A change of this key, such as the address of the page, clears the error.
  // Without a key, as for a page which is leaving, the error stays.
  resetKey?: string;
}

interface State {
  error: Error | null;
  hasError: boolean;
  resetKey?: string;
}

// Catches the errors of a page, so that the header and the menu around it
// stay usable.
class PageErrorBoundary extends Component<Props, State> {
  public constructor(props: Props) {
    super(props);
    this.state = { error: null, hasError: false, resetKey: props.resetKey };
  }

  public static getDerivedStateFromError(error: Error): Partial<State> {
    return { error, hasError: true };
  }

  public static getDerivedStateFromProps(
    { resetKey }: Props,
    state: State
  ): Partial<State> | null {
    if (isNil(resetKey) || resetKey === state.resetKey) {
      return null;
    }

    return { error: null, hasError: false, resetKey };
  }

  public render(): ReactNode {
    const { children } = this.props;
    const { error, hasError } = this.state;

    if (hasError) {
      return <AppError error={error as Error} />;
    }

    return children;
  }
}

export default PageErrorBoundary;
