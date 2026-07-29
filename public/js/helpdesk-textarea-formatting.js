const formattingTags = {
    b: ['**', '**'],
    i: ['[i]', '[/i]'],
    u: ['[u]', '[/u]'],
};

const supportedSelector = 'textarea[data-helpdesk-formatting]';

const selectionIsInsideUrlTag = (value, start) => {
    const openingIndex = value.lastIndexOf('[url]', start);
    const closingIndex = value.lastIndexOf('[/url]', start);

    return openingIndex > closingIndex;
};

const splitTrailingPunctuation = (url) => {
    const match = url.match(/^(.*?)([.,;:!?)]*)$/u);

    return match ? [match[1], match[2]] : [url, ''];
};

export const wrapPastedUrls = (text) => text
    .split(/(\[url\][\s\S]*?\[\/url\])/giu)
    .map((part) => {
        if (/^\[url\][\s\S]*\[\/url\]$/iu.test(part)) {
            return part;
        }

        return part.replace(/https?:\/\/[^\s<>\[\]]+/giu, (candidate) => {
            const [url, punctuation] = splitTrailingPunctuation(candidate);

            return url === '' ? candidate : `[url]${url}[/url]${punctuation}`;
        });
    })
    .join('');

export const wrapSelection = (textarea, openingTag, closingTag) => {
    const start = textarea.selectionStart ?? 0;
    const end = textarea.selectionEnd ?? start;
    const selectedText = textarea.value.slice(start, end);
    const replacement = `${openingTag}${selectedText}${closingTag}`;

    textarea.setRangeText(replacement, start, end, 'end');

    const selectionStart = start + openingTag.length;
    const selectionEnd = selectionStart + selectedText.length;
    textarea.setSelectionRange(selectionStart, selectionEnd);
    textarea.dispatchEvent(new Event('input', { bubbles: true }));
};

const handleFormattingShortcut = (event) => {
    const textarea = event.target;

    if (! textarea?.matches?.(supportedSelector)) {
        return;
    }

    const key = event.key.toLowerCase();
    const tags = formattingTags[key];

    if ((! event.ctrlKey && ! event.metaKey) || event.altKey || ! tags) {
        return;
    }

    event.preventDefault();
    wrapSelection(textarea, tags[0], tags[1]);
};

const handleUrlPaste = (event) => {
    const textarea = event.target;

    if (! textarea?.matches?.(supportedSelector)) {
        return;
    }

    const clipboardText = event.clipboardData?.getData('text/plain');

    if (! clipboardText) {
        return;
    }

    const start = textarea.selectionStart ?? 0;
    const end = textarea.selectionEnd ?? start;

    if (selectionIsInsideUrlTag(textarea.value, start)) {
        return;
    }

    const replacement = wrapPastedUrls(clipboardText);

    if (replacement === clipboardText) {
        return;
    }

    event.preventDefault();
    textarea.setRangeText(replacement, start, end, 'end');
    textarea.dispatchEvent(new Event('input', { bubbles: true }));
};

if (typeof document !== 'undefined') {
    document.addEventListener('keydown', handleFormattingShortcut);
    document.addEventListener('paste', handleUrlPaste);
}
