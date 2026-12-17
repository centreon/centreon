export const labelImages = 'Images';
export const labelImagesDescription =
  'Icons and pictures used by hosts, services, groups, categories, dashboards and Map';

export const labelNoImage = 'No image yet';
export const labelNoImageDescription =
  'Upload the icons and pictures to show on hosts, services, groups and categories';
export const labelLoadFailed = 'The images could not be loaded';
export const labelFoldersLoadFailed = 'The image folders could not be loaded';
export const labelLoadingFailed =
  'The images could not be loaded: what is shown may be out of date';
export const labelNoImageFound = 'No image matches the search';
export const labelSelectAtLeastOneColumn =
  'At least one column must be selected';
export const labelRefresh = 'Refresh';
export const labelRetry = 'Retry';

// Toolbar
export const labelUpload = 'Upload';
export const labelNewFolder = 'New folder';
export const labelSynchronize = 'Synchronize';
export const labelSearch = 'Search';
export const labelFolder = 'Folder';
export const labelAllFolders = 'All folders';
export const labelMoveSelection = 'Move ({{count}})';
export const labelDeleteSelection = 'Delete ({{count}})';

// Columns
export const labelPreview = 'Preview';
export const labelName = 'Name';
export const labelSize = 'Size';
export const labelModified = 'Last modified';
export const labelComment = 'Comment';
export const labelUsedBy = 'Used by';
export const labelActions = 'Actions';
export const labelUsedByCount = 'Used by {{count}} objects';
export const labelUsedByOne = 'Used by 1 object';
export const labelNotUsed = 'Not used';
export const labelDragToFolder =
  'Drag {{name}} onto a folder to move it, or use the Move action';

// Folder rows
export const labelFolderImageCount = '{{count}} images';
export const labelFolderImageCountOne = '1 image';
export const labelFolderActions = 'Actions on folder {{name}}';
export const labelRenameFolder = 'Edit folder';
export const labelDeleteFolder = 'Delete folder';
export const labelEmptyFolder = 'This folder is empty';

// Row actions
export const labelMoveImage = 'Move image';
export const labelDeleteImage = 'Delete image';

// Delete images
export const labelDelete = 'Delete';
export const labelCancel = 'Cancel';
export const labelDeleteImageTitle = 'Delete image?';
export const labelDeleteImagesTitle = 'Delete {{count}} images?';
export const labelDeleteImageConfirmation = '{{name}} will be deleted.';
export const labelDeleteImagesConfirmation =
  'The {{count}} selected images will be deleted.';
export const labelDeleteUsedWarning =
  'Used by {{count}} objects, which will lose their icon.';
export const labelDeleteUsedWarningOne =
  'Used by 1 object, which will lose its icon.';
export const labelImageDeleted = 'Image deleted';
export const labelImagesDeleted = 'Images deleted';
export const labelSomeDeletionsFailed =
  '{{failed}} of the {{count}} images could not be deleted: {{reason}}';
export const labelNoDeletionDone =
  'None of the {{count}} images could be deleted: {{reason}}';

// Move images
export const labelMove = 'Move';
export const labelMoveImageTitle = 'Move image';
export const labelMoveImagesTitle = 'Move {{count}} images';
export const labelMoveDescription =
  'The images keep their id: the objects that show them keep their icon.';
export const labelTargetFolder = 'Target folder';
export const labelImageMoved = 'Image moved';
export const labelImagesMoved = 'Images moved';
export const labelSomeMovesFailed =
  '{{failed}} of the {{count}} images could not be moved: {{reason}}';
export const labelNoMoveDone =
  'None of the {{count}} images could be moved: {{reason}}';

// Folders
export const labelNewFolderTitle = 'New folder';
export const labelEditFolderTitle = 'Edit folder';
export const labelCreate = 'Create';
export const labelSave = 'Save';
export const labelFolderName = 'Folder name';
export const labelRequired = 'Required';
export const labelNamePattern = 'Use letters, digits, - and _ only';
export const labelFolderNameReserved = 'This name is reserved by Centreon';
export const labelNameTooLong = 'The name must be {{max}} characters at most';
export const labelCommentTooLong =
  'The comment must be {{max}} characters at most';
export const labelFolderCreated = 'Folder created';
export const labelFolderUpdated = 'Folder updated';
export const labelDeleteFolderTitle = 'Delete folder {{name}}?';
export const labelDeleteEmptyFolderConfirmation =
  'The folder is empty: it will be deleted.';
export const labelDeleteFolderConfirmation =
  'The folder and its {{count}} images will be deleted.';
export const labelDeleteFolderConfirmationOne =
  'The folder and its image will be deleted.';
export const labelFolderDeleted = 'Folder deleted';

// Synchronization
export const labelSynchronizeTitle = 'Synchronize the images?';
export const labelSynchronizeDescription =
  'The image folders on the server are scanned: the images copied there without Centreon are added, and the images whose file is gone are removed.';
export const labelSynchronizationDone =
  'Synchronization done. Folders added: {{foldersAdded}}, images added: {{imagesAdded}}, images removed: {{imagesRemoved}}, files skipped: {{filesSkipped}}';
export const labelSynchronizationResultTitle = 'Synchronization done';
export const labelFilesSkippedCount =
  'Files left on the server without being listed: {{count}}';
export const labelSkipReasons = 'Why the files were skipped';
export const labelSkippedFiles = 'Files skipped';
export const labelSkipReasonCount = '{{reason}}: {{count}}';
export const labelSkippedFileEntry = '{{folder}}/{{file}}: {{reason}}';
export const labelMoreSkippedFiles = 'And {{count}} more';
export const labelSkipReasonUnsupportedFolderName = 'Folder name not supported';
export const labelSkipReasonUnsupportedFileName = 'File name not supported';
export const labelSkipReasonTooLarge = 'File too large';
export const labelSkipReasonUnreadable = 'File not readable by the server';
export const labelSkipReasonInvalidContent = 'Content not a valid image';
export const labelSkipReasonUnwritable = 'Not writable by the server';

// Panel
export const labelClose = 'Close';
export const labelUploadImages = 'Upload images';
export const labelImageDetails = 'Image details';
export const labelDiscardChangesTitle = 'Discard the changes?';
export const labelDiscardChangesDescription =
  'The changes you made to the image will be lost.';
export const labelDiscard = 'Discard';
export const labelKeepEditing = 'Keep editing';

// Upload panel
export const labelExistingFolder = 'Existing folder';
export const labelNewFolderOption = 'New folder';
export const labelDestination = 'Destination';
export const labelCommentForAll = 'Comment, for every image';
export const labelDropImages = 'Drop images here';
export const labelBrowse = 'Browse files';
export const labelAcceptedFiles = 'JPG, PNG, GIF or SVG, 2 MB at most each';
export const labelUploadCount = 'Upload ({{count}})';
export const labelClearFinished = 'Clear finished';
export const labelRemoveFile = 'Remove {{name}}';
export const labelReady = 'Ready';
export const labelWaiting = 'Waiting';
export const labelUploading = 'Uploading {{name}}';
export const labelUploaded = 'Uploaded';
export const labelReplaced = 'Replaced';
export const labelSkipped = 'Skipped';
export const labelRefusedType = 'Not a JPG, PNG, GIF or SVG image';
export const labelRefusedSize = 'Larger than 2 MB';
export const labelRefusedEmpty = 'Empty file';
export const labelUploadFailed = 'The image could not be uploaded';
export const labelFileTooLargeForServer =
  'The file is larger than the server accepts';
export const labelServerUnreachable =
  'The server could not be reached: check your connection and try again';
export const labelUploadTimedOut =
  'The server stopped answering: the image may have been uploaded anyway. Reload the listing before trying again';
export const labelUnexpectedError =
  'An unexpected error occurred: reload the page and try again';
export const labelUploadsNeedAttention =
  'Uploads waiting for your decision or failed: {{count}}';
export const labelOverwrite = 'Overwrite';
export const labelOverwriteFile = 'Overwrite {{name}}';
export const labelSkip = 'Skip';
export const labelSkipFile = 'Skip {{name}}';
export const labelOverwriteAll = 'Overwrite all ({{count}})';
export const labelSkipAll = 'Skip all ({{count}})';
export const labelConflictsPending =
  'Images with these names already exist in the folder';
export const labelUploadSummary =
  'Uploaded: {{uploaded}}, replaced: {{overwritten}}, skipped: {{skipped}}, failed: {{failed}}';
export const labelFolderExists = 'A folder with this name already exists';
export const labelFileList = 'Files to upload';

// Detail panel
export const labelFile = 'File';
export const labelFileMissing = 'File missing';
export const labelDimensions = 'Dimensions';
export const labelDimensionsValue = '{{width}} × {{height}} px';
export const labelUrl = 'URL';
export const labelCopyUrl = 'Copy the URL';
export const labelUrlCopied = 'URL copied';
export const labelCopyFailed = 'The URL could not be copied';
export const labelUsage = 'Usage';
export const labelUsageCount = '{{kind}}: {{count}}';
export const labelImageUpdated = 'Image updated';
export const labelNameTaken =
  'An image with this name already exists in this folder';
export const labelDetailsLoadFailed = 'The image could not be loaded';
export const labelDetailsReloadFailed =
  'The image could not be reloaded: what is shown may be out of date';
export const labelImageNotFound =
  'This image is no longer available: it may have been deleted, or you no longer have access to its folder';
export const labelPreviewOf = 'Preview of {{name}}';
export const labelEdit = 'Edit';

export const labelUsageHostIcon = 'Host icon';
export const labelUsageHostStatusMapImage = 'Host status map image';
export const labelUsageHostVrmlImage = 'Host VRML image';
export const labelUsageServiceIcon = 'Service icon';
export const labelUsageHostGroupIcon = 'Host group icon';
export const labelUsageHostCategoryIcon = 'Host category icon';
export const labelUsageHostSeverityIcon = 'Host severity icon';
export const labelUsageServiceCategoryIcon = 'Service category icon';
export const labelUsageServiceSeverityIcon = 'Service severity icon';
export const labelUsageDashboardThumbnail = 'Dashboard thumbnail';
