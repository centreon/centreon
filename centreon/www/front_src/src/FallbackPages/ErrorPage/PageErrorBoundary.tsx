import { Component, type ReactNode } from 'react';

import UnexpectedError from './UnexpectedError';

interface Props {
  children: ReactNode;
  // A change of this key, such as the path of the page, clears the error.
  resetKey: string;
}

interface State {
  error: unknown;
  hasError: boolean;
  resetKey: string;
}

// Catches the errors of a page, so that the header and the menu around it
// stay usable.
class PageErrorBoundary extends Component<Props, State> {
  public constructor(props: Props) {
    super(props);
    this.state = { error: null, hasError: false, resetKey: props.resetKey };
  }

  public static getDerivedStateFromError(error: unknown): Partial<State> {
    return { error, hasError: true };
  }

  public static getDerivedStateFromProps(
    { resetKey }: Props,
    state: State
  ): Partial<State> | null {
    if (resetKey === state.resetKey) {
      return null;
    }

    return { error: null, hasError: false, resetKey };
  }

  public render(): ReactNode {
    const { children } = this.props;
    const { error, hasError } = this.state;

    if (hasError) {
      return <UnexpectedError error={error} />;
    }

    return children;
  }
}

export default PageErrorBoundary;
