import { buildUploadFormData } from './upload';

const file = new File(['x'], 'logo.png', { type: 'image/png' });

describe('buildUploadFormData', () => {
  it('sends the file and its folder, nothing more by default', () => {
    const formData = buildUploadFormData({
      comment: ' ',
      file,
      folderId: 3,
      overwrite: false
    });

    expect((formData.get('file') as File).name).toBe('logo.png');
    expect(formData.get('folder_id')).toBe('3');
    expect(formData.has('comment')).toBe(false);
    expect(formData.has('overwrite')).toBe(false);
  });

  it('sends the comment, trimmed, and asks to overwrite', () => {
    const formData = buildUploadFormData({
      comment: ' Brand ',
      file,
      folderId: 3,
      overwrite: true
    });

    expect(formData.get('comment')).toBe('Brand');
    expect(formData.get('overwrite')).toBe('true');
  });
});
