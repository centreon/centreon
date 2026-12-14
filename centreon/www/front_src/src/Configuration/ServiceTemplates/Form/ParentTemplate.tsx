import {
  type InputPropsWithoutGroup,
  type SelectEntry,
  SingleConnectedAutocompleteField
} from '@centreon/ui';

import { type FormikValues, getIn, useFormikContext } from 'formik';
import { useAtomValue } from 'jotai';
import { equals } from 'ramda';
import type { ReactElement } from 'react';

import { formStateAtom } from '../../ConfigurationBase/atoms';
import { namedEntitiesListDecoder } from '../../ResourceForm/api/decoders';
import type { NamedEntity } from '../../ResourceForm/models';
import {
  getParentTemplateEndpoint,
  serviceTemplatesBaseEndpoint
} from '../api/endpoints';

const isSameTemplate = (option: SelectEntry, value: SelectEntry): boolean =>
  option.id === value.id;

// The template this one inherits from. Unlike the service's template
// selector, it offers neither the edited template nor its descendants: the
// route leaves them out given `exclude_template_id`.
const ParentTemplate = ({
  dataTestId,
  fieldName,
  getDisabled,
  getRequired,
  label,
  required
}: InputPropsWithoutGroup): ReactElement => {
  const { errors, setFieldTouched, setFieldValue, touched, values } =
    useFormikContext<FormikValues>();
  const { id, mode } = useAtomValue(formStateAtom);

  const editedTemplateId = equals(mode, 'edit') ? id : null;

  const error = getIn(touched, fieldName)
    ? (getIn(errors, fieldName) as string | undefined)
    : undefined;

  return (
    <SingleConnectedAutocompleteField
      baseEndpoint={serviceTemplatesBaseEndpoint}
      dataTestId={dataTestId}
      decoder={namedEntitiesListDecoder}
      disableClearable={false}
      disabled={!!getDisabled?.(values)}
      error={error}
      field="name"
      getEndpoint={getParentTemplateEndpoint(editedTemplateId)}
      initialPage={1}
      isOptionEqualToValue={isSameTemplate}
      label={label}
      onBlur={(): void => void setFieldTouched(fieldName, true)}
      onChange={(_event, template): void => {
        setFieldTouched(fieldName, true, false);
        setFieldValue(fieldName, (template as NamedEntity | null) ?? null);
      }}
      // Per edited template: the choices differ from one to the next.
      queryKey={`service-template-form-template-${editedTemplateId ?? 'new'}`}
      required={required || !!getRequired?.(values)}
      value={(getIn(values, fieldName) as NamedEntity | null) ?? null}
    />
  );
};

export default ParentTemplate;
