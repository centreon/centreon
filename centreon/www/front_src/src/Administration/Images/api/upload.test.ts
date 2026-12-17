import { imageNameTakenCode } from './errors';
import { buildUploadFormData, uploadImage, uploadTimeoutMs } from './upload';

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

// An XMLHttpRequest answering at once with the status and the body given.
const answerWith = (status: number, responseText: string): void => {
  class AnsweringRequest {
    private listeners: Record<string, () => void> = {};

    public responseText = responseText;

    public status = status;

    public upload = { addEventListener: (): void => undefined };

    public addEventListener(type: string, listener: () => void): void {
      this.listeners[type] = listener;
    }

    public open(): void {
      this.status = status;
    }

    public send(): void {
      this.listeners.load?.();
    }

    public setRequestHeader(): void {
      this.responseText = responseText;
    }
  }

  window.XMLHttpRequest = AnsweringRequest as unknown as typeof XMLHttpRequest;
};

describe('uploadImage', () => {
  const nativeRequest = window.XMLHttpRequest;
  const messages = {
    failed: 'The image could not be uploaded',
    timedOut: 'Timed out',
    tooLarge: 'Too large',
    unreachable: 'Unreachable'
  };
  const upload = () =>
    uploadImage(
      {
        comment: '',
        file,
        folderId: 3,
        onProgress: () => undefined,
        overwrite: false
      },
      messages
    );

  afterEach(() => {
    window.XMLHttpRequest = nativeRequest;
  });

  it('reads a name taken in the folder as a conflict to settle', async () => {
    const message = 'An image named "logo" already exists in this folder.';
    answerWith(409, JSON.stringify({ code: imageNameTakenCode, message }));

    await expect(upload()).resolves.toEqual({ kind: 'conflict', message });
  });

  it('reads another conflict as a failure, in the words of the API', async () => {
    const message = 'A folder named "logos" already exists.';
    answerWith(409, JSON.stringify({ code: 40_902, message }));

    await expect(upload()).resolves.toEqual({ kind: 'failed', message });
  });

  it('reads a conflict answered in HTML as a failure', async () => {
    answerWith(409, '<html><body>Conflict</body></html>');

    await expect(upload()).resolves.toEqual({
      kind: 'failed',
      message: messages.failed
    });
  });

  it('gives up on an upload without an answer in time', async () => {
    let requestTimeout = 0;

    class SilentRequest {
      private listeners: Record<string, () => void> = {};

      public upload = { addEventListener: (): void => undefined };

      public set timeout(value: number) {
        requestTimeout = value;
      }

      public addEventListener(type: string, listener: () => void): void {
        this.listeners[type] = listener;
      }

      public open = (): void => undefined;

      public send(): void {
        this.listeners.timeout?.();
      }

      public setRequestHeader = (): void => undefined;
    }
    window.XMLHttpRequest = SilentRequest as unknown as typeof XMLHttpRequest;

    await expect(upload()).resolves.toEqual({
      kind: 'failed',
      message: messages.timedOut
    });
    expect(requestTimeout).toBe(uploadTimeoutMs);
  });
});
