import type { SvgIconProps, TypographyProps } from '@mui/material';

import type { FormikErrors, FormikTouched, FormikValues } from 'formik';
import type { JsonDecoder } from 'ts.data.json';

import type { ConditionsSearchParameter } from '../../api/buildListingEndpoint/models';
import type { SelectEntry } from '../../InputField/Select';
import type { GetEndpointParams } from '../../InputField/Select/Autocomplete/Connected';
import type { QueryParameter } from '../../queryParameters/models';

export interface ChangeArgs {
  setFieldValue: (
    field: string,
    value: unknown,
    shouldValidate?: boolean
    // biome-ignore lint/suspicious/noConfusingVoidType: matches Formik's type signature
  ) => Promise<void | FormikErrors<FormikValues>>;
  setFieldTouched: (
    field: string,
    isTouched?: boolean,
    shouldValidate?: boolean
    // biome-ignore lint/suspicious/noConfusingVoidType: matches Formik's type signature
  ) => Promise<void | FormikErrors<FormikValues>>;
  setValues: (
    values: React.SetStateAction<FormikValues>,
    shouldValidate?: boolean
    // biome-ignore lint/suspicious/noConfusingVoidType: matches Formik's type signature
  ) => Promise<void | FormikErrors<FormikValues>>;
  setTouched: (
    touched: FormikTouched<FormikValues>,
    shouldValidate?: boolean
    // biome-ignore lint/suspicious/noConfusingVoidType: matches Formik's type signature
  ) => Promise<void | FormikErrors<FormikValues>>;
  value: unknown;
  values: FormikValues;
}

export enum InputType {
  Switch = 0,
  Radio = 1,
  Text = 2,
  SingleAutocomplete = 3,
  MultiAutocomplete = 4,
  Password = 5,
  SingleConnectedAutocomplete = 6,
  MultiConnectedAutocomplete = 7,
  FieldsTable = 8,
  Grid = 9,
  Custom = 10,
  Checkbox = 11,
  CheckboxGroup = 12,
  List = 13,
  File = 14,
  Divider = 15,
  ExclusiveCheckboxGroup = 16,
  SegmentedButtons = 17,
  IconSelector = 18
}

interface FieldsTableGetRequiredProps {
  index: number;
  values: FormikValues;
}

export type LabelPlacement = 'bottom' | 'top' | 'end' | 'start' | undefined;

export interface InputProps {
  additionalLabel?: string | JSX.Element;
  additionalLabelClassName?: string;
  additionalMemoProps?: Array<unknown>;
  autoFocus?: boolean;
  autocomplete?: {
    // Shows the clear button, so an optional value can be emptied without
    // offering a "none" option.
    clearable?: boolean;
    creatable?: boolean;
    options: Array<SelectEntry>;
    fullWidth?: boolean;
  };
  change?: ({
    setFieldValue,
    value,
    setFieldTouched,
    setValues,
    values,
    setTouched
  }: ChangeArgs) => void;
  checkbox?: {
    direction?: 'horizontal' | 'vertical';
    labelPlacement?: LabelPlacement;
    options?: Array<string>;
  };
  connectedAutocomplete?: {
    useNewAPIFormat?: boolean;
    additionalConditionParameters: Array<ConditionsSearchParameter>;
    customQueryParameters: Array<QueryParameter>;
    // The API the options are read from. Left out, the request goes to the
    // default `./api/latest` as it always has.
    baseEndpoint?: string;
    // What the options are cached under. Left out, the field's label is used,
    // which two fields reading different endpoints can share.
    queryKey?: string;
    chipColor?: string;
    endpoint?: string;
    filterKey?: string;
    getRenderedOptionText?: (option: { name: string }) => string | JSX.Element;
    getOptionLabel?: (option: string | SelectEntry) => string;
    helperText?: string;
    optionProperty?: string;
    disableSelectAll?: boolean;
    limitTags?: number;
    decoder?: JsonDecoder.Decoder<unknown>;
    // With `useNewAPIFormat`, the query parameter the typed text is sent in,
    // for a selector that searches several fields at once. `name[lk]` by
    // default.
    searchParameter?: string;
  };
  exclusiveCheckboxGroup?: {
    direction?: 'horizontal' | 'vertical';
    exclusiveLabel: string;
    exclusiveOption: string;
    labelPlacement?: LabelPlacement;
    options: Array<string>;
    // The options as chips instead of checkboxes; the exclusive one stays a switch.
    variant?: 'checkboxes' | 'chips';
  };
  file?: {
    multiple?: boolean;
    accept?: string;
    maxFileSize?: number;
    CustomDropZoneContent: ({
      files
    }: {
      files: FileList | null;
    }) => JSX.Element;
  };
  custom?: {
    Component: React.ComponentType<InputPropsWithoutGroup>;
  };
  dataTestId?: string;
  disableSortedOptions?: boolean;
  fieldName: string;
  fieldsTable?: {
    additionalFieldsToMemoize?: Array<string>;
    columns: Array<Omit<InputProps, 'group'>>;
    defaultRowValue: object | string;
    deleteLabel: string;
    getRequired?: ({ values, index }: FieldsTableGetRequiredProps) => boolean;
    getSortable?: (values: FormikValues) => boolean;
    hasSingleValue?: boolean;
    sortableIdProperty?: string;
  };
  getDisabled?: (values: FormikValues) => boolean;
  getRequired?: (values: FormikValues) => boolean;
  grid?: {
    alignItems?: string;
    className?: string;
    // A dashed vertical line in the gap between two columns, never left of
    // the first one, whatever the number of columns the layout shows. To set
    // on the grids that place groups of fields side by side.
    columnSeparator?: boolean;
    columns: Array<Omit<InputProps, 'group'>>;
    gridTemplateColumns?: string;
  };
  group: string;
  hideInput?: (values: FormikValues) => boolean;
  // `InputType.IconSelector`: the listing of the images to pick from.
  iconSelector?: {
    getEndpoint: (parameters: GetEndpointParams) => string;
  };
  inputClassName?: string;
  label: string;
  list?: {
    AddItem: React.ComponentType<{
      addItem: (newItem: SelectEntry) => void;
    }>;
    SortContent: React.ComponentType<object>;
    addItemLabel?: string;
    itemProps: Array<string>;
    sortLabel?: string;
  };
  radio?: {
    options?: Array<{
      label: string | JSX.Element;
      value: boolean | string;
    }>;
    row?: boolean;
  };
  required?: boolean;
  segmentedButtons?: {
    // Leaves the label out of the display; it stays the group's accessible name.
    hideLabel?: boolean;
    options: Array<{
      label: string;
      value: string;
    }>;
  };
  switchInput?: {
    getChecked?: (value: unknown) => boolean;
  };
  text?: {
    endAdornment?: JSX.Element;
    multilineRows?: number;
    placeholder?: string;
    type?: string;
    min?: number;
    fullWidth?: boolean;
  };
  type: InputType;
}

export type InputPropsWithoutGroup = Omit<InputProps, 'group'>;

export type InputPropsWithoutGroupAndType = Omit<InputProps, 'group' | 'type'>;

export interface Group {
  EndIcon?: (props: SvgIconProps) => JSX.Element;
  TooltipContent?: () => JSX.Element;
  name: string;
  order: number;
  titleAttributes?: TypographyProps;
  isDividerHidden?: boolean;
}
