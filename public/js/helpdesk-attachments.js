const attachmentInputSelector = '[data-attachment-input]';
const attachmentPasteSelector = 'textarea[data-helpdesk-attachment-paste]';
const attachmentManagers = new WeakMap();
const imageExtensions = new Map([
    ['image/gif', 'gif'],
    ['image/jpeg', 'jpg'],
    ['image/png', 'png'],
    ['image/webp', 'webp'],
]);

const formatFileSize = (bytes) => {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1).replace('.', ',')} KB`;
    }

    return `${(bytes / 1024 / 1024).toFixed(1).replace('.', ',')} MB`;
};

export const clipboardImageName = (date, extension, sequence = 0) => {
    const part = (value) => String(value).padStart(2, '0');
    const timestamp = [
        date.getFullYear(),
        part(date.getMonth() + 1),
        part(date.getDate()),
        '-',
        part(date.getHours()),
        part(date.getMinutes()),
        part(date.getSeconds()),
    ].join('');
    const suffix = sequence > 0 ? `-${sequence + 1}` : '';

    return `clipboard-${timestamp}${suffix}.${extension}`;
};

const usefulImageName = (file, extension) => {
    const name = String(file.name || '').trim();
    const actualExtension = name.includes('.') ? name.split('.').pop().toLowerCase() : '';
    const compatibleExtensions = extension === 'jpg' ? ['jpg', 'jpeg'] : [extension];

    return name !== ''
        && ! /^(?:blob|clipboard|image)(?:\.[a-z0-9]+)?$/iu.test(name)
        && compatibleExtensions.includes(actualExtension);
};

const normalizeClipboardImage = (file, sequence, now) => {
    const mimeType = String(file.type || '').toLowerCase();
    const extension = imageExtensions.get(mimeType);

    if (! extension) {
        return null;
    }

    if (usefulImageName(file, extension)) {
        return file;
    }

    return new File(
        [file],
        clipboardImageName(now, extension, sequence),
        {
            type: mimeType,
            lastModified: file.lastModified || now.getTime(),
        },
    );
};

export const clipboardImageFiles = (clipboardData) => {
    if (! clipboardData || typeof File === 'undefined') {
        return [];
    }

    const candidates = [];

    Array.from(clipboardData.items || []).forEach((item) => {
        if (item.kind !== 'file' || ! String(item.type || '').toLowerCase().startsWith('image/')) {
            return;
        }

        const file = item.getAsFile();

        if (file) {
            candidates.push(file);
        }
    });

    if (candidates.length === 0) {
        Array.from(clipboardData.files || []).forEach((file) => {
            if (String(file.type || '').toLowerCase().startsWith('image/')) {
                candidates.push(file);
            }
        });
    }

    const now = new Date();
    const knownFiles = new Set();

    return candidates.reduce((files, file) => {
        const key = `${file.name}:${file.type}:${file.size}:${file.lastModified}`;

        if (knownFiles.has(key)) {
            return files;
        }

        knownFiles.add(key);

        const normalized = normalizeClipboardImage(file, files.length, now);

        if (normalized) {
            files.push(normalized);
        }

        return files;
    }, []);
};

const initializeAttachmentManager = (input) => {
    const existing = attachmentManagers.get(input);

    if (existing) {
        return existing;
    }

    const queue = input.parentElement?.querySelector('[data-attachment-queue]');

    if (! queue || typeof DataTransfer === 'undefined') {
        return null;
    }

    const files = [];
    const maxFiles = Number(input.dataset.maxFiles || 10);
    const maxSize = Number(input.dataset.maxSize || 0);
    const allowedExtensions = (input.dataset.allowedExtensions || '')
        .split(',')
        .map((extension) => extension.trim().toLowerCase())
        .filter(Boolean);
    const fileKey = (file) => `${file.name}:${file.size}:${file.lastModified}`;
    const isAllowedType = (file) => {
        if (allowedExtensions.length === 0) {
            return true;
        }

        const extension = file.name.includes('.')
            ? file.name.split('.').pop().toLowerCase()
            : '';

        return allowedExtensions.includes(extension);
    };
    const syncInput = () => {
        const transfer = new DataTransfer();

        files.forEach((file) => transfer.items.add(file));
        input.files = transfer.files;
    };
    const render = (message = '') => {
        queue.replaceChildren();

        if (message !== '') {
            const error = document.createElement('div');
            error.className = 'attachment-queue-error';
            error.textContent = message;
            queue.appendChild(error);
        }

        if (files.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'attachment-queue-empty';
            empty.textContent = input.dataset.labelEmpty || '';
            queue.appendChild(empty);

            return;
        }

        const list = document.createElement('ul');
        list.className = 'attachment-queue-list';

        files.forEach((file, index) => {
            const item = document.createElement('li');
            item.className = 'attachment-queue-item';

            const name = document.createElement('span');
            name.className = 'attachment-queue-name';
            name.textContent = file.name;

            const size = document.createElement('span');
            size.className = 'attachment-queue-size';
            size.textContent = formatFileSize(file.size);

            const remove = document.createElement('button');
            remove.className = 'attachment-queue-remove';
            remove.type = 'button';
            remove.title = input.dataset.labelRemove || '';
            remove.setAttribute('aria-label', input.dataset.labelRemove || '');
            remove.textContent = '×';
            remove.addEventListener('click', () => {
                files.splice(index, 1);
                syncInput();
                render();
            });

            item.append(name, size, remove);
            list.appendChild(item);
        });

        queue.appendChild(list);
    };
    const addFiles = (incomingFiles) => {
        let message = '';
        let added = 0;
        const knownFiles = new Set(files.map(fileKey));

        Array.from(incomingFiles || []).forEach((file) => {
            if (files.length >= maxFiles) {
                message = input.dataset.labelTooMany || '';
                return;
            }

            if (maxSize > 0 && file.size > maxSize) {
                message = input.dataset.labelTooLarge || '';
                return;
            }

            if (! isAllowedType(file)) {
                message = input.dataset.labelType || '';
                return;
            }

            const key = fileKey(file);

            if (! knownFiles.has(key)) {
                files.push(file);
                knownFiles.add(key);
                added += 1;
            }
        });

        syncInput();
        render(message);

        return added;
    };
    const manager = { addFiles };

    attachmentManagers.set(input, manager);
    render();

    return manager;
};

const attachmentInputForTextarea = (textarea) => textarea
    .closest('form')
    ?.querySelector(attachmentInputSelector) || null;

if (typeof document !== 'undefined') {
    document.querySelectorAll(attachmentInputSelector).forEach((input) => {
        initializeAttachmentManager(input);
    });

    document.addEventListener('change', (event) => {
        const input = event.target?.closest?.(attachmentInputSelector);

        if (! input) {
            return;
        }

        initializeAttachmentManager(input)?.addFiles(input.files);
    });

    document.addEventListener('paste', (event) => {
        const textarea = event.target;

        if (! textarea?.matches?.(attachmentPasteSelector)) {
            return;
        }

        const input = attachmentInputForTextarea(textarea);

        if (! input) {
            return;
        }

        const clipboardFiles = clipboardImageFiles(event.clipboardData);

        if (clipboardFiles.length === 0) {
            return;
        }

        const added = initializeAttachmentManager(input)?.addFiles(clipboardFiles) || 0;
        const clipboardText = event.clipboardData?.getData('text/plain') || '';

        if (added > 0 && clipboardText === '') {
            event.preventDefault();
        }
    });
}
