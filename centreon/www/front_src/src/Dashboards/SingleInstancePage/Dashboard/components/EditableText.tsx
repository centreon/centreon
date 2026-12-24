import EditOutlinedIcon from '@mui/icons-material/EditOutlined';
import { ButtonBase, Typography } from '@mui/material';

import { TextField } from '@centreon/ui';

import { type KeyboardEvent, useRef, useState } from 'react';

interface Props {
  colorClassName: string;
  containerClassName?: string;
  dataTestId: string;
  // Only applied to the text, not to its field.
  displayClassName?: string;
  error?: string;
  label: string;
  onChange: (value: string) => void;
  textClassName: string;
  value: string;
}

// A text that shows a pencil when hovered or focused, and turns into a field
// when clicked. Enter or leaving the field keeps the text, Escape restores it.
const EditableText = ({
  colorClassName,
  containerClassName = '',
  dataTestId,
  displayClassName = '',
  error,
  label,
  onChange,
  textClassName,
  value
}: Props): JSX.Element => {
  const [isOpen, setIsOpen] = useState(false);
  const initialValueRef = useRef(value);
  const shouldFocusButtonRef = useRef(false);

  const open = (): void => {
    initialValueRef.current = value;
    setIsOpen(true);
  };

  const close = (): void => setIsOpen(false);

  // An invalid text stays in its field, which shows the error.
  const closeWhenValid = (): void => {
    if (!error) {
      close();
    }
  };

  const closeFromKeyboard = (event: KeyboardEvent): void => {
    if (event.key === 'Escape') {
      event.stopPropagation();
      onChange(initialValueRef.current);
    } else if (event.key !== 'Enter' || error) {
      return;
    }

    // Otherwise Enter would also press the button that takes the focus back.
    event.preventDefault();
    shouldFocusButtonRef.current = true;
    close();
  };

  const focusButton = (button: HTMLButtonElement | null): void => {
    if (button && shouldFocusButtonRef.current) {
      shouldFocusButtonRef.current = false;
      button.focus();
    }
  };

  if (isOpen) {
    return (
      <div className={`-ml-2 min-w-0 ${containerClassName}`}>
        <TextField
          ariaLabel={label}
          autoFocus
          dataTestId={dataTestId}
          displayErrorInTooltip
          error={error}
          onBlur={closeWhenValid}
          onChange={(event) => onChange(event.target.value)}
          onKeyDown={closeFromKeyboard}
          placeholder={label}
          size="compact"
          sx={{ maxWidth: '100%' }}
          textFieldSlotsAndSlotProps={{
            slotProps: {
              htmlInput: {
                className: `field-sizing-content w-auto min-w-24 max-w-full ${textClassName} ${colorClassName}`
              }
            }
          }}
          value={value}
        />
      </div>
    );
  }

  return (
    <ButtonBase
      aria-label={value ? `${label}: ${value}` : label}
      className={`group -ml-2 h-9 min-w-0 cursor-text justify-start gap-1 rounded-sm px-2 hover:bg-action-hover focus-visible:bg-action-hover ${containerClassName}`}
      data-testid={`${dataTestId}-edit`}
      onClick={open}
      ref={focusButton}
    >
      <Typography
        className={`truncate ${textClassName} ${displayClassName} ${value ? colorClassName : 'text-text-disabled'}`}
        component="span"
        title={value}
      >
        {value || label}
      </Typography>
      <EditOutlinedIcon
        className="text-base text-primary-main opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100 [@media(hover:none)]:opacity-100"
        fontSize="inherit"
      />
    </ButtonBase>
  );
};

export default EditableText;
